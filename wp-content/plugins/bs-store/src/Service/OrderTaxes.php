<?php
/**
 * The taxes (id, name, rate) a tax rules group applies at an address, for order and invoice tax rows.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Rules of the country that match the state (or every state); rows that only differ by postcode range are kept as
 * found, the first one wins for a given tax. The rate of a whole line comes from PriceService; this only names the
 * taxes behind it and splits the tax amount between them.
 */
final class OrderTaxes {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Taxes of a group at an address.
	 *
	 * @param int $id_tax_rules_group Tax rules group, 0 for none.
	 * @param int $id_country         Country.
	 * @param int $id_state           State, 0 for none.
	 * @return array<int,array{id_tax:int,name:string,rate:float}> By id_tax.
	 */
	public function for_group( int $id_tax_rules_group, int $id_country, int $id_state ): array {
		if ( $id_tax_rules_group <= 0 ) {
			return array();
		}
		$p = $this->db->prefix . 'bs_store_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows  = $this->db->get_results( $this->db->prepare( 'SELECT t.id_tax, t.name, t.rate FROM %i tr JOIN %i t ON t.id_tax = tr.id_tax WHERE tr.id_tax_rules_group = %d AND tr.id_country = %d AND tr.id_state IN (0, %d) AND t.rate > 0 ORDER BY tr.id_state DESC, tr.id_tax_rule', $p . 'tax_rule', $p . 'tax', $id_tax_rules_group, $id_country, $id_state ), ARRAY_A );
		$taxes = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$taxes[ (int) $row['id_tax'] ] ??= array(
				'id_tax' => (int) $row['id_tax'],
				'name'   => (string) $row['name'],
				'rate'   => (float) $row['rate'],
			);
		}

		return $taxes;
	}

	/**
	 * Splits a tax amount between taxes by their rates.
	 *
	 * @param array<int,array{id_tax:int,name:string,rate:float}> $taxes  Taxes.
	 * @param float                                               $amount Tax amount.
	 * @return array<int,float> id_tax => share of the amount.
	 */
	public static function split( array $taxes, float $amount ): array {
		$total = array_sum( array_column( $taxes, 'rate' ) );
		$parts = array();
		foreach ( $taxes as $id => $tax ) {
			$parts[ $id ] = $total > 0 ? round( $amount * $tax['rate'] / $total, 6 ) : 0.0;
		}

		return $parts;
	}
}
