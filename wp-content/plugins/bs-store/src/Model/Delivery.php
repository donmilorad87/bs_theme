<?php
/**
 * Model of the bs_store_delivery table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Shipping price of a carrier for one range and one zone. Exactly one of id_range_price / id_range_weight is set.
 */
final class Delivery extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'delivery',
			'primary' => 'id_delivery',
			'fields'  => array(
				'id_carrier'      => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_range_price'  => array( 'type' => self::TYPE_INT ),
				'id_range_weight' => array( 'type' => self::TYPE_INT ),
				'id_zone'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'price'           => array( 'type' => self::TYPE_FLOAT ),
			),
		);
	}
}
