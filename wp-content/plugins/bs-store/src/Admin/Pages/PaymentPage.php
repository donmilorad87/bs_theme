<?php
/**
 * Payment methods page: the list with on/off, and per method its settings and restrictions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Payment\Methods\AbstractMethod;
use BlazingSun\Store\Payment\PaymentMethodInterface;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\PaymentService;
use BlazingSun\Store\Service\ShopContext;

/**
 * Secrets are never printed back: the form shows whether one is saved and an empty field to replace it.
 */
final class PaymentPage implements CustomScreenInterface {

	private const SLUG = 'bs-store-payment';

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
	 * Adds the save handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_payment_save', array( $this, 'handle_save' ) );
	}

	/**
	 * Saves the switch, settings and restrictions of one method.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$id       = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
		$settings = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_textarea_field' ) : array();
		$limits   = isset( $_POST['restrictions'] ) && is_array( $_POST['restrictions'] ) ? map_deep( wp_unslash( $_POST['restrictions'] ), 'absint' ) : array();
		$active   = isset( $_POST['active'] ) ? '1' : '0';
		// phpcs:enable
		$payments = $this->payments();
		$method   = $payments->method( $id );
		if ( null === $method ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$done = $this->config->set( AbstractMethod::setting_name( $id, 'active' ), $active );
		foreach ( $method->settings_fields() as $key => $field ) {
			$value = self::clean( $field['type'], $settings[ $key ] ?? null );
			if ( null !== $value ) {
				$done = $this->config->set( AbstractMethod::setting_name( $id, $key ), $value ) && $done;
			}
		}
		$restrictions = array();
		foreach ( array_keys( PaymentService::RESTRICTIONS ) as $kind ) {
			$restrictions[ $kind ] = isset( $limits[ $kind ] ) && is_array( $limits[ $kind ] ) ? array_map( 'intval', $limits[ $kind ] ) : array();
		}
		$done = $payments->save_restrictions( $id, $restrictions ) && $done;

		wp_safe_redirect(
			self::url(
				array(
					'method'          => $id,
					'bs_store_notice' => $done ? 'saved' : 'failed',
				)
			)
		);
		exit;
	}

	/**
	 * Prints the list, or the form of one method.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$id   = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( $_GET['method'] ) ) : '';
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		// phpcs:enable
		$services = $this->services();
		$payments = $services->payments;
		$method   = $payments->method( $id );
		$bs_store = array(
			'url'     => static fn( array $args = array() ): string => self::url( $args ),
			'notice'  => match ( $code ) {
				'saved'  => array(
					'type' => 'success',
					'text' => __( 'Saved.', 'bs-store' ),
				),
				'failed' => array(
					'type' => 'error',
					'text' => __( 'Not saved. Try again.', 'bs-store' ),
				),
				default  => null,
			},
			'methods' => array_map(
				fn( PaymentMethodInterface $m ): array => array(
					'id'          => $m->id(),
					'title'       => $m->title(),
					'description' => $m->description(),
					'active'      => $payments->is_enabled( $m->id() ),
				),
				array_values( $payments->methods() )
			),
			'method'  => null === $method ? null : $this->method_view( $method, $payments ),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/payment.php';
	}

	/**
	 * Everything the form of one method shows.
	 *
	 * @param PaymentMethodInterface $method   Method.
	 * @param PaymentService         $payments Payment service.
	 * @return array<string,mixed>
	 */
	private function method_view( PaymentMethodInterface $method, PaymentService $payments ): array {
		$values = array();
		foreach ( array_keys( $method->settings_fields() ) as $key ) {
			$values[ $key ] = (string) $this->config->get( AbstractMethod::setting_name( $method->id(), $key ), '' );
		}
		$carriers = $this->carriers();

		return array(
			'id'           => $method->id(),
			'title'        => $method->title(),
			'active'       => $payments->is_enabled( $method->id() ),
			'fields'       => $method->settings_fields(),
			'values'       => $values,
			'carriers'     => $carriers,
			'webhook'      => in_array( $method->id(), array( 'stripe', 'paypal' ), true ) ? rest_url( 'bs-store-front/v1/payment/webhook/' . $method->id() ) : '',
			'restrictions' => $payments->restrictions( $method->id() ),
			'options'      => array(
				'currency' => Currency::options( 'name' ),
				'group'    => Group::options( 'name' ),
				'country'  => Country::options( 'name' ),
				'carrier'  => $carriers,
			),
		);
	}

	/**
	 * Carriers that are not deleted, by reference (a carrier keeps its reference through edits).
	 *
	 * @return array<int,string>
	 */
	private function carriers(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; admin page.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id_reference, name FROM %i WHERE deleted = 0 ORDER BY position, name', $wpdb->prefix . 'bs_store_carrier' ), ARRAY_A );

		return array_column( is_array( $rows ) ? $rows : array(), 'name', 'id_reference' );
	}

	/**
	 * A posted setting cleaned for its type; null keeps the saved value (an empty secret field).
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Posted value.
	 */
	private static function clean( string $type, $value ): ?string {
		return match ( $type ) {
			'switch'   => null === $value ? '0' : '1',
			'number'   => is_scalar( $value ) ? (string) max( 0.0, (float) str_replace( ',', '.', (string) $value ) ) : '0',
			'textarea' => is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '',
			'carriers' => is_array( $value ) ? implode( ',', array_filter( array_map( 'absint', $value ) ) ) : '',
			'secret'   => is_scalar( $value ) && '' !== trim( (string) $value ) ? trim( sanitize_text_field( (string) $value ) ) : null,
			default    => is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '',
		};
	}

	/**
	 * Order and payment services for this admin request.
	 */
	private function services(): OrderServices {
		global $wpdb;
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';

		return OrderServices::build( $wpdb, $this->config, ShopContext::load( $wpdb, $this->config, $host, '/' ) );
	}

	/**
	 * Payment service.
	 */
	private function payments(): PaymentService {
		return $this->services()->payments;
	}

	/**
	 * Address of this page.
	 *
	 * @param array<string,int|string> $args Extra query arguments.
	 */
	private static function url( array $args ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}
}
