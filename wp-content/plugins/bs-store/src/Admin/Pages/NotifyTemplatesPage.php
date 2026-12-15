<?php
/**
 * Notifications → Message templates: per event the email subject and text, SMS text (with its length in parts) and
 * push title and text, with placeholders and a preview.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Notify\SmsText;
use BlazingSun\Store\Notify\Templates;
use BlazingSun\Store\Service\Configuration;

/**
 * List of templates, and the editor of one (?template=<key>).
 */
final class NotifyTemplatesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-notify-templates';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_notify_template', array( $this, 'handle_save' ) );
	}

	/**
	 * Saves or resets a template.
	 */
	public function handle_save(): void {
		NotifyAdmin::guard( 'bs_store_notify_template' );
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$key   = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
		$text  = static fn( string $field ): string => isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		$store = new Templates( $wpdb );
		if ( ! empty( $_POST['reset'] ) ) {
			NotifyAdmin::back( self::SLUG, $store->reset( $key ) ? 'reset' : 'failed', array( 'template' => $key ) );
		}
		$done = $store->save(
			$key,
			array(
				'subject'    => $text( 'subject' ),
				'html'       => isset( $_POST['html'] ) ? wp_kses_post( wp_unslash( $_POST['html'] ) ) : '',
				'sms'        => isset( $_POST['sms'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sms'] ) ) : '',
				'push_title' => mb_substr( $text( 'push_title' ), 0, 128 ),
				'push_body'  => mb_substr( $text( 'push_body' ), 0, 255 ),
			)
		);
		// phpcs:enable
		NotifyAdmin::back( self::SLUG, $done ? 'saved' : 'failed', array( 'template' => $key ) );
	}

	/**
	 * Prints the list or the editor.
	 */
	public function render(): void {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chooses what is shown.
		$key     = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : '';
		$store   = new Templates( $wpdb );
		$events  = Templates::events();
		$version = (string) filemtime( dirname( $this->plugin_file ) . '/assets/css/notify-admin.css' );
		wp_enqueue_style( 'bs-store-notify-admin', plugins_url( 'assets/css/notify-admin.css', $this->plugin_file ), array(), $version );
		if ( isset( $events[ $key ] ) ) {
			wp_enqueue_script_module( 'bs-store-notify-templates', plugins_url( 'assets/js/admin/notify-templates.js', $this->plugin_file ), array(), $version );
			$template = (array) $store->get( $key );
			$bs_store = array(
				'key'      => $key,
				'template' => $template,
				'preview'  => $this->preview( $key, $template ),
				'notice'   => NotifyAdmin::notice(),
				'back'     => admin_url( 'admin.php?page=' . self::SLUG ),
			);
			require dirname( $this->plugin_file ) . '/templates/admin/notify-template.php';
			return;
		}
		$rows = array();
		foreach ( array_keys( $events ) as $event ) {
			$rows[ $event ] = (array) $store->get( $event );
		}
		$bs_store = array(
			'rows'   => $rows,
			'notice' => NotifyAdmin::notice(),
			'edit'   => static fn( string $event ): string => admin_url( 'admin.php?page=' . self::SLUG . '&template=' . $event ),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/notify-templates.php';
	}

	/**
	 * The template filled with sample values: email HTML, SMS with its length, push.
	 *
	 * @param string              $key      Template key.
	 * @param array<string,mixed> $template Template.
	 * @return array{email:string,sms:string,sms_info:array<string,mixed>,push_title:string,push_body:string}
	 */
	private function preview( string $key, array $template ): array {
		$samples = array(
			'shop'            => NotificationFactory::shop_name( $this->config ),
			'firstname'       => __( 'Ana', 'bs-store' ),
			'cart_url'        => home_url( '/' ),
			'cart_total'      => '4.990,00 RSD',
			'products'        => "2 × Candle\n1 × Mug",
			'voucher_code'    => 'BACK-7Q2K',
			'voucher_value'   => '10%',
			'voucher_expires' => wp_date( (string) get_option( 'date_format' ), time() + 7 * DAY_IN_SECONDS ),
			'unsubscribe_url' => home_url( '/' ),
			'url'             => home_url( '/' ),
		);
		$samples = (array) ( $template['samples'] ?? array() ) + $samples;
		$message = Templates::render( $key, $template, $samples );

		return array(
			'email'      => ( NotificationFactory::render_email( $this->config ) )( $message ),
			'sms'        => $message->sms,
			'sms_info'   => SmsText::analyse( $message->sms ),
			'push_title' => $message->push_title,
			'push_body'  => $message->push_body,
		);
	}
}
