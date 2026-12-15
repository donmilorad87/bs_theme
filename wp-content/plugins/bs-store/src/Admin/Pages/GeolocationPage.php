<?php
/**
 * Preferences → Geolocation (thirty bees AdminGeolocation): which countries may use the store, what other visitors
 * may do, the IP whitelist, and the IP → country database.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Controller\GeolocationController;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Geolocation\CountryDatabase;
use BlazingSun\Store\Service\Geolocation\CountryDetector;
use BlazingSun\Store\Service\Geolocation\GeolocationRules;
use BlazingSun\Store\Service\Geolocation\IpAddress;
use BlazingSun\Store\Service\Geolocation\PreviewCookie;
use BlazingSun\Store\Service\Geolocation\PublicAddress;
use BlazingSun\Store\Service\StoreLinks;

/**
 * thirty bees chooses a geolocation module; here the country comes from the Cloudflare header (when trusted) or a
 * database file installed on the MaxMind Geolocation screen (MaxMindPage; DB-IP's free file can be downloaded here)
 * — see Controller\GeolocationController for the runtime. The top of the screen shows the address the shop sees for
 * the owner, the "Test an IP address" box, and the admin-only "Preview the shop as this IP" switch.
 */
final class GeolocationPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-geolocation';

	/** Behaviour settings and the values they accept. */
	private const BEHAVIORS = array( 'BS_GEOLOCATION_BEHAVIOR', 'BS_GEOLOCATION_NA_BEHAVIOR' );

	/** Yes / no settings of the form. */
	private const SWITCHES = array( 'BS_GEOLOCATION_ENABLED', 'BS_GEOLOCATION_CLOUDFLARE', 'BS_GEOLOCATION_AUTO_UPDATE' );

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_geolocation_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_geolocation_download', array( $this, 'handle_download' ) );
		add_action( 'admin_post_bs_store_geolocation_preview', array( $this, 'handle_preview' ) );
		add_action( 'admin_post_bs_store_geolocation_preview_stop', array( $this, 'handle_preview_stop' ) );
		add_action( 'admin_post_bs_store_geolocation_lookup', array( $this, 'handle_lookup' ) );
	}

	/**
	 * Saves the settings; nothing is saved when the country list is empty or a whitelist entry is not valid.
	 */
	public function handle_save(): void {
		$this->guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$known     = array_map( static fn( Country $country ): string => strtoupper( (string) $country->get( 'iso_code' ) ), $this->countries() );
		$posted    = isset( $_POST['countries'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['countries'] ) ) : array();
		$countries = array_values( array_intersect( array_map( 'strtoupper', $posted ), $known ) );
		$whitelist = IpAddress::parse_list( isset( $_POST['BS_GEOLOCATION_WHITELIST'] ) ? sanitize_textarea_field( wp_unslash( $_POST['BS_GEOLOCATION_WHITELIST'] ) ) : '' );
		if ( array() === $countries ) {
			$this->redirect( 'geo_no_countries' );
		}
		if ( array() !== $whitelist['invalid'] ) {
			$this->redirect( 'geo_bad_whitelist' );
		}
		$values = array(
			'BS_ALLOWED_COUNTRIES'     => implode( ',', $countries ),
			'BS_GEOLOCATION_WHITELIST' => implode( ',', $whitelist['valid'] ),
			'BS_GEOLOCATION_PRIVATE'   => GeolocationRules::private_mode( isset( $_POST['BS_GEOLOCATION_PRIVATE'] ) ? sanitize_key( wp_unslash( $_POST['BS_GEOLOCATION_PRIVATE'] ) ) : null ),
		);
		foreach ( self::SWITCHES as $name ) {
			$values[ $name ] = empty( $_POST[ $name ] ) ? '0' : '1';
		}
		foreach ( self::BEHAVIORS as $name ) {
			$value           = isset( $_POST[ $name ] ) ? (int) $_POST[ $name ] : GeolocationRules::BEHAVIOR_ALL;
			$values[ $name ] = (string) ( in_array( $value, array( GeolocationRules::BEHAVIOR_ALL, GeolocationRules::BEHAVIOR_NO_CATALOG, GeolocationRules::BEHAVIOR_NO_ORDER ), true ) ? $value : GeolocationRules::BEHAVIOR_ALL );
		}
		// phpcs:enable
		$done = true;
		foreach ( $values as $name => $value ) {
			$done = $this->config->set( $name, $value ) && $done;
		}
		$this->schedule( '1' === $values['BS_GEOLOCATION_AUTO_UPDATE'] );
		if ( $done && ! $this->available() ) {
			$this->redirect( 'geo_saved_no_database' );
		}
		$this->redirect( $done ? 'saved' : 'failed' );
	}

	/**
	 * Downloads DB-IP's free country database.
	 */
	public function handle_download(): void {
		$this->guard();
		$this->redirect( CountryDatabase::wordpress( $this->config )->download( time() ) ? 'geo_installed' : 'geo_download_failed' );
	}

	/**
	 * "Look up again": asks the outside service for this network's public address now.
	 */
	public function handle_lookup(): void {
		$this->guard();
		$this->redirect( null === PublicAddress::current( true ) ? 'geo_lookup_failed' : 'geo_lookup_done' );
	}

	/**
	 * Starts "Preview the shop as this IP" for the current administrator (a signed cookie for one hour) and opens
	 * the shop.
	 */
	public function handle_preview(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$ip    = isset( $_POST['bs_store_geo_preview'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['bs_store_geo_preview'] ) ) ) : '';
		$value = PreviewCookie::value( $ip, get_current_user_id(), time() + PreviewCookie::LIFETIME, wp_salt( 'auth' ) );
		if ( '' === $value ) {
			$this->redirect( 'geo_bad_ip' );
		}
		self::cookie( $value, time() + PreviewCookie::LIFETIME );
		wp_safe_redirect( StoreLinks::current()->home() );
		exit;
	}

	/**
	 * Ends the preview and goes back to the page the administrator came from.
	 */
	public function handle_preview_stop(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
		self::cookie( '', time() - YEAR_IN_SECONDS );
		$back = wp_get_referer();
		wp_safe_redirect( false === $back ? add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) : $back );
		exit;
	}

	/**
	 * What the screen says when an address has no country (reason from CountryDetector::explain()).
	 *
	 * @param string $reason Reason code.
	 */
	public static function reason_label( string $reason ): string {
		return match ( $reason ) {
			'loopback'    => __( 'this computer itself (loopback), which no database can place', 'bs-store' ),
			'private'     => __( 'a private network address (home, office or Docker network), which no database can place', 'bs-store' ),
			'reserved'    => __( 'a reserved address range, which no database can place', 'bs-store' ),
			'no_database' => __( 'no country database is installed', 'bs-store' ),
			'not_found'   => __( 'this address is not in the country database', 'bs-store' ),
			'invalid'     => __( 'not a valid IP address', 'bs-store' ),
			default       => __( 'unknown', 'bs-store' ),
		};
	}

	/**
	 * Sets or clears the preview cookie (HTTP only, this site's paths, secure on HTTPS).
	 *
	 * @param string $value   Value; '' clears it.
	 * @param int    $expires Unix time.
	 */
	private static function cookie( string $value, int $expires ): void {
		$options = array(
			'expires'  => $expires,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( PreviewCookie::NAME, $value, $options ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- admin-only preview cookie; never set for visitors.
		if ( SITECOOKIEPATH !== COOKIEPATH ) {
			setcookie( PreviewCookie::NAME, $value, array( 'path' => SITECOOKIEPATH ) + $options ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- same cookie for a site in a sub-folder.
		}
	}

	/**
	 * Whether a country source exists (an installed database, or the trusted Cloudflare header).
	 */
	private function available(): bool {
		return ( new CountryDetector( CountryDatabase::wordpress( $this->config )->reader(), '1' === $this->config->get( 'BS_GEOLOCATION_CLOUDFLARE', '0' ) ) )->available();
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		wp_enqueue_script( 'bs-store-geolocation', plugins_url( 'assets/js/admin/geolocation.js', $this->plugin_file ), array(), (string) filemtime( dirname( $this->plugin_file ) . '/assets/js/admin/geolocation.js' ), true );
		$database = CountryDatabase::wordpress( $this->config );
		$info     = $database->info();
		$bs_store = array(
			'slug'      => self::SLUG,
			'settings'  => $this->settings(),
			'countries' => $this->countries(),
			'available' => $this->available(),
			'info'      => $info,
			'credit'    => GeolocationController::credit_link( (string) ( $info['vendor'] ?? '' ) ),
			'test'      => $this->test( $database ),
			'address'   => $this->address( $database ),
			'preview'   => $this->preview(),
			'maxmind'   => add_query_arg( 'page', MaxMindPage::SLUG, admin_url( 'admin.php' ) ),
			'notice'    => OrderAdmin::notice( self::notices() ),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/geolocation.php';
	}

	/**
	 * Saved settings with their defaults.
	 *
	 * @return array<string,mixed>
	 */
	private function settings(): array {
		$settings = array();
		foreach ( self::SWITCHES as $name ) {
			$settings[ $name ] = '1' === $this->config->get( $name, '0' );
		}
		$settings['BS_GEOLOCATION_BEHAVIOR']    = (int) $this->config->get( 'BS_GEOLOCATION_BEHAVIOR', '0' );
		$settings['BS_GEOLOCATION_NA_BEHAVIOR'] = (int) $this->config->get( 'BS_GEOLOCATION_NA_BEHAVIOR', '-1' );
		$settings['BS_ALLOWED_COUNTRIES']       = array_filter( explode( ',', (string) $this->config->get( 'BS_ALLOWED_COUNTRIES', '' ) ) );
		$settings['BS_GEOLOCATION_PRIVATE']     = GeolocationRules::private_mode( $this->config->get( 'BS_GEOLOCATION_PRIVATE', GeolocationRules::PRIVATE_UNKNOWN ) );
		$settings['BS_GEOLOCATION_WHITELIST']   = str_replace( ',', "\n", (string) $this->config->get( 'BS_GEOLOCATION_WHITELIST', '' ) );

		return $settings;
	}

	/**
	 * Result of the "Test an IP address" box, null when no address was asked for.
	 *
	 * @param CountryDatabase $database Country database.
	 * @return array{ip:string,valid:bool,country:?string,reason:string,decision:string}|null
	 */
	private function test( CountryDatabase $database ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup, nothing is changed.
		$ip = isset( $_GET['bs_store_geo_test'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['bs_store_geo_test'] ) ) ) : '';
		if ( '' === $ip ) {
			return null;
		}
		$valid   = null !== IpAddress::binary( $ip );
		$found   = CountryDetector::explain( $ip, $database->reader() );
		$country = $found['country'];
		$rules   = GeolocationRules::from_settings(
			$this->config->get( 'BS_ALLOWED_COUNTRIES' ),
			$this->config->get( 'BS_GEOLOCATION_BEHAVIOR' ),
			$this->config->get( 'BS_GEOLOCATION_NA_BEHAVIOR' ),
			$this->config->get( 'BS_GEOLOCATION_WHITELIST' ),
			$this->config->get( 'BS_GEOLOCATION_PRIVATE' ),
			fn(): ?string => $this->public_address( $database )['country']
		);

		return array(
			'ip'       => $ip,
			'valid'    => $valid,
			'country'  => $country,
			'reason'   => $found['reason'],
			'decision' => $valid ? $rules->decide( $ip, $country ) : GeolocationRules::FULL,
		);
	}

	/**
	 * The address the shop sees for the current request, with its country or the reason it has none.
	 *
	 * @param CountryDatabase $database Country database.
	 * For a private address also: private (BS_GEOLOCATION_PRIVATE) and public (public_address()).
	 *
	 * @param CountryDatabase $database Country database.
	 * @return array<string,mixed>
	 */
	private function address( CountryDatabase $database ): array {
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$address = array( 'ip' => $ip ) + CountryDetector::explain( $ip, $database->reader() );
		if ( 'private' === $address['reason'] ) {
			$address['private'] = GeolocationRules::private_mode( $this->config->get( 'BS_GEOLOCATION_PRIVATE' ) );
			$address['public']  = GeolocationRules::PRIVATE_PUBLIC === $address['private'] ? $this->public_address( $database ) : null;
		}

		return $address;
	}

	/**
	 * This network's public address and its country (for BS_GEOLOCATION_PRIVATE = public). The outside service is asked
	 * only while geolocation is on and the setting is "public"; otherwise the last address found is shown.
	 *
	 * @param CountryDatabase $database Country database.
	 * @return array{ip:?string,country:?string,name?:?string,reason:string}
	 */
	private function public_address( CountryDatabase $database ): array {
		$ask = '1' === $this->config->get( 'BS_GEOLOCATION_ENABLED', '0' ) && GeolocationRules::PRIVATE_PUBLIC === GeolocationRules::private_mode( $this->config->get( 'BS_GEOLOCATION_PRIVATE' ) );
		$ip  = $ask ? PublicAddress::current() : PublicAddress::stored()['ip'];
		if ( null === $ip || '' === $ip ) {
			return array(
				'ip'      => null,
				'country' => null,
				'reason'  => 'none',
			);
		}

		$found = CountryDetector::explain( $ip, $database->reader() );
		$named = null === $found['country'] ? array() : Country::paginate(
			array(
				'where'    => array( 'iso_code' => $found['country'] ),
				'per_page' => 1,
			)
		)['rows'];

		return array(
			'ip'   => $ip,
			'name' => array() === $named ? $found['country'] : (string) $named[0]->get( 'name' ),
		) + $found;
	}

	/**
	 * Address of the current administrator's preview, null when none.
	 */
	private function preview(): ?string {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- wp-admin, never cached.
		$value = isset( $_COOKIE[ PreviewCookie::NAME ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ PreviewCookie::NAME ] ) ) : '';

		return '' === $value ? null : PreviewCookie::read( $value, get_current_user_id(), time(), wp_salt( 'auth' ) );
	}

	/**
	 * Every country of the store, by name.
	 *
	 * @return Country[]
	 */
	private function countries(): array {
		return Country::paginate(
			array(
				'orderby'  => 'name',
				'per_page' => 5000,
			)
		)['rows'];
	}

	/**
	 * Schedules or removes the daily check for a new database.
	 *
	 * @param bool $on Whether automatic updates are on.
	 */
	private function schedule( bool $on ): void {
		$next = wp_next_scheduled( GeolocationController::CRON_HOOK );
		if ( $on && false === $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', GeolocationController::CRON_HOOK );
		} elseif ( ! $on && false !== $next ) {
			wp_clear_scheduled_hook( GeolocationController::CRON_HOOK );
		}
	}

	/**
	 * Messages of this screen.
	 *
	 * @return array<string,array{type:string,text:string}>
	 */
	private static function notices(): array {
		return array(
			'geo_no_countries'      => array(
				'type' => 'error',
				'text' => __( 'Choose at least one country that can use the store. Nothing was saved.', 'bs-store' ),
			),
			'geo_bad_whitelist'     => array(
				'type' => 'error',
				'text' => __( 'Some lines of the IP address list are not IP addresses. Use one per line, like 66.249.64, 10.0.0.0/8 or 2001:db8::/32. Nothing was saved.', 'bs-store' ),
			),
			'geo_installed'         => array(
				'type' => 'success',
				'text' => __( 'The country database is installed.', 'bs-store' ),
			),
			'geo_download_failed'   => array(
				'type' => 'error',
				'text' => __( 'The country database could not be downloaded. Try again later, or download it yourself and upload it below; the details are in the error log.', 'bs-store' ),
			),
			'geo_saved_no_database' => array(
				'type' => 'warning',
				'text' => __( 'Saved, but geolocation cannot work yet: no country database is installed. Install one on the MaxMind Geolocation screen (link below) or download the free DB-IP database.', 'bs-store' ),
			),
			'geo_lookup_done'       => array(
				'type' => 'success',
				'text' => __( 'This network\'s public address was looked up again.', 'bs-store' ),
			),
			'geo_lookup_failed'     => array(
				'type' => 'error',
				'text' => __( 'This network\'s public address could not be found. Visitors on a private network get what you chose for "Visitors whose country cannot be found" until it is found; the details are in the error log.', 'bs-store' ),
			),
			'geo_bad_ip'            => array(
				'type' => 'error',
				'text' => __( 'Type a valid IP address to preview the shop as, like 8.8.8.8 or 2001:4860::8888.', 'bs-store' ),
			),
		);
	}

	/**
	 * Stops the request unless the user may manage the store and sent a valid nonce.
	 */
	private function guard(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
	}

	/**
	 * Back to this page with a notice code.
	 *
	 * @param string $notice Notice code.
	 */
	private function redirect( string $notice ): never {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => self::SLUG,
					'bs_store_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
