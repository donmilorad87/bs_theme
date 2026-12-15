<?php
/**
 * Credits the payee of a completed exchange in the marketplace's earnings (the ledger sellers are paid out from).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\StoreMarketplace\Model\SellerOrder;
use BlazingSun\StoreMarketplace\Model\SellerOrderLine;
use BlazingSun\StoreMarketplace\Service\Balance;
use BlazingSun\StoreMarketplace\Service\Log;

/**
 * Rule for an exchange order: the store order of the surcharge holds only the surcharge line, which no seller owns, so
 * the marketplace records nothing when it is placed. When the exchange is completed the payee gets one seller part of
 * that order (difference less the exchange commission, available at once) with one line for the surcharge. From then
 * on it behaves like any seller part: a credit slip or a cancelled / refunded order status reduces or cancels it.
 */
final class ExchangeLedger {

	/**
	 * Writes the payee's part; does nothing when no difference was paid, or when the part exists.
	 *
	 * @param Exchange $exchange  Completed exchange (rate, commission, earning fixed when it was accepted).
	 * @param int      $id_detail Order line of the surcharge in the payment order.
	 * @param string   $now       Site time: the earning is available from then.
	 * @return bool False when a row could not be saved (logged).
	 */
	public function credit( Exchange $exchange, int $id_detail, string $now ): bool {
		$id_order = (int) $exchange->get( 'id_order' );
		$payee    = ExchangeRules::payee( (string) $exchange->get( 'payer' ) );
		if ( '' === $payee || $id_order <= 0 || ! Balance::is_date( (string) $exchange->get( 'date_paid' ) ) ) {
			return true;
		}
		$id_seller = (int) $exchange->of( 'id_seller', $payee );
		if ( null !== SellerOrder::of( $id_order, $id_seller ) ) {
			return true;
		}
		$amount = (float) $exchange->get( 'amount' );
		$part   = new SellerOrder(
			array(
				'id_order'          => $id_order,
				'id_seller'         => $id_seller,
				'id_currency'       => (int) $exchange->get( 'id_currency' ),
				'products_tax_excl' => $amount,
				'products_tax_incl' => $amount,
				'commission'        => (float) $exchange->get( 'commission' ),
				'earning'           => (float) $exchange->get( 'earning' ),
				'status'            => SellerOrder::DELIVERED,
				'date_settle'       => $now,
			)
		);
		if ( ! $part->save() ) {
			Log::write( 'Exchange ' . $exchange->id() . ': the earning of seller ' . $id_seller . ' was not recorded.' );
			return false;
		}
		$line = new SellerOrderLine(
			array(
				'id_order_detail' => $id_detail,
				'id_mp_order'     => $part->id(),
				'id_seller'       => $id_seller,
				'amount_tax_excl' => $amount,
				'amount_tax_incl' => $amount,
				'rate'            => (float) $exchange->get( 'rate' ),
				'commission'      => (float) $exchange->get( 'commission' ),
				'earning'         => (float) $exchange->get( 'earning' ),
			)
		);
		if ( $id_detail > 0 && ! $line->save() ) {
			Log::write( 'Exchange ' . $exchange->id() . ': the surcharge line of order ' . $id_order . ' was not recorded.' );
			return false;
		}

		return true;
	}
}
