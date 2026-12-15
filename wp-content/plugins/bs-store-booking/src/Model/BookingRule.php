<?php
/**
 * Model of the bs_store_booking_rule table.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * One opening range of a bookable product on one weekday (1 = Monday … 7 = Sunday), times "HH:MM".
 */
final class BookingRule extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'booking_rule',
			'primary' => 'id_booking_rule',
			'fields'  => array(
				'id_product' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'weekday'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'time_from'  => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 5,
				),
				'time_to'    => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 5,
				),
			),
		);
	}
}
