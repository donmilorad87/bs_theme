<?php
/**
 * Orders → Merchandise Returns: the list of return requests and the page of one request (products, reason, status).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderReturn;
use BlazingSun\Store\Model\OrderReturnState;
use BlazingSun\Store\Service\Configuration;

/**
 * Status changes go through OrderReturnService (which emails the customer). Money goes back from the order page
 * (credit slip), as in thirty bees.
 */
final class ReturnsPage implements CustomScreenInterface {

	public const SLUG      = 'bs-store-merchandise-returns';
	private const PER_PAGE = 50;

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
		add_action( 'admin_post_bs_store_return_state', array( $this, 'handle_state' ) );
	}

	/**
	 * Prints the list, or one return when the address names one.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$id    = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$state = isset( $_GET['state'] ) ? absint( wp_unslash( $_GET['state'] ) ) : 0;
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$return   = $id > 0 ? OrderReturn::find( $id ) : null;
		$bs_store = array(
			'notice'  => OrderAdmin::notice(),
			'states'  => $this->states(),
			'return'  => $return,
			'enabled' => '1' === $this->config->get( 'BS_ORDER_RETURN', '0' ),
		);
		if ( null !== $return ) {
			$bs_store['order']    = Order::find( (int) $return->get( 'id_order' ) );
			$bs_store['customer'] = Customer::find( (int) $return->get( 'id_customer' ) );
			$bs_store['lines']    = $this->lines( $return );
		} else {
			$page      = OrderReturn::paginate(
				array(
					'where'    => $state > 0 ? array( 'state' => $state ) : array(),
					'orderby'  => 'id_order_return',
					'order'    => 'DESC',
					'per_page' => self::PER_PAGE,
					'paged'    => $paged,
				)
			);
			$bs_store += array(
				'rows'   => $page['rows'],
				'pages'  => (int) ceil( $page['total'] / self::PER_PAGE ),
				'paged'  => $paged,
				'state'  => $state,
				'orders' => $this->references( $page['rows'] ),
			);
		}
		require dirname( $this->plugin_file ) . '/templates/admin/returns.php';
	}

	/**
	 * Moves a return to another status.
	 */
	public function handle_state(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by guard() on the next line, with the return id in the nonce action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( self::SLUG . '-' . $id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$state  = isset( $_POST['state'] ) ? absint( wp_unslash( $_POST['state'] ) ) : 0;
		$return = OrderReturn::find( $id );
		if ( null === $return ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$done = OrderAdmin::services( $this->config )->returns->set_state( $return, $state );
		if ( ! $done ) {
			OrderAdmin::log( 'Return ' . $id . ': status ' . $state . ' could not be set.' );
		}
		OrderAdmin::redirect( OrderAdmin::url( self::SLUG, array( 'id' => $id ) ), $done ? 'saved' : 'failed' );
	}

	/**
	 * Return statuses by id, with name and colour.
	 *
	 * @return array<int,array{name:string,color:string}>
	 */
	private function states(): array {
		$states = array();
		foreach ( OrderReturnState::paginate( array( 'per_page' => 100 ) )['rows'] as $state ) {
			$states[ $state->id() ] = array(
				'name'  => (string) $state->get( 'name' ),
				'color' => (string) sanitize_hex_color( (string) $state->get( 'color' ) ),
			);
		}

		return $states;
	}

	/**
	 * Products of a return with the quantity sent back.
	 *
	 * @param OrderReturn $order_return Return.
	 * @return array<int,array{name:string,reference:string,quantity:int}>
	 */
	private function lines( OrderReturn $order_return ): array {
		global $wpdb;
		$p = $wpdb->prefix . 'bs_store_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.product_name AS name, d.product_reference AS reference, r.product_quantity AS quantity FROM %i r JOIN %i d ON d.id_order_detail = r.id_order_detail WHERE r.id_order_return = %d', $p . 'order_return_detail', $p . 'order_detail', $order_return->id() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Order references of the listed returns, by order id.
	 *
	 * @param OrderReturn[] $rows Returns.
	 * @return array<int,string>
	 */
	private function references( array $rows ): array {
		$references = array();
		foreach ( $rows as $row ) {
			$order = Order::find( (int) $row->get( 'id_order' ) );

			$references[ (int) $row->get( 'id_order' ) ] = null === $order ? '' : (string) $order->get( 'reference' );
		}

		return $references;
	}
}
