<?php
/**
 * Model of the bs_store_booking_exception table.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Model;

use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\StoreBooking\Service\Hours;

/**
 * Dates with other opening hours: closed, or special hours that replace the weekly ones.
 */
final class BookingException extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'booking_exception',
			'primary' => 'id_booking_exception',
			'fields'  => array(
				'id_product' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'date_from'  => array(
					'type'     => self::TYPE_DATE,
					'required' => true,
				),
				'date_to'    => array( 'type' => self::TYPE_DATE ),
				'closed'     => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'hours'      => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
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
	 * Column checks, plus: special hours must be readable ("10:00-14:00, 15:00-16:00") and present unless the date is
	 * closed, and the last date may not come before the first.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		$hours  = Hours::parse( (string) $this->get( 'hours' ) );
		if ( null === $hours || ( 0 === (int) $this->get( 'closed' ) && array() === $hours ) ) {
			$errors['hours'] = 'invalid';
		}
		$to = (string) $this->get( 'date_to' );
		if ( '' !== $to && ! str_starts_with( $to, '0000' ) && $to < (string) $this->get( 'date_from' ) ) {
			$errors['date_to'] = 'invalid';
		}

		return $errors;
	}
}
