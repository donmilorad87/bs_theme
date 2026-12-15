<?php
/**
 * Geolocation on the public store (thirty bees FrontController::geolocationManagement()): what a visitor may do from
 * their country, their country as the default for prices and shipping, and the monthly database refresh.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Geolocation\CountryDatabase;
use BlazingSun\Store\Service\Geolocation\CountryDetector;
use BlazingSun\Store\Service\Geolocation\GeolocationRules;
use BlazingSun\Store\Service\Geolocation\PreviewCookie;
use BlazingSun\Store\Service\Geolocation\PublicAddress;
use BlazingSun\Store\Admin\Pages\GeolocationPage;
use WP_Error;
use WP_REST_Request;

/**
 * Active only when BS_GEOLOCATION_ENABLED is on and a country source exists (the trusted Cloudflare header or an
 * installed database). Store pages are the /shop/ pages and WordPress pages holding BS Store blocks; the public store
 * API is bs-store-front/v1 (payment webhooks and returns excepted). The rules apply to every visitor, logged-in
 * administrators included, as in thirty bees (the IP whitelist exempts an address); wp-admin and the ERP webservice
 * (bs-store/v1) are never limited. An administrator who chose "Preview the shop as this IP" on the
 * Geolocation screen is judged by the previewed address instead (Service\Geolocation\PreviewCookie), and
 * every front page shows them a banner with a link that ends the preview. The preview cookie is read only for a
 * logged-in administrator, and the theme's static page cache never stores pages for logged-in users.
 *
 * Static HTML cache: while geolocation is active no store page is written to the theme's page cache (DONOTCACHEPAGE,
 * no-cache headers). A cached page is served by nginx / .htaccess without PHP, so it would reach a blocked visitor,
 * and the visitor's country changes prices and taxes. Saving the Geolocation screen clears the cache (every bs_store_*
 * admin-post action does, see StorefrontCacheController), so pages cached before geolocation was switched on go too.
 *
 * Unlike thirty bees, the cart of a visitor who may not order is kept (thirty bees deletes it): the order itself is
 * refused, so nothing is lost when the country was found wrongly (travel, VPN, an outdated database).
 */
final class GeolocationController {

	public const CRON_HOOK = 'bs_store_geolocation_refresh';

	/** POST routes of the store API that put something in the cart or place an order. */
	private const ORDER_ROUTES = '#^/bs-store-front/v1/(cart/items|booking/cart|checkout(/order)?|account/reorder|account/orders/\d+/reorder|seller/exchanges/\d+/checkout)$#';

	/** Refresh the database when it is older than this (DB-IP publishes a new file each month). */
	private const MAX_AGE = 32 * DAY_IN_SECONDS;

	/**
	 * Result for this request: decision, country, source; null until needed.
	 *
	 * @var array{decision:string,country:?string,source:string}|null
	 */
	private ?array $visitor = null;

	/** Whether this request is a store page. */
	private bool $store_page = false;

	/** Whether the database credit was printed already. */
	private bool $credited = false;

	/** Whether the "not available" notice was printed in a block already. */
	private bool $block_notice = false;

	/** Country database. */
	private CountryDatabase $database;

