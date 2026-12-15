<?php
/**
 * Merchandise returns: a customer asks to send products back; the shop moves the request through the return statuses.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderReturn;
use BlazingSun\Store\Model\OrderReturnState;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * A return can be asked for while BS_ORDER_RETURN is on and the order got a delivery status at most
 * BS_ORDER_RETURN_NB_DAYS days ago. Quantities already refunded or in another request that was not denied cannot be
 * asked for again. Money goes back through a credit slip (OrderSlipService).
 */
final class OrderReturnService {

	public const STATE_WAITING = 1;
	public const STATE_DENIED  = 4;

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db     WordPress database object.
	 * @param Configuration     $config Store settings.
	 * @param OrderStateService $states Order lines.
	 * @param OrderMailer       $mailer Emails.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly OrderStateService $states,
		private readonly OrderMailer $mailer
	) {}

	/**
	 * Whether the customer may still ask to return the order.
	 *
	 * @param Order $order Order.
	 */
	public function returnable( Order $order ): bool {
		return OrderMath::return_window_open(
			'1' === $this->config->get( 'BS_ORDER_RETURN', '0' ),
			(string) $order->get( 'delivery_date' ),
			current_time( 'mysql' ),
			(int) $this->config->get( 'BS_ORDER_RETURN_NB_DAYS', '14' )
		);
	}

	/**
	 * Quantities the customer may still send back, by id_order_detail.
	 *
	 * @param Order $order Order.
	 * @return array<int,int>
	 */
	public function returnable_quantities( Order $order ): array {
		$p = $this->db->prefix . 'bs_store_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; must be fresh.
		$rows     = $this->db->get_results( $this->db->prepare( 'SELECT d.id_order_detail, SUM(d.product_quantity) AS quantity FROM %i d JOIN %i r ON r.id_order_return = d.id_order_return WHERE r.id_order = %d AND r.state <> %d GROUP BY d.id_order_detail', $p . 'order_return_detail', $p . 'order_return', $order->id(), self::STATE_DENIED ), ARRAY_A );
		$returned = array_column( is_array( $rows ) ? $rows : array(), 'quantity', 'id_order_detail' );
		$list     = array();
		foreach ( $this->states->details( $order ) as $detail ) {
			$list[ $detail->id() ] = OrderMath::returnable_quantity( (int) $detail->get( 'product_quantity' ), (int) $detail->get( 'product_quantity_refunded' ), (int) ( $returned[ $detail->id() ] ?? 0 ) );
		}

		return $list;
	}

	/**
	 * A customer asks to return products.
	 *
	 * @param Order          $order       Order.
	 * @param int            $id_customer Customer asking (must own the order).
	 * @param array<int,int> $quantities  id_order_detail => quantity.
	 * @param string         $question    Reason, plain text.
	 * @throws RuntimeException With a message for the customer.
	 */
	public function request( Order $order, int $id_customer, array $quantities, string $question ): OrderReturn {
		if ( $id_customer <= 0 || (int) $order->get( 'id_customer' ) !== $id_customer || ! $this->returnable( $order ) ) {
			throw new RuntimeException( esc_html__( 'This order can no longer be returned.', 'bs-store' ) );
		}
		$left   = $this->returnable_quantities( $order );
		$wanted = array_filter( array_map( 'intval', $quantities ), static fn( int $quantity ): bool => $quantity > 0 );
		foreach ( $wanted as $id => $quantity ) {
			if ( $quantity > ( $left[ $id ] ?? 0 ) ) {
				throw new RuntimeException( esc_html__( 'You cannot return more than you ordered.', 'bs-store' ) );
			}
		}
		if ( array() === $wanted ) {
			throw new RuntimeException( esc_html__( 'Choose the products you want to return.', 'bs-store' ) );
		}
		try {
			$order_return = Transaction::run( $this->db, fn(): OrderReturn => $this->write( $order, $id_customer, $wanted, $question ) );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed request must leave a trace.
			error_log( '[bs-store] Return request for order ' . $order->id() . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'Your return request could not be saved. Please try again.', 'bs-store' ), 0, $e );
		}
		$this->notify( $order, $order_return );

		return $order_return;
	}

	/**
	 * Moves a return to another status and tells the customer.
	 *
	 * @param OrderReturn $order_return          Return.
	 * @param int         $id_order_return_state Status.
	 */
	public function set_state( OrderReturn $order_return, int $id_order_return_state ): bool {
		$state = OrderReturnState::find( $id_order_return_state );
		$order = Order::find( (int) $order_return->get( 'id_order' ) );
		if ( null === $state || null === $order ) {
			return false;
		}
		$order_return->set( 'state', $state->id() );
		if ( ! $order_return->save() ) {
			return false;
		}
		$this->notify( $order, $order_return );

		return true;
	}

	/**
	 * Writes a request and its lines.
	 *
	 * @param Order          $order       Order.
	 * @param int            $id_customer Customer.
	 * @param array<int,int> $wanted      Quantities.
	 * @param string         $question    Reason.
	 */
	private function write( Order $order, int $id_customer, array $wanted, string $question ): OrderReturn {
		$order_return = new OrderReturn(
			array(
				'id_customer' => $id_customer,
				'id_order'    => $order->id(),
				'state'       => self::STATE_WAITING,
				'question'    => sanitize_textarea_field( $question ),
			)
		);
		if ( ! $order_return->save() ) {
			throw new RuntimeException( 'return' );
		}
		foreach ( $wanted as $id => $quantity ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			if ( false === $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_order_return, id_order_detail, id_customization, product_quantity) VALUES (%d, %d, 0, %d)', $this->db->prefix . 'bs_store_order_return_detail', $order_return->id(), $id, $quantity ) ) ) {
				throw new RuntimeException( 'return line ' . (int) $id );
			}
		}

		return $order_return;
	}

	/**
	 * Emails the customer the status of a return.
	 *
	 * @param Order       $order  Order.
	 * @param OrderReturn $order_return Return.
	 */
	private function notify( Order $order, OrderReturn $order_return ): void {
		$state = OrderReturnState::find( (int) $order_return->get( 'state' ) );
		$this->mailer->return_state( $order, $order_return, null === $state ? '' : (string) $state->get( 'name' ) );
	}
}
