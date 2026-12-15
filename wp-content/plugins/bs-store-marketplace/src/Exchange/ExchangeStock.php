<?php
/**
 * Holds both products of an accepted exchange (one of each taken from stock) and gives them back when it ends early.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Service\StockService;
use RuntimeException;
use wpdb;

/**
 * Runs inside the caller's transaction. The stock rows of both products are locked first, so an order placed at the
 * same moment cannot sell the last item the exchange takes. A completed exchange keeps the quantities taken: each
 * item left its seller's stock.
 */
final class ExchangeStock {

	/**
	 * Constructor.
	 *
	 * @param wpdb         $db      WordPress database.
	 * @param StockService $stock   The store's quantities.
	 * @param bool         $managed Setting BS_STOCK_MANAGEMENT: whether quantities are checked.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly StockService $stock,
		private readonly bool $managed
	) {}

	/**
	 * Takes one of each product; sets reserved.
	 *
	 * @param Exchange $exchange Exchange being accepted.
	 * @return string '' when done, else the side whose item is no longer in stock (nothing is taken then).
	 * @throws RuntimeException When a quantity cannot be written (the caller rolls back).
	 */
	public function reserve( Exchange $exchange ): string {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; locks the rows until the transaction ends.
		$this->db->get_results( $this->db->prepare( 'SELECT quantity FROM %i WHERE id_product IN (%d, %d) FOR UPDATE', $this->db->prefix . 'bs_store_stock_available', (int) $exchange->get( 'id_product_a' ), (int) $exchange->get( 'id_product_b' ) ) );
		foreach ( array( ExchangeRules::A, ExchangeRules::B ) as $side ) {
			if ( $this->managed && $this->stock->quantity( (int) $exchange->of( 'id_product', $side ), (int) $exchange->of( 'id_product_attribute', $side ) ) < 1 ) {
				return $side;
			}
		}
		$this->move( $exchange, -1 );
		$exchange->set( 'reserved', 1 );

		return '';
	}

	/**
	 * Gives back what reserve() took (nothing when nothing is held).
	 *
	 * @param Exchange $exchange Exchange ending early.
	 * @throws RuntimeException When a quantity cannot be written.
	 */
	public function release( Exchange $exchange ): bool {
		if ( 1 !== (int) $exchange->get( 'reserved' ) ) {
			return true;
		}
		$this->move( $exchange, 1 );
		$exchange->set( 'reserved', 0 );

		return true;
	}

	/**
	 * Changes both quantities.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param int      $delta    -1 or 1.
	 * @throws RuntimeException When a quantity cannot be written.
	 */
	private function move( Exchange $exchange, int $delta ): void {
		foreach ( array( ExchangeRules::A, ExchangeRules::B ) as $side ) {
			$id_product = (int) $exchange->of( 'id_product', $side );
			if ( ! $this->stock->update_quantity( $id_product, (int) $exchange->of( 'id_product_attribute', $side ), $delta ) ) {
				throw new RuntimeException( 'stock of product ' . (int) $id_product . ' was not changed by ' . (int) $delta );
			}
		}
	}
}
