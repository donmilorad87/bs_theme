<?php
/**
 * Bank wire: the customer transfers the money; the shop marks the order paid when it arrives.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment\Methods;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\PaymentResult;

/**
 * Order in the "awaiting bank wire payment" status; the account details are shown on the confirmation page and in the emails.
 */
final class BankWire extends AbstractMethod {

	/** Method id. */
	public function id(): string {
		return 'bankwire';
	}

	/** Name. */
	public function title(): string {
		return __( 'Bank wire', 'bs-store' );
	}

	/** Checkout text. */
	public function description(): string {
		return __( 'Transfer the amount to our bank account. We send your order when the money arrives.', 'bs-store' );
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array {
		return array(
			'owner'   => array(
				'label' => __( 'Account owner', 'bs-store' ),
				'type'  => 'text',
			),
			'details' => array(
				'label' => __( 'Account details', 'bs-store' ),
				'type'  => 'textarea',
				'help'  => __( 'Account number, IBAN, SWIFT / BIC: everything the customer needs to make the transfer.', 'bs-store' ),
			),
			'address' => array(
				'label' => __( 'Bank address', 'bs-store' ),
				'type'  => 'textarea',
			),
		);
	}

	/**
	 * Only once the account is filled in.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function is_available( Cart $cart, array $totals ): bool {
		return '' !== trim( $this->setting( 'owner' ) ) && '' !== trim( $this->setting( 'details' ) );
	}

	/**
	 * Places the order.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function start( Cart $cart, array $totals ): PaymentResult {
		return $this->place( $cart, $this->state( 'BS_OS_BANKWIRE', 9 ), (float) $totals['paid_incl'] );
	}

	/**
	 * Bank details.
	 *
	 * @param Order $order Order.
	 * @return array{text:string,details:array<string,string>}
	 */
	public function instructions( Order $order ): array {
		$details = array(
			__( 'Amount', 'bs-store' )            => self::total( $order ),
			__( 'Account owner', 'bs-store' )     => $this->setting( 'owner' ),
			__( 'Account details', 'bs-store' )   => $this->setting( 'details' ),
			__( 'Bank address', 'bs-store' )      => $this->setting( 'address' ),
			__( 'Payment reference', 'bs-store' ) => (string) $order->get( 'reference' ),
		);

		return array(
			'text'    => __( 'Please send us a bank wire with these details. Write the payment reference on the transfer so we can match it to your order. We send your order as soon as the money arrives.', 'bs-store' ),
			'details' => array_filter( $details, static fn( string $value ): bool => '' !== trim( $value ) ),
		);
	}
}
