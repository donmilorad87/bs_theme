<?php
/**
 * Model of the bs_store_supply_order table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_supply_order.
 */
final class SupplyOrder extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'supply_order',
			'primary' => 'id_supply_order',
			'fields'  => array(
				'id_supplier'            => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'supplier_name'          => array(
					'type'     => self::TYPE_STRING,
					'size'     => 64,
					'validate' => 'catalog_name',
				),
				'id_lang'                => array( 'type' => self::TYPE_INT ),
				'id_warehouse'           => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_supply_order_state'  => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_currency'            => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_ref_currency'        => array( 'type' => self::TYPE_INT ),
				'reference'              => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'date_add'               => array( 'type' => self::TYPE_DATE ),
				'date_upd'               => array( 'type' => self::TYPE_DATE ),
				'date_delivery_expected' => array( 'type' => self::TYPE_DATE ),
				'total_te'               => array( 'type' => self::TYPE_FLOAT ),
				'total_with_discount_te' => array( 'type' => self::TYPE_FLOAT ),
				'total_tax'              => array( 'type' => self::TYPE_FLOAT ),
				'total_ti'               => array( 'type' => self::TYPE_FLOAT ),
				'discount_rate'          => array( 'type' => self::TYPE_FLOAT ),
				'discount_value_te'      => array( 'type' => self::TYPE_FLOAT ),
				'is_template'            => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}
}
