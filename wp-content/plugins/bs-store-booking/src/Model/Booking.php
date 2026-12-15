<?php
/**
 * Model of the bs_store_booking table.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * One booking. Times are UTC "Y-m-d H:i:s"; status is one of BookingRules::HELD / CONFIRMED / CANCELLED / COMPLETED.
 */
final class Booking extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$required = array(
			'type'     => self::TYPE_INT,
			'required' => true,
		);
		$time     = array(
			'type'     => self::TYPE_DATE,
			'required' => true,
		);

		return array(
			'table'   => 'booking',
			'primary' => 'id_booking',
			'fields'  => array(
				'id_product'           => $required,
				'id_product_attribute' => array( 'type' => self::TYPE_INT ),
				'id_cart'              => array( 'type' => self::TYPE_INT ),
				'id_order'             => array( 'type' => self::TYPE_INT ),
				'id_customer'          => array( 'type' => self::TYPE_INT ),
				'id_customization'     => array( 'type' => self::TYPE_INT ),
				'date_start'           => $time,
				'date_end'             => $time,
				'occupied_start'       => $time,
				'occupied_end'         => $time,
				'status'               => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 10,
				),
				'hold_expires'         => array( 'type' => self::TYPE_DATE ),
				'units'                => $required,
				'total_tax_excl'       => array( 'type' => self::TYPE_FLOAT ),
				'total_tax_incl'       => array( 'type' => self::TYPE_FLOAT ),
				'date_add'             => array( 'type' => self::TYPE_DATE ),
				'date_upd'             => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
