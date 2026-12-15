<?php
/**
 * Model of the bs_store_booking_block table.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * A time the shop owner blocks on the calendar; id_product 0 = every bookable product. Local times.
 */
final class BookingBlock extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'booking_block',
			'primary' => 'id_booking_block',
			'fields'  => array(
				'id_product' => array( 'type' => self::TYPE_INT ),
				'date_start' => array(
					'type'     => self::TYPE_DATE,
					'required' => true,
				),
				'date_end'   => array(
					'type'     => self::TYPE_DATE,
					'required' => true,
				),
				'note'       => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
			),
		);
	}

	/**
	 * Column checks, plus: the block must end after it starts.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! isset( $errors['date_end'] ) && (string) $this->get( 'date_end' ) <= (string) $this->get( 'date_start' ) ) {
			$errors['date_end'] = 'invalid';
		}

		return $errors;
	}
}
