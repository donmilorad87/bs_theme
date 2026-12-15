<?php
/**
 * Public REST API of the shopping cart (namespace bs-store-front/v1) and its cookie.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Controller\Api\ApiAccess;
use BlazingSun\Store\Model\Customization;
use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\CustomizationService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\Throttle;
use Closure;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Every route answers with the cart summary (CartService::summary()); GET /cart/carriers adds "carriers".
 * Errors of a change are in its "errors" list (HTTP 200). Routes that change the cart need the X-WP-Nonce
 * header (action wp_rest); the storefront should send it on every request, GET too, so WordPress keeps a
 * logged-in customer logged in. Responses are never cached: the routes carry no #[CacheableResponse], and
 * no-cache headers are sent.
 */
final class CartController {

	public const API_NAMESPACE = 'bs-store-front/v1';

	/** Cookie holding "<id_cart>:<secure_key>". */
	public const COOKIE = 'bs_store_cart';

	/** Personalisation images one visitor address may send per hour. */
	private const UPLOAD_LIMIT = 30;

	/** Largest quantity one request may ask for. */
	public const MAX_QUANTITY = 999;

	/** Cookie lifetime: thirty bees' default for the shop's cookie (480 hours). */
	private const LIFETIME = 480 * HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param Closure        $carts  Makes the cart service: fn( string $cookie, int $user_id ): CartService.
	 * @param ApiAccess|null $access Headless API rules (bearer token, X-BS-Cart, nonce only with cookies); null = nonce always.
	 */
	public function __construct(
		private readonly Closure $carts,
		private readonly ?ApiAccess $access = null
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'bs_gdpr_services', array( $this, 'declare_cookie' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$read   = array( $this, 'can_read' );
		$change = array( $this, 'can_change' );
		$key    = '/cart/items/(?P<key>[1-9][0-9]{0,9}-[0-9]{1,10})';
		$this->route( '/cart', 'GET', 'show', $read );
		$this->route(
			'/cart/items',
			'POST',
			'add_item',
			$change,
			array(
				'id_product'           => $this->id_arg( true, 1 ),
				'id_product_attribute' => $this->id_arg( false, 0 ),
				'quantity'             => $this->quantity_arg( 1, 1 ),
			)
		);
		$this->route( $key, 'PUT', 'update_item', $change, array( 'quantity' => $this->quantity_arg( 0, null ) ) );
		$this->route( $key, 'DELETE', 'remove_item', $change );
		$this->route( '/cart/carriers', 'GET', 'carriers', $read );
		$this->route( '/cart/carrier', 'PUT', 'set_carrier', $change, array( 'id_carrier' => $this->id_arg( true, 1 ) ) );
	}

	/**
	 * Anyone may read their own cart: it is found through the signed cookie (or X-BS-Cart) or the login, never through an id.
	 *
	 * @param WP_REST_Request|null $request Request (a bearer token signs the caller in).
	 * @return true|WP_Error
	 */
	public function can_read( ?WP_REST_Request $request = null ) {
		return null === $this->access || null === $request ? true : $this->access->can_read( $request );
	}

	/**
	 * A change needs the REST nonce, logged in or not.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_change( WP_REST_Request $request ) {
		if ( null !== $this->access ) {
			return $this->access->can_change( $request );
		}
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}

		return new WP_Error( 'bs_store_bad_nonce', __( 'Your session has expired. Please reload the page.', 'bs-store' ), array( 'status' => 403 ) );
	}

	/**
	 * GET /cart.
	 */
	public function show(): WP_REST_Response {
		return $this->respond( $this->service(), array(), false );
	}

	/**
	 * POST /cart/items.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add_item( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$carts         = $this->service();
		$id_product    = absint( $request['id_product'] );
		$ipa           = absint( $request['id_product_attribute'] );
		$fields        = ( new ProductRepository( $wpdb ) )->customization_fields( $id_product );
		$customization = array() === $fields ? 0 : $this->customize( $carts, $id_product, $ipa, $fields, $request );
		if ( is_array( $customization ) ) {
			return $this->respond( $carts, $customization, false );
		}
		$errors = $carts->add( $id_product, $ipa, absint( $request['quantity'] ), $customization );
		if ( array() !== $errors && $customization > 0 ) {
			Customization::discard( $customization );
		}

		return $this->respond( $carts, $errors, true );
	}

	/**
	 * Personalisation sent with an add-to-cart (multipart form: bs_text[<field id>], files bs_file_<field id>):
	 * checked, images kept, saved for the visitor's cart.
	 *
	 * @param CartService                    $carts      Cart service.
	 * @param int                            $id_product Product.
	 * @param int                            $ipa        Combination.
	 * @param array<int,array<string,mixed>> $fields     The product's customization fields.
	 * @param WP_REST_Request                $request    Request.
	 * @return int|string[] Customization id (0 when nothing was filled in), or the errors.
	 */
	private function customize( CartService $carts, int $id_product, int $ipa, array $fields, WP_REST_Request $request ): int|array {
		global $wpdb;
		$uploads = array();
		$files   = $request->get_file_params();
		foreach ( $fields as $field ) {
			$uploads[ (int) $field['id_customization_field'] ] = $files[ 'bs_file_' . (int) $field['id_customization_field'] ] ?? null;
		}
		$texts  = $request->get_param( 'bs_text' );
		$config = new Configuration( $wpdb );
		$limit  = (int) $config->get( 'BS_PRODUCT_PICTURE_MAX_SIZE', (string) CustomizationService::MAX_BYTES );
		$box    = array( (int) $config->get( 'BS_PRODUCT_PICTURE_WIDTH', '64' ), (int) $config->get( 'BS_PRODUCT_PICTURE_HEIGHT', '64' ) );
		$check  = CustomizationService::check( $fields, is_array( $texts ) ? $texts : array(), $uploads, min( $limit > 0 ? $limit : CustomizationService::MAX_BYTES, wp_max_upload_size() ) );
		if ( array() !== $check['errors'] || ( array() === $check['texts'] && array() === $check['files'] ) ) {
			return array() === $check['errors'] ? 0 : $check['errors'];
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( array() !== $check['files'] && ! ( new Throttle( 'customization', self::UPLOAD_LIMIT, HOUR_IN_SECONDS ) )->hit( $ip ) ) {
			return array( __( 'Too many images were sent from your connection. Please try again in an hour.', 'bs-store' ) );
		}
		$cart    = $carts->current( true );
		$service = new CustomizationService( $wpdb );
		$images  = array();
		$failed  = null === $cart;
		foreach ( $failed ? array() : $check['files'] as $id => $file ) {
			$images[ $id ] = $service->store_image( $file, $box );
			$failed        = $failed || 0 === $images[ $id ];
		}
		$id = $failed ? 0 : $service->save( $cart->id(), $id_product, $ipa, $check['texts'], $images );
		if ( 0 === $id ) {
			array_map( 'wp_delete_attachment', array_filter( $images ) );
			return array( __( 'Your personalisation could not be saved. Please check the image and try again.', 'bs-store' ) );
		}

		return $id;
	}

	/**
	 * PUT /cart/items/<id_product>-<id_product_attribute>; quantity 0 removes the line.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_item( WP_REST_Request $request ): WP_REST_Response {
		$carts = $this->service();
		$line  = CartRules::parse_line_key( (string) $request['key'] );
		if ( null === $line ) {
			return $this->respond( $carts, array( __( 'This product is not in your cart.', 'bs-store' ) ), false );
		}

		return $this->respond( $carts, $carts->update_quantity( $line[0], $line[1], absint( $request['quantity'] ), CartRules::OP_SET ), false );
	}

	/**
	 * DELETE /cart/items/<id_product>-<id_product_attribute>.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function remove_item( WP_REST_Request $request ): WP_REST_Response {
		$carts = $this->service();
		$line  = CartRules::parse_line_key( (string) $request['key'] );
		if ( null === $line ) {
			return $this->respond( $carts, array( __( 'This product is not in your cart.', 'bs-store' ) ), false );
		}

		return $this->respond( $carts, $carts->remove( $line[0], $line[1] ), false );
	}

	/**
	 * GET /cart/carriers: the summary plus "carriers" (id_carrier, name, delay, price, price_formatted, …, selected).
	 */
	public function carriers(): WP_REST_Response {
		$carts     = $this->service();
		$discounts = $this->discounts( $carts );
		$response  = $this->respond( $carts, array(), false );
		$data      = $response->get_data();
		$chosen    = (int) $carts->totals( $discounts )['id_carrier'];
		$list      = array();
		foreach ( $carts->available_carriers( $discounts ) as $carrier ) {
			$list[] = $carrier + array( 'selected' => $carrier['id_carrier'] === $chosen );
		}
		$response->set_data( $data + array( 'carriers' => $list ) );

		return $response;
	}

	/**
	 * PUT /cart/carrier.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function set_carrier( WP_REST_Request $request ): WP_REST_Response {
		$carts = $this->service();

		return $this->respond( $carts, $carts->set_carrier( absint( $request['id_carrier'] ) ), false );
	}

	/**
	 * Lists the cart cookie in the GDPR cookie declaration as strictly necessary.
	 *
	 * @param mixed $services Cookies listed so far.
	 * @return array<int,array<string,string>>
	 */
	public function declare_cookie( $services ): array {
		$services   = is_array( $services ) ? $services : array();
		$services[] = array(
			'id'          => self::COOKIE,
			'name'        => __( 'Shopping cart', 'bs-store' ),
			'category'    => 'necessary',
			'cookies'     => self::COOKIE,
			'duration'    => __( '20 days', 'bs-store' ),
			'description' => __( 'Remembers the products in your shopping cart. Set only when you add a product to the cart.', 'bs-store' ),
		);

		return $services;
	}

	/**
	 * The summary response, with the cookie kept in step and caching switched off.
	 *
	 * @param CartService $carts    Cart service of the request.
	 * @param string[]    $errors   Errors of the request.
	 * @param bool        $may_save Whether the cookie may be set for the first time (something was added).
	 */
	public function respond( CartService $carts, array $errors, bool $may_save ): WP_REST_Response {
		$this->sync_cookie( $carts, $may_save );
		$summary = $carts->summary( $errors, $this->discounts( $carts ) );
		$cart    = $carts->current();
		/**
		 * The cart summary every storefront cart route returns; other parts of the store add their keys (cart rules add "vouchers").
		 *
		 * @param array                        $summary Summary.
		 * @param \BlazingSun\Store\Model\Cart $cart    Cart.
		 */
		$summary = null === $cart ? $summary : (array) apply_filters( 'bs_store_cart_summary', $summary, $cart );
		$headers = null !== $this->access && ! $this->access->cookie_mode();
		if ( $headers ) {
			// An app keeps its cart in X-BS-Cart; the storefront's cookie stays httponly and is never put in a body.
			$summary['cart_token'] = $carts->cookie_value();
		}
		$response = new WP_REST_Response( $summary, 200 );
		if ( $headers ) {
			$response->header( ApiAccess::HEADER_CART, $carts->cookie_value() );
		}
		// WordPress' own set: Cache-Control no-store / private and an Expires in the past (Last-Modified is empty there, so it is skipped).
		foreach ( array_filter( wp_get_nocache_headers() ) as $name => $value ) {
			$response->header( $name, (string) $value );
		}

		return $response;
	}

	/**
	 * Discounts of the cart: cart rules add theirs through the bs_store_cart_discounts filter.
	 *
	 * @param CartService $carts Cart service.
	 * @return array<int,array<string,mixed>>
	 */
	private function discounts( CartService $carts ): array {
		$cart = $carts->current();
		if ( null === $cart ) {
			return array();
		}
		/**
		 * Discounts of a cart, each array{name:string, value_tax_excl:float, value_tax_incl:float, free_shipping:bool}.
		 *
		 * @param array                          $discounts Discounts so far.
		 * @param \BlazingSun\Store\Model\Cart   $cart      Cart.
		 */
		$discounts = apply_filters( 'bs_store_cart_discounts', array(), $cart );

		return array_values( array_filter( is_array( $discounts ) ? $discounts : array(), 'is_array' ) );
	}

	/**
	 * Sets, replaces or clears the cookie when the cart of the request is not the one it names. It is set for the
	 * first time only when something was added.
	 *
	 * @param CartService $carts    Cart service.
	 * @param bool        $may_save Whether it may be set for the first time.
	 */
	private function sync_cookie( CartService $carts, bool $may_save ): void {
		if ( null !== $this->access && ! $this->access->cookie_mode() ) {
			return;
		}
		$incoming = $this->incoming_cookie();
		$value    = $carts->cookie_value();
		if ( $value === $incoming || ( '' === $incoming && ! $may_save ) || headers_sent() ) {
			return;
		}
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- set by REST responses, which are never page-cached.
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => '' === $value ? time() - YEAR_IN_SECONDS : time() + self::LIFETIME,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Cart service for the request's cookie and user.
	 */
	public function service(): CartService {
		$cookie = $this->incoming_cookie();

		return ( $this->carts )( null === $this->access ? $cookie : $this->access->cart_value( $cookie ), get_current_user_id() );
	}

	/**
	 * Cookie value sent by the browser, '' when none.
	 */
	private function incoming_cookie(): string {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- read by REST responses only, which are never page-cached.
		return isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
	}

	/**
	 * Registers one route.
	 *
	 * @param string                    $path       Path.
	 * @param string                    $method     HTTP method.
	 * @param string                    $callback   Method of this class answering it.
	 * @param callable                  $permission Permission callback.
	 * @param array<string,array<mixed>> $args      Arguments.
	 */
	private function route( string $path, string $method, string $callback, callable $permission, array $args = array() ): void {
		register_rest_route(
			self::API_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}

	/**
	 * Argument: an id.
	 *
	 * @param bool $required Whether it must be sent.
	 * @param int  $minimum  Smallest value.
	 * @return array<string,mixed>
	 */
	private function id_arg( bool $required, int $minimum ): array {
		return array(
			'type'     => 'integer',
			'required' => $required,
			'minimum'  => $minimum,
			'maximum'  => 4294967295,
		) + ( $required ? array() : array( 'default' => 0 ) );
	}

	/**
	 * Argument: a quantity between $minimum and MAX_QUANTITY.
	 *
	 * @param int      $minimum Smallest value.
	 * @param int|null $fallback Default; null makes it required.
	 * @return array<string,mixed>
	 */
	private function quantity_arg( int $minimum, ?int $fallback ): array {
		return array(
			'type'     => 'integer',
			'required' => null === $fallback,
			'minimum'  => $minimum,
			'maximum'  => self::MAX_QUANTITY,
		) + ( null === $fallback ? array() : array( 'default' => $fallback ) );
	}
}
