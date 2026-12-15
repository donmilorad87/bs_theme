<?php
/**
 * Marketplace routes of the store API (bs-store-front/v1): public shops, and the seller's own dashboard.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Controller;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Payout;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerOrder;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use BlazingSun\StoreMarketplace\Service\MediaUploads;
use BlazingSun\StoreMarketplace\Service\SellerAccess;
use BlazingSun\StoreMarketplace\Service\SellerCatalog;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Same authentication as the store's routes (Bearer token, or cookie + REST nonce for changes). Seller routes never
 * answer for a guest; another seller's product or order answers 404, exactly like a missing one.
 */
final class MarketplaceApiController {

	/**
	 * Constructor.
	 *
	 * @param Marketplace      $market    Marketplace services.
	 * @param CartController   $cart_api  The store's cart routes (permission checks).
	 * @param ProductPresenter $presenter The store's product cards.
	 */
	public function __construct(
		private readonly Marketplace $market,
		private readonly CartController $cart_api,
		private readonly ProductPresenter $presenter
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$id      = '(?P<id>[1-9][0-9]{0,9})';
		$paging  = array(
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 20,
			),
		);
		$public  = array( $this->cart_api, 'can_read' );
		$reader  = array( $this, 'can_seller_read' );
		$changer = array( $this, 'can_seller_change' );
		$this->route( '/sellers', 'GET', 'sellers', $public, $paging );
		$this->route( '/sellers/(?P<seller>[a-z0-9-]{1,64})', 'GET', 'seller', $public );
		$this->route( '/sellers/' . $id . '/products', 'GET', 'seller_products', $public, $paging );
		$this->route( '/seller/apply', 'POST', 'apply', array( $this, 'can_apply' ) );
		$this->route( '/seller/me', 'GET', 'me', $reader );
		$this->route( '/seller/me', 'PUT', 'save_me', $changer );
		$this->route( '/seller/products', 'GET', 'products', $reader );
		$this->route( '/seller/products', 'POST', 'save_product', $changer );
		$this->route( '/seller/products/' . $id, 'GET', 'product', $reader );
		$this->route( '/seller/products/' . $id, 'PUT', 'save_product', $changer );
		$this->route( '/seller/products/' . $id, 'DELETE', 'delete_product', $changer );
		$this->route( '/seller/orders', 'GET', 'orders', $reader );
		$this->route( '/seller/orders/' . $id, 'GET', 'order', $reader );
		$this->route(
			'/seller/orders/' . $id . '/ship',
			'POST',
			'ship',
			$changer,
			array(
				'tracking' => array(
					'type'      => 'string',
					'maxLength' => 64,
					'default'   => '',
				),
			)
		);
		$this->route( '/seller/payouts', 'GET', 'payouts', $reader );
	}

	/**
	 * One route.
	 *
	 * @param string              $path       Path.
	 * @param string              $method     HTTP method.
	 * @param string              $callback   Method of this class.
	 * @param callable            $permission Permission check.
	 * @param array<string,mixed> $args       Arguments.
	 */
	private function route( string $path, string $method, string $callback, callable $permission, array $args = array() ): void {
		register_rest_route(
			CartController::API_NAMESPACE,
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
	 * Permission of applying: the store's change rule and a signed-in user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_apply( WP_REST_Request $request ) {
		$checked = $this->cart_api->can_change( $request );
		if ( true !== $checked ) {
			return $checked;
		}

		return get_current_user_id() > 0 ? true : new WP_Error( 'bs_store_login', __( 'Please sign in.', 'bs-store-marketplace' ), array( 'status' => 401 ) );
	}

	/**
	 * Permission of the seller's reads: the store's read rule and a seller.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_seller_read( WP_REST_Request $request ) {
		$checked = $this->cart_api->can_read( $request );

		return true !== $checked ? $checked : $this->is_seller( false );
	}

	/**
	 * Permission of the seller's changes: the store's change rule (nonce / token, rate limit) and an open shop
	 * (the profile may be changed while the shop is waiting or rejected).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_seller_change( WP_REST_Request $request ) {
		$checked = $this->cart_api->can_change( $request );

		return true !== $checked ? $checked : $this->is_seller( ! str_ends_with( $request->get_route(), '/seller/me' ) );
	}

	/**
	 * Whether the caller is a seller (with an open shop when $selling).
	 *
	 * @param bool $selling Whether an open shop is needed.
	 * @return true|WP_Error
	 */
	private function is_seller( bool $selling ) {
		if ( get_current_user_id() <= 0 ) {
			return new WP_Error( 'bs_store_login', __( 'Please sign in.', 'bs-store-marketplace' ), array( 'status' => 401 ) );
		}
		$seller = $this->me_or_null();
		if ( null === $seller ) {
			return new WP_Error( 'bs_store_mp_no_shop', __( 'You do not have a shop yet.', 'bs-store-marketplace' ), array( 'status' => 403 ) );
		}

		return ! $selling || SellerAccess::may_sell( $seller ) ? true : new WP_Error( 'bs_store_mp_closed', __( 'Your shop is not open.', 'bs-store-marketplace' ), array( 'status' => 403 ) );
	}

	/**
	 * The caller's seller, or null.
	 */
	private function me_or_null(): ?Seller {
		return Seller::for_user( get_current_user_id() );
	}

	/**
	 * The caller's seller (the permission check has made sure there is one).
	 */
	private function caller(): Seller {
		$seller = $this->me_or_null();

		return $seller ?? new Seller();
	}

	/**
	 * GET /sellers.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function sellers( WP_REST_Request $request ): WP_REST_Response {
		$page     = $this->market->catalog->sellers( (int) $request['page'], (int) $request['per_page'] );
		$response = new WP_REST_Response( array_map( array( SellerCatalog::class, 'card' ), $page['rows'] ) );
		$response->header( 'X-WP-Total', (string) $page['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $page['total'] / max( 1, (int) $request['per_page'] ) ) );

		return $response;
	}

	/**
	 * GET /sellers/{id or address}: an open shop.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function seller( WP_REST_Request $request ) {
		$key    = (string) $request['seller'];
		$seller = ctype_digit( $key ) ? Seller::find( (int) $key ) : Seller::by_slug( $key );

		return null !== $seller && $seller->is_active() ? new WP_REST_Response( SellerCatalog::card( $seller ) ) : self::not_found();
	}

	/**
	 * GET /sellers/{id}/products: what a visitor may see, as the store's product cards.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function seller_products( WP_REST_Request $request ) {
		$seller = Seller::find( (int) $request['id'] );
		if ( null === $seller || ! $seller->is_active() ) {
			return self::not_found();
		}
		$found    = $this->market->catalog->products( $seller->id(), $this->market->catalog->visitor_groups(), (int) $request['page'], (int) $request['per_page'], 'position' );
		$response = new WP_REST_Response( $this->presenter->cards( $found['rows'] ) );
		$response->header( 'X-WP-Total', (string) $found['total'] );

		return $response;
	}

	/**
	 * POST /seller/apply.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply( WP_REST_Request $request ) {
		$result = $this->market->sellers->apply( get_current_user_id(), $request->get_params(), $this->uploads( $request ) );

		return null === $result['seller'] ? self::invalid( $result['errors'] ) : new WP_REST_Response( $this->profile( $result['seller'] ), 201 );
	}

	/**
	 * GET /seller/me: the shop with its private details, status and balance.
	 */
	public function me(): WP_REST_Response {
		return new WP_REST_Response( $this->profile( $this->caller() ) );
	}

	/**
	 * PUT /seller/me: the whole profile (fields of the apply form).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_me( WP_REST_Request $request ) {
		$seller = $this->caller();
		$errors = $this->market->sellers->save_profile( $seller, $request->get_params(), $this->uploads( $request ) );

		return array() === $errors ? new WP_REST_Response( $this->profile( $seller ) ) : self::invalid( $errors );
	}

	/**
	 * GET /seller/products.
	 */
	public function products(): WP_REST_Response {
		$rows = array();
		foreach ( SellerProduct::paginate(
			array(
				'where'    => array( 'id_seller' => $this->caller()->id() ),
				'per_page' => 1000,
			)
		)['rows'] as $owned ) {
			$view = $this->market->products->view( $owned );
			if ( null !== $view ) {
				$rows[] = $view;
			}
		}

		return new WP_REST_Response( $rows );
	}

	/**
	 * GET /seller/products/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function product( WP_REST_Request $request ) {
		$owned = SellerAccess::product( $this->caller(), (int) $request['id'] );
		$view  = null === $owned ? null : $this->market->products->view( $owned );

		return null === $view ? self::not_found() : new WP_REST_Response( $view );
	}

	/**
	 * POST /seller/products and PUT /seller/products/{id}: every field of the product form (multipart for images[]).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_product( WP_REST_Request $request ) {
		$seller = $this->caller();
		$id     = (int) ( $request['id'] ?? 0 );
		$owned  = $id > 0 ? SellerAccess::product( $seller, $id ) : null;
		if ( $id > 0 && null === $owned ) {
			return self::not_found();
		}
		$result = $this->market->products->save( $seller, $owned, $request->get_params(), MediaUploads::files( $request->get_file_params()['images'] ?? null ) );
		$owned  = $result['id'] > 0 ? SellerAccess::product( $seller, $result['id'] ) : null;
		$view   = null === $owned ? null : $this->market->products->view( $owned );
		if ( ! $result['saved'] || null === $view ) {
			return self::invalid( $result['errors'] );
		}

		return new WP_REST_Response( $view + array( 'errors' => $result['errors'] ), 0 === $id ? 201 : 200 );
	}

	/**
	 * DELETE /seller/products/{id}: deleted, or switched off when it was ordered.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_product( WP_REST_Request $request ) {
		$seller = $this->caller();
		$owned  = SellerAccess::product( $seller, (int) $request['id'] );
		if ( null === $owned ) {
			return self::not_found();
		}
		$done = $this->market->products->remove( $seller, $owned );

		return 'failed' === $done ? new WP_Error( 'bs_store_mp_failed', __( 'The product could not be removed. Please try again.', 'bs-store-marketplace' ), array( 'status' => 500 ) ) : new WP_REST_Response( array( 'result' => $done ) );
	}

	/**
	 * GET /seller/orders: the seller's parts, newest first (only their lines).
	 */
	public function orders(): WP_REST_Response {
		return new WP_REST_Response(
			array_map(
				fn( SellerOrder $part ): array => $this->market->orders->view( $part ),
				SellerOrder::paginate(
					array(
						'where'    => array( 'id_seller' => $this->caller()->id() ),
						'orderby'  => 'id_mp_order',
						'order'    => 'DESC',
						'per_page' => 200,
					)
				)['rows']
			)
		);
	}

	/**
	 * GET /seller/orders/{id} (the store order id).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function order( WP_REST_Request $request ) {
		$part = SellerAccess::order( $this->caller(), (int) $request['id'] );

		return null === $part ? self::not_found() : new WP_REST_Response( $this->market->orders->view( $part ) );
	}

	/**
	 * POST /seller/orders/{id}/ship {tracking}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function ship( WP_REST_Request $request ) {
		$part = SellerAccess::order( $this->caller(), (int) $request['id'] );
		if ( null === $part ) {
			return self::not_found();
		}
		$error = $this->market->orders->ship( $part, sanitize_text_field( (string) $request['tracking'] ) );

		return '' === $error ? new WP_REST_Response( $this->market->orders->view( $part ) ) : self::invalid( array( 'tracking' => $error ) );
	}

	/**
	 * GET /seller/payouts: balance and payouts.
	 */
	public function payouts(): WP_REST_Response {
		$seller = $this->caller();

		return new WP_REST_Response(
			array(
				'balance' => $this->market->sellers->balance( $seller ),
				'payouts' => array_map(
					static fn( Payout $p ): array => array(
						'id'        => $p->id(),
						'amount'    => (float) $p->get( 'amount' ),
						'date'      => (string) $p->get( 'date_payout' ),
						'reference' => (string) $p->get( 'reference' ),
						'note'      => (string) $p->get( 'note' ),
					),
					$this->market->sellers->payouts( $seller )
				),
			)
		);
	}

	/**
	 * The seller's own profile (private details included: only the seller and admins see them).
	 *
	 * @param Seller $seller Seller.
	 * @return array<string,mixed>
	 */
	private function profile( Seller $seller ): array {
		$own = array();
		foreach ( array( 'email', 'phone', 'address', 'city', 'postcode', 'id_country', 'payout_method', 'payout_details', 'status', 'status_reason' ) as $column ) {
			$own[ $column ] = $seller->get( $column );
		}

		return SellerCatalog::card( $seller ) + $own + array( 'balance' => $this->market->sellers->balance( $seller ) );
	}

	/**
	 * Logo and banner uploads of a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function uploads( WP_REST_Request $request ): array {
		$files = $request->get_file_params();

		return array(
			'logo'   => MediaUploads::files( $files['logo'] ?? null ),
			'banner' => MediaUploads::files( $files['banner'] ?? null ),
		);
	}

	/**
	 * 404, the same for another seller's object as for a missing one.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'bs_store_mp_not_found', __( 'Not found.', 'bs-store-marketplace' ), array( 'status' => 404 ) );
	}

	/**
	 * 400 with the errors by field.
	 *
	 * @param array<string,string> $errors Errors.
	 */
	private static function invalid( array $errors ): WP_Error {
		return new WP_Error(
			'bs_store_mp_invalid',
			__( 'Please check the fields.', 'bs-store-marketplace' ),
			array(
				'status' => 400,
				'fields' => $errors,
			)
		);
	}
}
