<?php
/**
 * Preferences → MaxMind Geolocation (thirty bees module "maxmindgeoip2", its configure page): the installed MaxMind
 * database, the upload form with the four steps to get the file, the automatic download with the owner's MaxMind
 * account, and where to put the file by FTP.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Controller\GeolocationController;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Geolocation\CountryDatabase;
use BlazingSun\Store\Service\Geolocation\MaxMindDownload;

/**
 * thirty bees' module keeps the file at tools/geoip/db.mmdb and reads it with MaxMind's reader; here the file is
 * CountryDatabase::MAXMIND_FILE in the store's private folder, read by Service\Geolocation\MmdbReader (no
 * extension, no vendor code). The lookup is the same: database → country ISO code, unknown address → no country.
 * Unlike thirty bees, the .tar.gz MaxMind hands out can be uploaded as it is.
 */
final class MaxMindPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-maxmind';

	/** Links of thirty bees' instructions. */
	public const SIGNUP_URL = 'https://www.maxmind.com/en/geolite2/signup';
	public const LOGIN_URL  = 'https://www.maxmind.com/en/account/login';

	/** File names the upload accepts. */
	private const UPLOAD_NAMES = '/\.(mmdb|mmdb\.gz|tar\.gz|tgz|tar)$/i';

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
		add_action( 'admin_post_bs_store_maxmind_upload', array( $this, 'handle_upload' ) );
		add_action( 'admin_post_bs_store_maxmind_account', array( $this, 'handle_account' ) );
	}

	/**
	 * Installs the uploaded database (.mmdb, .mmdb.gz, or MaxMind's .tar.gz as downloaded); the current file is
	 * replaced only when the new one opens as a country or city database.
	 */
	public function handle_upload(): void {
		$this->guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); tmp_name is a path made by PHP, checked with is_uploaded_file(); the name is only matched against an allow-list.
		$error = isset( $_FILES['database']['error'] ) ? (int) $_FILES['database']['error'] : UPLOAD_ERR_NO_FILE;
		$name  = isset( $_FILES['database']['name'] ) ? sanitize_file_name( wp_unslash( (string) $_FILES['database']['name'] ) ) : '';
		$file  = isset( $_FILES['database']['tmp_name'] ) ? (string) $_FILES['database']['tmp_name'] : '';
		// phpcs:enable
		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			$this->redirect( 'mm_too_large' );
		}
		if ( UPLOAD_ERR_OK !== $error || 1 !== preg_match( self::UPLOAD_NAMES, $name ) ) {
			$this->redirect( 'mm_invalid_type' );
		}
		$done = '' !== $file && is_uploaded_file( $file ) && CountryDatabase::wordpress( $this->config )->install( $file );
		$this->redirect( $done ? 'mm_installed' : 'mm_invalid_db' );
	}

	/**
	 * Saves the MaxMind account ID, licence key (kept when the field is left empty) and edition; with "Save and
	 * download now", downloads the database too.
	 */
	public function handle_account(): void {
		$this->guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$account = isset( $_POST['BS_MAXMIND_ACCOUNT_ID'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['BS_MAXMIND_ACCOUNT_ID'] ) ) ) : '';
		$key     = isset( $_POST['BS_MAXMIND_LICENSE_KEY'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['BS_MAXMIND_LICENSE_KEY'] ) ) ) : '';
		$edition = isset( $_POST['BS_MAXMIND_EDITION'] ) ? sanitize_text_field( wp_unslash( $_POST['BS_MAXMIND_EDITION'] ) ) : '';
		$fetch   = ! empty( $_POST['bs_store_download'] );
		// phpcs:enable
		$key = '' === $key ? (string) $this->config->get( 'BS_MAXMIND_LICENSE_KEY', '' ) : $key;
		if ( '' !== $account && null === MaxMindDownload::request( $account, $key, $edition ) ) {
			$this->redirect( 'mm_bad_account' );
		}
		$done = $this->config->set( 'BS_MAXMIND_ACCOUNT_ID', $account )
			&& $this->config->set( 'BS_MAXMIND_LICENSE_KEY', '' === $account ? '' : $key )
			&& $this->config->set( 'BS_MAXMIND_EDITION', in_array( $edition, MaxMindDownload::EDITIONS, true ) ? $edition : MaxMindDownload::EDITIONS[0] );
		if ( ! $done || ! $fetch ) {
			$this->redirect( $done ? 'saved' : 'failed' );
		}
		$result = CountryDatabase::wordpress( $this->config )->download_maxmind( $account, $key, $edition );
		$this->redirect( '' === $result ? 'mm_installed' : 'mm_download_' . $result );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		wp_enqueue_script( 'bs-store-geolocation', plugins_url( 'assets/js/admin/geolocation.js', $this->plugin_file ), array(), (string) filemtime( dirname( $this->plugin_file ) . '/assets/js/admin/geolocation.js' ), true );
		$database = CountryDatabase::wordpress( $this->config );
		if ( ! $database->ensure_folder() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the FTP folder must exist.
			error_log( '[bs-store] Geolocation: the database folder cannot be created.' );
		}
		$info     = $database->info();
		$full     = $database->maxmind_path();
		$bs_store = array(
			'slug'        => self::SLUG,
			'info'        => $info,
			'credit'      => GeolocationController::credit_link( (string) ( $info['vendor'] ?? '' ) ),
			'full_path'   => $full,
			'local_path'  => str_starts_with( $full, ABSPATH ) ? substr( $full, strlen( ABSPATH ) ) : $full,
			'account'     => (string) $this->config->get( 'BS_MAXMIND_ACCOUNT_ID', '' ),
			'has_key'     => '' !== (string) $this->config->get( 'BS_MAXMIND_LICENSE_KEY', '' ),
			'edition'     => (string) $this->config->get( 'BS_MAXMIND_EDITION', MaxMindDownload::EDITIONS[0] ),
			'auto_update' => '1' === $this->config->get( 'BS_GEOLOCATION_AUTO_UPDATE', '0' ),
			'geolocation' => add_query_arg( 'page', GeolocationPage::SLUG, admin_url( 'admin.php' ) ),
			'max_size'    => size_format( wp_max_upload_size() ),
			'notice'      => OrderAdmin::notice( self::notices() ),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/maxmind.php';
	}

	/**
	 * Messages of this screen.
	 *
	 * @return array<string,array{type:string,text:string}>
	 */
	private static function notices(): array {
		$error = static fn( string $text ): array => array(
			'type' => 'error',
			'text' => $text,
		);

		return array(
			'mm_installed'            => array(
				'type' => 'success',
				'text' => __( 'The database is installed. Geolocation uses it from now on.', 'bs-store' ),
			),
			'mm_invalid_type'         => $error( __( 'Invalid file type. Upload GeoLite2-City.mmdb, or the .tar.gz file exactly as MaxMind gave it to you.', 'bs-store' ) ),
			'mm_invalid_db'           => $error( __( 'Uploaded file is not a valid MaxMind database. The database you had stays in use; the details are in the error log.', 'bs-store' ) ),
			'mm_too_large'            => $error( __( 'The file is larger than this server accepts. Upload it by FTP instead, as described under Troubleshooting.', 'bs-store' ) ),
			'mm_bad_account'          => $error( __( 'The account ID must be a number and the licence key letters, digits and underscores, as shown in your MaxMind account. Nothing was saved.', 'bs-store' ) ),
			'mm_download_credentials' => $error( __( 'Enter your MaxMind account ID and licence key first.', 'bs-store' ) ),
			'mm_download_denied'      => $error( __( 'MaxMind refused the account ID or licence key. Check both in your MaxMind account (Manage License Keys); a new key can take a few minutes to work.', 'bs-store' ) ),
			'mm_download_failed'      => $error( __( 'The database could not be downloaded from MaxMind. Try again later, or download it yourself and upload it above; the details are in the error log.', 'bs-store' ) ),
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
