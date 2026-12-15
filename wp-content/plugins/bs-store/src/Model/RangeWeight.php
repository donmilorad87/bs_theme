<?php
/**
 * Model of the bs_store_range_weight table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Weight range of a carrier: from delimiter1 (included) to delimiter2 (excluded), in the shop's weight unit.
 */
final class RangeWeight extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'range_weight',
			'primary' => 'id_range_weight',
			'fields'  => array(
				'id_carrier' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'delimiter1' => array( 'type' => self::TYPE_FLOAT ),
				'delimiter2' => array( 'type' => self::TYPE_FLOAT ),
			),
		);
	}
}
