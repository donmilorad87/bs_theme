<?php
/**
 * Cash on delivery ("plaćanje pouzećem"): the customer pays the courier.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment\Methods;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\PaymentResult;

/**
 * The order is placed at once in the "awaiting cash on delivery" status. The optional fee is added to the shipping
 * of the order (with the carrier's tax) and kept in orders.payment_fee: it is part of the delivery, so invoices and
 * totals need no extra line. Limit it to carriers and countries with the restriction grids of the Payment page.
 */
final class CashOnDelivery extends AbstractMethod {

	/** Method id. */
	public function id(): string {
		return 'cashondelivery';
	}

	/** Name. */
	public function title(): string {
		return __( 'Cash on delivery', 'bs-store' );
	}

	/** Checkout text. */
	public function description(): string {
		return __( 'Pay the courier in cash when the parcel arrives.', 'bs-store' );
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array {
		return array(
			'fee' => array(
				'label' => __( 'Extra charge', 'bs-store' ),
				'type'  => 'number',
				'help'  => __( 'Added to the shipping cost, tax included. 0 for none.', 'bs-store' ),
			),
		);
	}

	/**
	 * Only for carts that are shipped.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function is_available( Cart $cart, array $totals ): bool {
		return empty( $totals['is_virtual'] ) && (int) ( $totals['id_carrier'] ?? 0 ) > 0;
	}

	/**
	 * Places the order.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function start( Cart $cart, array $totals ): PaymentResult {
		$fee = max( 0.0, (float) str_replace( ',', '.', $this->setting( 'fee', '0' ) ) );

		return $this->place( $cart, $this->state( 'BS_OS_COD_VALIDATION', 13 ), (float) $totals['paid_incl'] + $fee, array( 'fee_tax_incl' => $fee ) );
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
			'text'    => sprintf( __( 'Please have %s ready to pay the courier when your parcel arrives.', 'bs-store' ), self::total( $order ) ),
			'details' => array(),
		);
	}
}
