<?php
/**
 * The visitor-facing side: the entry address, the tracking script and the event endpoint.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Controller;

use BlazingSun\AbcxTest\Model\Event;
use BlazingSun\AbcxTest\Service\TestService;
use RuntimeException;
use WP;
use WP_REST_Request;
use WP_REST_Response;

/**
 * /abcx/<slug>/ sends the visitor to one of the test's pages; on that page
 * the tracker script reports the landing and the conversion clicks to
 * POST /wp-json/bs-abcx/v1/event.
 */
final class PublicController {

	public const ENTRY_PREFIX    = 'abcx';
	public const REST_NAMESPACE  = 'bs-abcx/v1';
	public const VISITOR_COOKIE  = 'bs_abcx_vid';
	public const VARIANT_COOKIE  = 'bs_abcx_t'; // Followed by the test id; holds the visitor's variant id.
	public const TRACKER_MODULE  = 'bs-abcx-test/tracker';
	private const VISITOR_TTL    = YEAR_IN_SECONDS;
	private const ASSIGNMENT_TTL = 90 * DAY_IN_SECONDS;

	/**
	 * Tracker settings of the page being rendered, set in enqueue_tracker().
	 *
	 * @var array<string,mixed>
	 */
	private array $tracker_data = array();

	/**
	 * Constructor.
	 *
	 * @param TestService $service     Test logic.
	 * @param string      $plugin_file Absolute path of the plugin's main file.
	 */
	public function __construct(
		private readonly TestService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'parse_request', array( $this, 'handle_entry' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'script_module_data_' . self::TRACKER_MODULE, array( $this, 'tracker_data' ) );
	}

	/**
	 * Address visitors are sent to for a test.
	 *
	 * @param string $slug Test slug.
	 */
	public static function entry_url( string $slug ): string {
		return home_url( user_trailingslashit( self::ENTRY_PREFIX . '/' . $slug ) );
	}

	/**
	 * /abcx/<slug>/: picks the visitor's page, remembers it in a cookie and redirects there.
	 *
	 * @param WP $wp Current request.
	 */
	public function handle_entry( WP $wp ): void {
		if ( 1 !== preg_match( '#^' . self::ENTRY_PREFIX . '/([a-z0-9-]{1,100})$#', (string) $wp->request, $match ) ) {
			return;
		}
		$test = $this->service->find_by_slug( $match[1] );
		if ( null === $test ) {
			return; // WordPress answers with its 404.
		}

		$cookie_name = self::VARIANT_COOKIE . $test->get_id();
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- the response is a per-visitor redirect and is never cached (no-store below).
		$current = isset( $_COOKIE[ $cookie_name ] ) ? absint( wp_unslash( $_COOKIE[ $cookie_name ] ) ) : 0;
		$variant = $this->service->assign( $test, $current );
		$target  = null === $variant ? false : get_permalink( $variant->get_post_id() );
		if ( null === $variant || false === $target ) {
			return;
		}

		if ( $test->is_running() ) {
			$this->set_cookie( self::VISITOR_COOKIE, $this->service->sign_visitor_id( $this->visitor_id() ?? $this->service->new_visitor_id() ), self::VISITOR_TTL, true );
			$this->set_cookie( $cookie_name, (string) $variant->get_id(), self::ASSIGNMENT_TTL, false );
		}
		nocache_headers();
		wp_safe_redirect( $target, 302, 'BS A/B/X Test' );
		exit;
	}

	/**
	 * Loads the tracker on a page that is in a running test.
	 */
	public function enqueue_tracker(): void {
		$config = is_singular() ? $this->service->tracker_config( (int) get_queried_object_id() ) : null;
		if ( null === $config ) {
			return;
		}
		$this->tracker_data = $config + array(
			'endpoint'     => rest_url( self::REST_NAMESPACE . '/event' ),
			'cookiePrefix' => self::VARIANT_COOKIE,
		);

		foreach ( array(
			'tracker-class' => array( 'assets/js/public/classes/Tracker.js', array() ),
			'tracker'       => array( 'assets/js/public/bootstrap.js', array( 'bs-abcx-test/tracker-class' ) ),
		) as $name => list( $path, $dependencies ) ) {
			$file = dirname( $this->plugin_file ) . '/' . $path;
			wp_register_script_module( 'bs-abcx-test/' . $name, plugins_url( $path, $this->plugin_file ), $dependencies, is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0' );
		}
		wp_enqueue_script_module( self::TRACKER_MODULE );
	}

	/**
	 * Hands the tracker its settings (WordPress prints them as JSON next to the module).
	 *
	 * @param mixed $data Data collected so far.
	 * @return array<string,mixed>
	 */
	public function tracker_data( $data ): array {
		return array_merge( is_array( $data ) ? $data : array(), $this->tracker_data );
	}

	/**
	 * Registers POST bs-abcx/v1/event.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_event' ),
				'permission_callback' => array( $this, 'visitor_is_in_test' ),
				'args'                => array(
					'variant' => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'type'    => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( Event::TYPE_LANDING, Event::TYPE_CONVERSION ),
					),
				),
			)
		);
	}

	/**
	 * Only a visitor who came through the entry address may report events,
	 * and only for the page they were given: the request must carry the
	 * visitor cookie and the assignment cookie of that page's test.
	 *
	 * There is no nonce on purpose: the page HTML is served from a static
	 * cache to anonymous visitors, so a nonce printed in it would be shared
	 * and expired. The endpoint only adds a row to the plugin's own table.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function visitor_is_in_test( WP_REST_Request $request ): bool {
		$variant_id = absint( $request->get_param( 'variant' ) );
		$test_id    = $this->service->test_id_of_variant( $variant_id );
		$cookie     = self::VARIANT_COOKIE . $test_id;

		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- POST endpoint, never cached.
		return $test_id > 0 && null !== $this->visitor_id() && isset( $_COOKIE[ $cookie ] ) && absint( wp_unslash( $_COOKIE[ $cookie ] ) ) === $variant_id;
	}

	/**
	 * Records the event.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function handle_event( WP_REST_Request $request ): WP_REST_Response {
		try {
			$recorded = $this->service->record_event( absint( $request->get_param( 'variant' ) ), (string) $request->get_param( 'type' ), (string) $this->visitor_id() );
		} catch ( RuntimeException $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost event must leave a trace.
			error_log( '[bs-abcx-test] ' . $error->getMessage() );

			return new WP_REST_Response( null, 500 );
		}

		$response = new WP_REST_Response( null, $recorded ? 204 : 409 ); // 409: the test was stopped after the page was loaded.
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * The visitor id from the cookie, null when missing, malformed or not signed by this site.
	 */
	private function visitor_id(): ?string {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- read only on uncached responses (redirect, POST endpoint).
		$value = isset( $_COOKIE[ self::VISITOR_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::VISITOR_COOKIE ] ) ) : '';

		return $this->service->verified_visitor_id( $value );
	}

	/**
	 * Sends a cookie for the whole site.
	 *
	 * @param string $name      Cookie name.
	 * @param string $value     Cookie value.
	 * @param int    $ttl       Lifetime in seconds.
	 * @param bool   $http_only True to hide it from scripts.
	 */
	private function set_cookie( string $name, string $value, int $ttl, bool $http_only ): void {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- set on an uncached redirect only.
		setcookie(
			$name,
			$value,
			array(
				'expires'  => time() + $ttl,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => $http_only,
				'samesite' => 'Lax',
			)
		);
	}
}
