<?php
/**
 * Who is calling the public store API and whether they may: nonce rule, bearer token, cart header, CORS, rate limit.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller\Api;

use BlazingSun\Services\JwtAuth;
use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Service\Api\ApiPolicy;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\Throttle;
use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;

/**
 * The one permission helper of the cart, voucher, checkout and account routes (decisions in Service\Api\ApiPolicy).
 *
 * - Customer identity: the theme's JWT ("Authorization: Bearer <token>" from blazing-sun-auth/v1/login). The theme
 *   checks a token only inside its own permission callback (BlazingSun\Services\JwtAuth, which calls
 *   wp_set_current_user()); this class calls that same check for this namespace. No second JWT implementation.
 * - Cart identity without cookies: "X-BS-Cart: <id_cart>:<secure_key>" (the cookie's value), checked by CartService
 *   exactly like the cookie (constant-time key compare).
 * - Everything header-based works only while BS_API_HEADLESS is on; off, the store behaves as before.
 */
final class ApiAccess {

	public const HEADER_CART = 'X-BS-Cart';

	/** Changes per caller per minute. */
	private const WRITE_LIMIT = 120;

	/** Searches per caller per minute. */
	private const SEARCH_LIMIT = 60;

	/**
	 * Throttle answers of this request by scope: WordPress runs a permission callback again to build the Allow
	 * header (rest_send_allow_header), which must not count as a second request.
	 *
	 * @var array<string,bool>
	 */
	private array $counted = array();

	/**
	 * Constructor.
	 *
	 * @param Configuration   $config    Store settings.
	 * @param CustomerService $customers Customers of WordPress users.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly CustomerService $customers
	) {}

	/**
	 * Hooks the CORS headers of the namespace (only while the API is on).
	 */
	public function register(): void {
		if ( ! $this->headless() ) {
			return;
		}
		add_filter( 'rest_allowed_cors_headers', array( $this, 'allowed_headers' ), 10, 2 );
		add_filter( 'rest_exposed_cors_headers', array( $this, 'exposed_headers' ), 10, 2 );
		// After WordPress' rest_send_cors_headers() (priority 10), which echoes any origin.
		add_filter( 'rest_pre_serve_request', array( $this, 'cors' ), 11, 3 );
	}

	/**
	 * Switch BS_API_HEADLESS.
	 */
	public function headless(): bool {
		return '1' === $this->config->get( 'BS_API_HEADLESS', '0' );
	}

	/**
	 * Whether the request is the storefront's: the cart lives in the cookie and the cookie is kept up to date.
	 */
	public function cookie_mode(): bool {
		return ApiPolicy::cookie_mode( $this->headless(), $this->has_browser_cookies(), '' !== self::server( 'HTTP_X_WP_NONCE' ) );
	}

	/**
	 * Value naming the request's cart: the cookie's, or the X-BS-Cart header's for an app.
	 *
	 * @param string $cookie Cart cookie of the request.
	 */
	public function cart_value( string $cookie ): string {
		return ApiPolicy::cart_value( $this->cookie_mode(), $cookie, mb_substr( self::server( 'HTTP_X_BS_CART' ), 0, 80 ) );
	}

	/**
	 * Permission of every route that changes something: nonce rule, token, rate limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_change( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		$valid = '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' );
		if ( ! ApiPolicy::change_allowed( $this->headless(), $this->has_browser_cookies(), $valid ) ) {
			return new WP_Error( 'bs_store_bad_nonce', __( 'Your session has expired. Please reload the page.', 'bs-store' ), array( 'status' => 403 ) );
		}
		$user = $this->authenticate( $request );
		if ( true !== $user ) {
			return $user;
		}

		return $this->throttle( 'api_write', self::WRITE_LIMIT );
	}

	/**
	 * Permission of a read: only the token is checked (an invalid token is refused, none means a visitor).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_read( WP_REST_Request $request ) {
		return $this->authenticate( $request );
	}

	/**
	 * Permission of a search: token and rate limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_search( WP_REST_Request $request ) {
		$user = $this->authenticate( $request );

		return true === $user ? $this->throttle( 'api_search', self::SEARCH_LIMIT ) : $user;
	}

	/**
	 * The signed-in customer (not a guest), after can_read() / can_change() ran.
	 *
	 * @return Customer|WP_Error 401 when nobody is signed in, 403 for a guest or a deleted customer.
	 */
	public function customer() {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_Error( 'bs_store_login', __( 'Please sign in.', 'bs-store' ), array( 'status' => 401 ) );
		}
		try {
			$customer = $this->customers->for_user( $user_id );
		} catch ( InvalidArgumentException $e ) {
			self::log( 'API: no customer for user ' . $user_id . ': ' . $e->getMessage() );
			$customer = null;
		}
		if ( null === $customer || $customer->id() <= 0 || 1 === (int) $customer->get( 'is_guest' ) || 1 === (int) $customer->get( 'deleted' ) ) {
			return new WP_Error( 'bs_store_no_account', __( 'This account cannot use the store.', 'bs-store' ), array( 'status' => 403 ) );
		}

