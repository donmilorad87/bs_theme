<?php
/**
 * Preferences → Themes: where WordPress keeps what thirty bees' Themes page holds (theme, logo, favicon), and the
 * two pictures the store itself needs: the logo of store emails and the marker of the stores map.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Service\Configuration;

/**
 * The invoice logo is BS_PDF_LOGO on Orders → Document options; it is linked from here.
 */
final class ThemesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-themes';

	/** Settings saved by this page (media-library ids). */
	public const SETTINGS = array( 'BS_LOGO_MAIL', 'BS_STORES_ICON' );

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
	 * Form handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_themes_save', array( $this, 'handle_save' ) );
	}

	/**
	 * Saves the two pictures (0 = none).
	 */
	public function handle_save(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
		$done = true;
		foreach ( self::SETTINGS as $setting ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			$id = isset( $_POST[ $setting ] ) ? absint( wp_unslash( $_POST[ $setting ] ) ) : 0;
			if ( $id > 0 && ! wp_attachment_is_image( $id ) ) {
				$done = false;
				continue;
			}
			$done = $this->config->set( $setting, (string) $id ) && $done;
		}
		wp_safe_redirect( OrderAdmin::url( self::SLUG, array( 'bs_store_notice' => $done ? 'saved' : 'failed' ) ) );
		exit;
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$bs_store = array(
			'slug'   => self::SLUG,
			'values' => array_combine( self::SETTINGS, array_map( fn( string $setting ): int => (int) $this->config->get( $setting, '0' ), self::SETTINGS ) ),
			'links'  => array(
				'themes'    => admin_url( 'themes.php' ),
				'identity'  => admin_url( 'customize.php?autofocus[section]=title_tagline' ),
				'menus'     => admin_url( 'nav-menus.php' ),
				'documents' => OrderAdmin::url( 'bs-store-document-options' ),
				'products'  => OrderAdmin::url( 'bs-store-product-preferences' ),
			),
			'notice' => OrderAdmin::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/themes.php';
	}
}
