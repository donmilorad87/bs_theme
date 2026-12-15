<?php
/**
 * Model of the bs_store_booking_product table.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Model;

use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreBooking\Service\BookingRules;

/**
 * Booking settings of one store product. Times in minutes.
 */
final class BookingProduct extends ObjectModel {

	/** Number columns and their smallest and largest values. */
	public const LIMITS = array(
		'duration_min'      => array( 5, 10080 ),
		'duration_max'      => array( 5, 10080 ),
		'slot_step_min'     => array( 5, 1440 ),
		'buffer_before_min' => array( 0, 1440 ),
		'buffer_after_min'  => array( 0, 1440 ),
		'capacity'          => array( 1, 1000 ),
		'lead_time_min'     => array( 0, 525600 ),
		'window_days'       => array( 0, 3650 ),
		'hold_minutes'      => array( 1, 1440 ),
	);

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$fields = array(
			'id_product'    => array(
				'type'     => self::TYPE_INT,
				'required' => true,
			),
			'is_bookable'   => array( 'type' => self::TYPE_BOOL ),
			'duration_mode' => array(
				'type'    => self::TYPE_STRING,
				'size'    => 8,
				'default' => BookingRules::FIXED,
			),
			'price_unit'    => array(
				'type'    => self::TYPE_STRING,
				'size'    => 8,
				'default' => BookingRules::PER_BOOKING,
			),
			'date_upd'      => array( 'type' => self::TYPE_DATE ),
		);
		foreach ( self::LIMITS as $column => $limit ) {
			$fields[ $column ] = array(
				'type'    => self::TYPE_INT,
				'default' => max( 1, $limit[0] ),
			);
		}

		return array(
			'table'   => 'booking_product',
			'primary' => 'id_booking_product',
			'fields'  => $fields,
		);
	}

	/**
	 * Column checks, plus the ranges of the numbers, the choices and: longest length not below the shortest.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		foreach ( self::LIMITS as $column => $limit ) {
			$value = (int) $this->get( $column );
			if ( $value < $limit[0] || $value > $limit[1] ) {
				$errors[ $column ] = 'invalid';
			}
		}
		if ( ! in_array( $this->get( 'duration_mode' ), array( BookingRules::FIXED, BookingRules::RANGE ), true ) ) {
			$errors['duration_mode'] = 'invalid';
		}
		if ( ! in_array( $this->get( 'price_unit' ), array( BookingRules::PER_BOOKING, BookingRules::PER_HOUR, BookingRules::PER_SLOT ), true ) ) {
			$errors['price_unit'] = 'invalid';
		}
		if ( BookingRules::RANGE === $this->get( 'duration_mode' ) && (int) $this->get( 'duration_max' ) < (int) $this->get( 'duration_min' ) ) {
			$errors['duration_max'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Settings row of a product, or null when it has none.
	 *
	 * @param int $id_product Product.
	 */
	public static function for_product( int $id_product ): ?self {
		return self::paginate(
			array(
				'where'    => array( 'id_product' => $id_product ),
				'per_page' => 1,
			)
		)['rows'][0] ?? null;
	}

	/**
	 * Whether a product is sold by booking.
	 *
	 * @param int $id_product Product.
	 */
	public static function bookable( int $id_product ): bool {
		$row = $id_product > 0 ? self::for_product( $id_product ) : null;

		return null !== $row && 1 === (int) $row->get( 'is_bookable' );
	}

	/**
	 * Id => name of every bookable product, for the select boxes of the booking screens.
	 *
	 * @return array<int,string>
	 */
	public static function bookable_names(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; admin screens need fresh rows.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.id_product, p.name FROM %i b JOIN %i p ON p.id_product = b.id_product WHERE b.is_bookable = 1 ORDER BY p.name LIMIT 1000', self::table(), $wpdb->prefix . 'bs_store_product' ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['id_product'] ] = StoreText::get( (string) $row['name'] );
		}

		return $out;
	}
}