		return $customer;
	}

	/**
	 * Signs the caller in from "Authorization: Bearer <token>" with the theme's own check; the WordPress user becomes
	 * a store customer on first use.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function authenticate( WP_REST_Request $request ) {
		if ( ! $this->headless() || ! ApiPolicy::is_bearer( (string) $request->get_header( 'Authorization' ) ) ) {
			return true;
		}
		if ( ! class_exists( JwtAuth::class ) ) {
			return new WP_Error( 'bs_store_token_unavailable', __( 'Signing in with a token needs the Blazing Sun theme.', 'bs-store' ), array( 'status' => 401 ) );
		}
		$checked = JwtAuth::jwt_permission_check( $request );
		if ( true !== $checked ) {
			return $checked instanceof WP_Error ? $checked : new WP_Error( 'bs_store_token', __( 'Invalid or expired token.', 'bs-store' ), array( 'status' => 401 ) );
		}
		try {
			$this->customers->for_user( get_current_user_id() );
		} catch ( InvalidArgumentException $e ) {
			self::log( 'API: creating the customer of user ' . get_current_user_id() . ' failed: ' . $e->getMessage() );
		}

		return true;
	}

	/**
	 * Filter rest_allowed_cors_headers: X-BS-Cart for this namespace.
	 *
	 * @param mixed $headers Headers.
	 * @param mixed $request Request (WordPress 6.3+).
	 * @return string[]
	 */
	public function allowed_headers( $headers, $request = null ): array {
		$headers = is_array( $headers ) ? $headers : array();

		return self::ours( $request ) ? array_values( array_unique( array_merge( $headers, ApiPolicy::ALLOWED_HEADERS ) ) ) : $headers;
	}

	/**
	 * Filter rest_exposed_cors_headers: lets a client of another origin read X-BS-Cart.
	 *
	 * @param mixed $headers Headers.
	 * @param mixed $request Request (WordPress 6.3+).
	 * @return string[]
	 */
	public function exposed_headers( $headers, $request = null ): array {
		$headers = is_array( $headers ) ? $headers : array();

		return self::ours( $request ) ? array_values( array_unique( array_merge( $headers, ApiPolicy::EXPOSED_HEADERS ) ) ) : $headers;
	}

	/**
	 * Filter rest_pre_serve_request: replaces WordPress' "any origin, with credentials" answer of this namespace by the
	 * listed origins only (BS_API_ALLOWED_ORIGINS), without credentials — cross-origin clients use the headers.
	 *
	 * @param mixed $served  Whether the request was served (passed through).
	 * @param mixed $result  Response.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function cors( $served, $result, $request ) {
		unset( $result );
		if ( ! self::ours( $request ) || headers_sent() ) {
			return $served;
		}
		header_remove( 'Access-Control-Allow-Origin' );
		header_remove( 'Access-Control-Allow-Credentials' );
		$origin = (string) get_http_origin();
		if ( ApiPolicy::origin_allowed( $origin, ApiPolicy::split_list( (string) $this->config->get( 'BS_API_ALLOWED_ORIGINS', '' ) ) ) ) {
			header( 'Access-Control-Allow-Origin: ' . ApiPolicy::normalise_origin( $origin ) );
			header( 'Access-Control-Max-Age: 600' );
		}
		if ( '' === $origin ) {
			// WordPress adds it when an Origin is sent; a cache must still keep apart answers with and without one.
			header( 'Vary: Origin', false );
		}

		return $served;
	}

	/**
	 * Rate limit of the caller (signed-in user, else IP address); shop managers are not limited.
	 *
	 * @param string $scope What is counted.
	 * @param int    $limit Requests per minute.
	 * @return true|WP_Error
	 */
	private function throttle( string $scope, int $limit ) {
		if ( ! $this->headless() || current_user_can( 'manage_options' ) ) {
			return true;
		}
		$user                      = get_current_user_id();
		$who                       = $user > 0 ? 'user:' . $user : 'ip:' . self::server( 'REMOTE_ADDR' );
		$this->counted[ $scope ] ??= ( new Throttle( $scope, $limit, MINUTE_IN_SECONDS ) )->hit( $who );

		return $this->counted[ $scope ] ? true : new WP_Error( 'bs_store_too_many', __( 'Too many requests. Please wait a minute and try again.', 'bs-store' ), array( 'status' => 429 ) );
	}

	/**
	 * Whether the request sends a browser cookie that signs it in (WordPress login) or names a cart.
	 */
	private function has_browser_cookies(): bool {
		$names = array( CartController::COOKIE );
		foreach ( array( 'LOGGED_IN_COOKIE', 'AUTH_COOKIE', 'SECURE_AUTH_COOKIE' ) as $constant ) {
			if ( defined( $constant ) ) {
				$names[] = (string) constant( $constant );
			}
		}
		foreach ( $names as $name ) {
			// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- only whether it is there; REST responses are never page-cached.
			if ( isset( $_COOKIE[ $name ] ) && '' !== $_COOKIE[ $name ] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a request is one of this namespace.
	 *
	 * @param mixed $request Request.
	 */
	private static function ours( $request ): bool {
		return $request instanceof WP_REST_Request && str_starts_with( ltrim( (string) $request->get_route(), '/' ), CartController::API_NAMESPACE . '/' );
	}

	/**
	 * A server variable, sanitised; '' when absent.
	 *
	 * @param string $name Name.
	 */
	private static function server( string $name ): string {
		return isset( $_SERVER[ $name ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) : '';
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What happened.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- API failures must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
