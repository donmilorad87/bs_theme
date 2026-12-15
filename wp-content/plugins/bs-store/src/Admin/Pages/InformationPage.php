<?php
/**
 * Configuration Information: what the store runs on, read-only.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Sections\AdvancedParameters;
use BlazingSun\Store\Database\Migrator;
use BlazingSun\Store\Service\Configuration;

/**
 * Configuration Information page. Also warns on the multistore screens while multistore is off.
 */
final class InformationPage implements CustomScreenInterface {

	/** PHP extensions the store and WordPress' media and HTTP functions rely on. */
	private const EXTENSIONS = array( 'curl', 'dom', 'gd', 'intl', 'json', 'mbstring', 'openssl', 'zip' );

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
	 * The multistore screens are plain list screens, so this section's page class adds their notice.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'multistore_notice' ) );
	}

	/**
	 * Notice on the multistore screens while multistore is off.
	 */
	public function multistore_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to show a notice.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, AdvancedParameters::MULTISTORE_SLUGS, true ) || '1' === $this->config->get( 'BS_MULTISHOP_FEATURE_ACTIVE', '0' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Multistore is off, so only the default shop is used and these settings have no effect.', 'bs-store' ),
			esc_url( add_query_arg( 'page', 'bs-store-advanced-settings', admin_url( 'admin.php' ) ) ),
			esc_html__( 'Switch it on in Advanced Settings.', 'bs-store' )
		);
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		global $wpdb;
		$expected   = ( new Migrator( $wpdb, dirname( $this->plugin_file ) . '/data' ) )->table_names();
		$like       = $wpdb->esc_like( $wpdb->prefix . 'bs_store_' ) . '%';
		$found      = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- live check of the store's tables.
		$uploads    = wp_upload_dir();
		$extensions = array();
		foreach ( self::EXTENSIONS as $extension ) {
			$extensions[ $extension ] = extension_loaded( $extension );
		}

		$bs_store = array(
			'versions'   => array(
				__( 'Store plugin', 'bs-store' )    => (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'],
				__( 'Store database', 'bs-store' )  => (string) get_option( 'bs_store_db_version', '—' ),
				__( 'WordPress', 'bs-store' )       => (string) get_bloginfo( 'version' ),
				__( 'PHP', 'bs-store' )             => PHP_VERSION,
				__( 'MySQL / MariaDB', 'bs-store' ) => (string) $wpdb->db_server_info(),
				__( 'Memory limit', 'bs-store' )    => (string) ini_get( 'memory_limit' ),
				__( 'Largest upload', 'bs-store' )  => (string) size_format( wp_max_upload_size() ),
				__( 'Object cache', 'bs-store' )    => $this->cache_backend(),
			),
			'extensions' => $extensions,
			'uploads'    => array(
				'path'     => (string) $uploads['basedir'],
				'writable' => wp_is_writable( $uploads['basedir'] ),
			),
			'tables'     => array(
				'expected' => count( $expected ),
				'found'    => count( array_intersect( $expected, is_array( $found ) ? $found : array() ) ),
				'missing'  => array_values( array_diff( $expected, is_array( $found ) ? $found : array() ) ),
			),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/information.php';
	}

	/**
	 * Name of the object cache in use: the backend of the theme's tiered cache, another drop-in's class, or none.
	 */
	private function cache_backend(): string {
		$cache = $GLOBALS['wp_object_cache'] ?? null;
		if ( ! wp_using_ext_object_cache() || ! is_object( $cache ) ) {
			return __( 'None (WordPress keeps cached data for one request only)', 'bs-store' );
		}
		$used = method_exists( $cache, 'backend' ) ? $cache->backend() : $cache;

		return is_object( $used ) ? ( new \ReflectionClass( $used ) )->getShortName() : get_class( $cache );
	}
}
