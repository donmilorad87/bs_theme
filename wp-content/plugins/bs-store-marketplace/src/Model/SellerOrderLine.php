<?php
/**
 * Model of the bs_store_mp_order_detail table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * Commission of one order line of a seller.
 */
final class SellerOrderLine extends ObjectModel {

	/** Money columns. */
	public const MONEY = array( 'amount_tax_excl', 'amount_tax_incl', 'discount_tax_excl', 'discount_tax_incl', 'rate', 'commission', 'earning', 'refunded_tax_incl' );

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$fields = array();
		foreach ( array( 'id_order_detail', 'id_mp_order', 'id_seller' ) as $column ) {
			$fields[ $column ] = array(
				'type'     => self::TYPE_INT,
				'required' => true,
			);
		}
		foreach ( self::MONEY as $column ) {
			$fields[ $column ] = array( 'type' => self::TYPE_FLOAT );
		}

		return array(
			'table'   => 'mp_order_detail',
			'primary' => 'id_mp_order_detail',
			'fields'  => $fields,
		);
	}

	/**
	 * Lines of one seller's part of an order.
	 *
	 * @param int $id_mp_order Seller's part.
	 * @return self[]
	 */
	public static function for_part( int $id_mp_order ): array {
		return self::paginate(
			array(
				'where'    => array( 'id_mp_order' => $id_mp_order ),
				'per_page' => 1000,
			)
		)['rows'];
	}
}
