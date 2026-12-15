<?php
/**
 * Sellers' parts follow the store's orders: placed, status changes, credit slips.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Controller;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\StoreMarketplace\Service\SellerOrders;

/**
 * Store hooks used: bs_store_order_created, bs_store_order_state_changed, bs_store_order_slip_created (all fire after
 * the store's own transaction is committed).
 */
final class OrderController {

	/**
	 * Constructor.
	 *
	 * @param SellerOrders $orders Sellers' order parts.
	 */
	public function __construct( private readonly SellerOrders $orders ) {}

	/**
	 * Hooks into BS Store.
	 */
	public function register(): void {
		add_action( 'bs_store_order_created', array( $this, 'created' ) );
		add_action( 'bs_store_order_state_changed', array( $this, 'state_changed' ), 10, 3 );
		add_action( 'bs_store_order_slip_created', array( $this, 'slip' ), 10, 2 );
	}

	/**
	 * Action bs_store_order_created: records the sellers' parts (already done on the first status; safe twice).
	 *
	 * @param mixed $order Order.
	 */
	public function created( $order ): void {
		if ( $order instanceof Order ) {
			$this->orders->record( $order );
		}
	}

	/**
	 * Action bs_store_order_state_changed. A new order's first status comes before bs_store_order_created, so the parts
	 * are recorded here first; then they follow the status (cancelled, settle status).
	 *
	 * @param mixed $order Order.
	 * @param mixed $old   Previous status (null for a new order).
	 * @param mixed $state New status.
	 */
	public function state_changed( $order, $old, $state ): void {
		if ( ! $order instanceof Order || ! $state instanceof OrderState ) {
			return;
		}
		if ( ! $old instanceof OrderState ) {
			$this->orders->record( $order );
		}
		$this->orders->follow_state( $order, $state->id() );
	}

	/**
	 * Action bs_store_order_slip_created: the refund comes off the sellers' earnings.
	 *
	 * @param mixed $slip  Credit slip.
	 * @param mixed $order Order.
	 */
	public function slip( $slip, $order ): void {
		if ( $slip instanceof OrderSlip && $order instanceof Order ) {
			$this->orders->refund( $slip, $order );
		}
	}
}
