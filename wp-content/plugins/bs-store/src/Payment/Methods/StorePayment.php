<?php
/**
 * Pay at the store when collecting the order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment\Methods;

use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\PaymentResult;

/**
 * Offered only when the chosen carrier is one of the pick-up carriers of its setting; the order is placed in the
 * "Awaiting payment in store" status (BS_OS_STORE_PAYMENT).
 */
final class StorePayment extends AbstractMethod {

	/** Method id. */
	public function id(): string {
		return 'storepayment';
	}

	/** Name. */
	public function title(): string {
		return __( 'Pay at the store', 'bs-store' );
	}

	/** Checkout text. */
	public function description(): string {
		return __( 'Pay when you collect your order at our store.', 'bs-store' );
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array {
		return array(
			'carriers' => array(
				'label' => __( 'Pick-up carriers', 'bs-store' ),
				'type'  => 'carriers',
				'help'  => __( 'Carriers that mean "the customer collects the order at the store". This method is offered only with them.', 'bs-store' ),
			),
		);
	}

	/**
	 * Only with a pick-up carrier.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function is_available( Cart $cart, array $totals ): bool {
		$carrier = (int) ( $totals['id_carrier'] ?? 0 ) > 0 ? Carrier::find( (int) $totals['id_carrier'] ) : null;
		$allowed = array_map( 'intval', array_filter( explode( ',', $this->setting( 'carriers' ) ) ) );

		return null !== $carrier && in_array( (int) $carrier->get( 'id_reference' ), $allowed, true );
	}

	/**
	 * Places the order.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function start( Cart $cart, array $totals ): PaymentResult {
		return $this->place( $cart, $this->state( 'BS_OS_STORE_PAYMENT', 14 ), (float) $totals['paid_incl'] );
	}

	/**
	 * What the customer must do.
	 *
	 * @param Order $order Order.
	 * @return array{text:string,details:array<string,string>}
	 */
	public function instructions( Order $order ): array {
		return array(
			/* translators: %s: amount to pay. */
			'text'    => sprintf( __( 'Please pay %s at the store when you collect your order. We will let you know when it is ready.', 'bs-store' ), self::total( $order ) ),
			'details' => array( __( 'Order reference', 'bs-store' ) => (string) $order->get( 'reference' ) ),
		);
	}
}
