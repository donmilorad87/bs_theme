<?php
/**
 * Preferences → Custom Code: where WordPress keeps extra CSS and JavaScript, and the store's own JavaScript for the
 * order confirmation page (conversion tracking), which WordPress has no place for.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderConversion;

/**
 * Only a user who may post unfiltered HTML (an administrator on a single site) can change the code.
 */
final class CustomCodePage implements CustomScreenInterface {

	public const SLUG = 'bs-store-custom-code';

	/** Settings saved by this page. */
	public const SETTINGS = array( OrderConversion::SETTING );

	/** Longest code kept, in bytes. */
	private const MAX_BYTES = 20000;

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
		add_action( 'admin_post_bs_store_custom_code_save', array( $this, 'handle_save' ) );
	}

	/**
	 * Saves the order confirmation code.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) || ! current_user_can( 'unfiltered_html' ) ) {
			wp_die( esc_html__( 'You are not allowed to add code to the shop.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; JavaScript from a user allowed unfiltered HTML is kept as typed (script tags removed).
		$code = isset( $_POST['code'] ) && is_string( $_POST['code'] ) ? OrderConversion::strip_tags( wp_unslash( $_POST['code'] ) ) : '';
		$done = strlen( $code ) <= self::MAX_BYTES && $this->config->set( OrderConversion::SETTING, $code );
		wp_safe_redirect( OrderAdmin::url( self::SLUG, array( 'bs_store_notice' => $done ? 'saved' : 'failed' ) ) );
		exit;
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$bs_store = array(
			'slug'      => self::SLUG,
			'code'      => (string) $this->config->get( OrderConversion::SETTING, '' ),
			'can_edit'  => current_user_can( 'unfiltered_html' ),
			'max_bytes' => self::MAX_BYTES,
			'gdpr'      => class_exists( GdprSettings::class ) && GdprSettings::enabled(),
			'links'     => array(
				'css'  => admin_url( 'customize.php?autofocus[section]=custom_css' ),
				'gdpr' => admin_url( 'admin.php?page=bs-gdpr' ),
			),
			'notice'    => OrderAdmin::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/custom-code.php';
	}
}