	/** Address an administrator previews the shop as; false until read. */
	private string|false|null $preview = false;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {
		$this->database = CountryDatabase::wordpress( $config );
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'refresh' ) );
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_footer', array( $this, 'preview_banner' ) );
		if ( '1' !== $this->config->get( 'BS_GEOLOCATION_ENABLED', '0' ) ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'page' ), 0 );
		add_filter( 'bs_store_closed_view', array( $this, 'closed_view' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'rest' ), 1, 3 );
		add_filter( 'pre_render_block', array( $this, 'block' ), 10, 2 );
		add_action( 'bs_store_content', array( $this, 'order_notice' ), 5 );
		add_filter( 'bs_store_can_order', array( $this, 'can_order' ) );
		add_action( 'bs_store_content', array( $this, 'credit' ), 99 );
		add_action( 'wp_footer', array( $this, 'credit' ) );
	}

	/**
	 * Store pages: keep them out of the page cache and set the visitor's country (before StorefrontController::route).
	 */
	public function page(): void {
		$post             = is_singular() ? get_post() : null;
		$this->store_page = '' !== (string) get_query_var( StorefrontController::QUERY_VAR )
			|| ( null !== $post && str_contains( (string) $post->post_content, '<!-- wp:bs-store/' ) );
		if ( ! $this->store_page || null === $this->visitor() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page-cache convention the theme's static cache reads.
		}
		nocache_headers();
	}

	/**
	 * Filter bs_store_closed_view: the "not available in your country" page for visitors who may not see the catalogue.
	 *
	 * HTTP 403: the store refuses this visitor on purpose. Not 451 (meant for legal orders) and not thirty bees' 503
	 * (a temporary fault, which search engines retry). A 403 page is also never stored by the page cache.
	 *
	 * @param array<string,mixed>|null $view View from an earlier filter.
	 * @return array<string,mixed>|null
	 */
	public function closed_view( $view ) {
		if ( is_array( $view ) || GeolocationRules::NO_CATALOG !== $this->decision() ) {
			return $view;
		}

		return array(
			'status'           => 403,
			'template'         => 'restricted-country',
			'title'            => __( 'The store is not available in your country', 'bs-store' ),
			'canonical'        => '',
			'noindex'          => true,
			'breadcrumb'       => array(),
			'schema'           => array(),
			'meta_title'       => '',
			'meta_description' => '',
			'image'            => 0,
			'og_type'          => 'website',
		);
	}

	/**
	 * Store API: no catalogue = nothing but the cart count and payment callbacks; no order = no adding to the cart
	 * and no order.
	 *
	 * @param mixed           $result  Response so far.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function rest( $result, $server, $request ) {
		unset( $server );
		$route = $request instanceof WP_REST_Request ? (string) $request->get_route() : '';
		if ( null !== $result || ! str_starts_with( $route, '/' . CartController::API_NAMESPACE . '/' ) || str_starts_with( $route, '/' . CartController::API_NAMESPACE . '/payment/' ) ) {
			return $result;
		}
		$decision = $this->decision();
		$method   = $request->get_method();
		if ( GeolocationRules::NO_CATALOG === $decision && ! ( 'GET' === $method && '/' . CartController::API_NAMESPACE . '/cart' === $route ) ) {
			return new WP_Error( 'bs_store_geolocation', __( 'The store is not available in your country.', 'bs-store' ), array( 'status' => 403 ) );
		}
		if ( GeolocationRules::NO_ORDER === $decision && 'POST' === $method && 1 === preg_match( self::ORDER_ROUTES, $route ) ) {
			return new WP_Error( 'bs_store_geolocation', __( 'Orders cannot be placed from your country.', 'bs-store' ), array( 'status' => 403 ) );
		}

		return $result;
	}

	/**
	 * Store blocks on an ordinary WordPress page: one short notice instead of the catalogue (the mini-cart stays).
	 *
	 * @param string|null         $html  Block output so far.
	 * @param array<string,mixed> $block Parsed block.
	 */
	public function block( $html, $block ): ?string {
		$name = is_array( $block ) ? (string) ( $block['blockName'] ?? '' ) : '';
		if ( null !== $html || ! str_starts_with( $name, 'bs-store/' ) || 'bs-store/mini-cart' === $name || GeolocationRules::NO_CATALOG !== $this->decision() ) {
			return $html;
		}
		if ( $this->block_notice ) {
			return '';
		}
		$this->block_notice = true;

		return '<p class="bs-store-geo-notice">' . esc_html__( 'Sorry, our store does not sell to your country, so the catalogue is not available here.', 'bs-store' ) . '</p>';
	}

	/**
	 * Filter bs_store_can_order: no add-to-cart or booking form for a visitor from a country the store does not sell to
	 * (the cart and checkout routes refuse them anyway).
	 *
	 * @param mixed $can_order Whether ordering is allowed so far.
	 */
	public function can_order( $can_order ): bool {
		return (bool) $can_order && GeolocationRules::FULL === $this->decision();
	}

	/**
	 * Store pages for visitors who may not order: a notice above the page.
	 */
	public function order_notice(): void {
		if ( GeolocationRules::NO_ORDER === $this->decision() ) {
			echo '<p class="bs-store-geo-notice" role="status">' . esc_html__( 'You can browse our catalogue, but orders cannot be placed from your country.', 'bs-store' ) . '</p>';
		}
	}

	/**
	 * Store pages that used the IP database get the credit its licence asks for (DB-IP: CC BY 4.0, "a link back to
	 * DB-IP.com on pages that display or use results"; MaxMind GeoLite2: EULA attribution): below the store content on
	 * /shop/ pages, in the footer on WordPress pages with store blocks.
	 */
	public function credit(): void {
		if ( $this->credited || ! $this->store_page || 'database' !== ( $this->visitor()['source'] ?? '' ) ) {
			return;
		}
		$this->credited = true;
		$credit         = self::credit_link( (string) ( $this->database->info()['vendor'] ?? '' ) );
		if ( null !== $credit ) {
			echo '<p class="bs-store-geo-credit"><small><a href="' . esc_url( $credit['url'] ) . '">' . esc_html( $credit['text'] ) . '</a></small></p>';
		}
	}

	/**
	 * Credit link for a database vendor, null when none is needed.
	 *
	 * @param string $vendor dbip | maxmind | ''.
	 * @return array{url:string,text:string}|null
	 */
	public static function credit_link( string $vendor ): ?array {
		return match ( $vendor ) {
			'dbip'    => array(
				'url'  => 'https://db-ip.com',
				'text' => __( 'IP Geolocation by DB-IP', 'bs-store' ),
			),
			'maxmind' => array(
				'url'  => 'https://www.maxmind.com',
				'text' => __( 'This product includes GeoLite Data created by MaxMind, available from https://www.maxmind.com.', 'bs-store' ),
			),
			default   => null,
		};
	}

	/**
	 * Administrators previewing the shop as another address: a banner with the address, its country and a stop link.
	 */
	public function preview_banner(): void {
		$ip = $this->preview_ip();
		if ( null === $ip ) {
			return;
		}
		$found = CountryDetector::explain( $ip, $this->database->reader() );
		$stop  = wp_nonce_url( admin_url( 'admin-post.php?action=bs_store_geolocation_preview_stop' ), GeolocationPage::SLUG );
		$state = '1' === $this->config->get( 'BS_GEOLOCATION_ENABLED', '0' ) ? '' : ' ' . __( 'Geolocation is switched off, so nothing is limited.', 'bs-store' );
		printf(
			'<div class="bs-store-geo-preview" role="status">%1$s%2$s <a href="%3$s">%4$s</a></div>',
			/* translators: 1: IP address, 2: country code or why there is none. */
			esc_html( sprintf( __( 'Only you see this: previewing the shop as %1$s (%2$s).', 'bs-store' ), $ip, $found['country'] ?? GeolocationPage::reason_label( $found['reason'] ) ) ),
			esc_html( $state ),
			esc_url( $stop ),
			esc_html__( 'Stop the preview', 'bs-store' )
		);
	}

	/**
	 * Cron: downloads a new database when automatic updates are on and the installed one is a month old — from
	 * MaxMind when an account ID and licence key are saved, else DB-IP's free file.
	 */
	public function refresh(): void {
		$built = (int) ( $this->database->info()['built'] ?? 0 );
		if ( '1' !== $this->config->get( 'BS_GEOLOCATION_AUTO_UPDATE', '0' ) || time() - $built <= self::MAX_AGE ) {
			return;
		}
		$account = (string) $this->config->get( 'BS_MAXMIND_ACCOUNT_ID', '' );
		if ( '' === $account ) {
			$this->database->download( time() );
			return;
		}
		$this->database->download_maxmind( $account, (string) $this->config->get( 'BS_MAXMIND_LICENSE_KEY', '' ), (string) $this->config->get( 'BS_MAXMIND_EDITION', 'GeoLite2-City' ) );
	}

	/**
	 * Decision for this visitor. As in thirty bees, the storefront rules apply to everyone, logged-in administrators
	 * included (the IP whitelist is the way to exempt an address); wp-admin and the ERP webservice are never limited.
	 */
	private function decision(): string {
		return $this->visitor()['decision'] ?? GeolocationRules::FULL;
	}

	/**
	 * Country and decision for this visitor (once per request); null when no country source is available.
	 * The visitor's country becomes BS_COUNTRY_DEFAULT for this request when they may use the store and the country is
	 * active in the store.
	 *
	 * @return array{decision:string,country:?string,source:string}|null
	 */
	private function visitor(): ?array {
		if ( null !== $this->visitor ) {
			return $this->visitor;
		}
		$detector = new CountryDetector( $this->database->reader(), '1' === $this->config->get( 'BS_GEOLOCATION_CLOUDFLARE', '0' ) );
		if ( ! $detector->available() ) {
			return null;
		}
		$ip     = $this->client_ip();
		$header = null === $this->preview_ip() && isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) : '';
		$found  = $detector->detect( $ip, $header );
		$reader = $this->database->reader();
		$rules  = GeolocationRules::from_settings(
			$this->config->get( 'BS_ALLOWED_COUNTRIES' ),
			$this->config->get( 'BS_GEOLOCATION_BEHAVIOR' ),
			$this->config->get( 'BS_GEOLOCATION_NA_BEHAVIOR' ),
			$this->config->get( 'BS_GEOLOCATION_WHITELIST' ),
			$this->config->get( 'BS_GEOLOCATION_PRIVATE' ),
			// Called only for a private network address with BS_GEOLOCATION_PRIVATE = public; that visitor gets the
			// country of the network's public address for prices too.
			static function () use ( &$found, $reader ): ?string {
				$public           = PublicAddress::current();
				$found['country'] = null === $public || null === $reader ? null : $reader->country( $public );
				return $found['country'];
			}
		);
		$this->visitor = array( 'decision' => $rules->decide( $ip, $found['country'] ) ) + $found;
		if ( GeolocationRules::FULL === $this->visitor['decision'] && null !== $found['country'] ) {
			$country = Country::paginate(
				array(
					'where'    => array(
						'iso_code' => $found['country'],
						'active'   => 1,
					),
					'per_page' => 1,
				)
			)['rows'];
			if ( array() !== $country ) {
				$this->config->override( 'BS_COUNTRY_DEFAULT', (string) $country[0]->id() );
			}
		}

		return $this->visitor;
	}

	/**
	 * Visitor address: REMOTE_ADDR only (the web server sets it from trusted proxies; X-Forwarded-For is never read).
	 * With WP_DEBUG on, the filter bs_store_geolocation_test_ip may replace it — a filter is added only by code, never
	 * by a request, and WP_DEBUG keeps a forgotten test plugin from changing a live shop.
	 */
	private function client_ip(): string {
		$preview = $this->preview_ip();
		if ( null !== $preview ) {
			return $preview;
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			/**
			 * Test only (WP_DEBUG): the address geolocation uses instead of REMOTE_ADDR.
			 *
			 * @param string $ip Visitor address.
			 */
			$ip = (string) apply_filters( 'bs_store_geolocation_test_ip', $ip );
		}

		return $ip;
	}

	/**
	 * Address of the administrator's preview, null when there is none (or the user is not an administrator).
	 */
	private function preview_ip(): ?string {
		if ( false === $this->preview ) {
			// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- read only for a logged-in administrator, whose pages are never cached.
			$value         = isset( $_COOKIE[ PreviewCookie::NAME ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ PreviewCookie::NAME ] ) ) : '';
			$this->preview = '' !== $value && current_user_can( AdminController::CAPABILITY ) ? PreviewCookie::read( $value, get_current_user_id(), time(), wp_salt( 'auth' ) ) : null;
		}

		return $this->preview;
	}
}
