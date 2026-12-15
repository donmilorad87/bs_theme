<?php
/**
 * Booking menu of the store: calendar, blocked times, special dates, settings.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\StoreBooking\Admin\Pages\CalendarPage;
use BlazingSun\StoreBooking\Model\BookingBlock;
use BlazingSun\StoreBooking\Model\BookingException;
use BlazingSun\StoreBooking\Model\BookingProduct;

/**
 * Added to the store's menu bar through the bs_store_section_classes filter; the store's controller serves the screens.
 */
final class Booking {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Booking', 'bs-store-booking' ),
			'icon'     => 'dashicons-calendar-alt',
			'position' => 25,
			'screens'  => array(
				new CustomScreen( CalendarPage::SLUG, __( 'Calendar', 'bs-store-booking' ), CalendarPage::class ),
				self::blocks(),
				self::exceptions(),
				self::settings(),
			),
		);
	}

	/**
	 * Times the owner blocks.
	 */
	private static function blocks(): CrudScreen {
		return new CrudScreen(
			'bs-store-booking-blocks',
			__( 'Blocked times', 'bs-store-booking' ),
			BookingBlock::class,
			array(
				'date_start' => __( 'From', 'bs-store-booking' ),
				'date_end'   => __( 'To', 'bs-store-booking' ),
				'id_product' => __( 'Product', 'bs-store-booking' ),
				'note'       => __( 'Note', 'bs-store-booking' ),
			),
			array(
				'id_product' => array(
					'label'   => __( 'Product', 'bs-store-booking' ),
					'type'    => 'select',
					'options' => static fn(): array => BookingProduct::bookable_names(),
					'empty'   => __( 'Every bookable product', 'bs-store-booking' ),
				),
				'date_start' => array(
					'label' => __( 'From', 'bs-store-booking' ),
					'type'  => 'datetime',
					'help'  => __( 'Nobody can book this time, buffers included. Times are in the site\'s time zone.', 'bs-store-booking' ),
				),
				'date_end'   => array(
					'label' => __( 'To', 'bs-store-booking' ),
					'type'  => 'datetime',
				),
				'note'       => array(
					'label' => __( 'Note', 'bs-store-booking' ),
					'type'  => 'text',
					'help'  => __( 'Shown on the calendar only, for example "Maintenance".', 'bs-store-booking' ),
				),
			)
		);
	}

	/**
	 * Dates with other opening hours.
	 */
	private static function exceptions(): CrudScreen {
		return new CrudScreen(
			'bs-store-booking-exceptions',
			__( 'Special dates', 'bs-store-booking' ),
			BookingException::class,
			array(
				'date_from'  => __( 'From', 'bs-store-booking' ),
				'date_to'    => __( 'To', 'bs-store-booking' ),
				'id_product' => __( 'Product', 'bs-store-booking' ),
				'closed'     => __( 'Closed', 'bs-store-booking' ),
				'hours'      => __( 'Opening hours', 'bs-store-booking' ),
				'note'       => __( 'Note', 'bs-store-booking' ),
			),
			array(
				'id_product' => array(
					'label'   => __( 'Product', 'bs-store-booking' ),
					'type'    => 'select',
					'options' => static fn(): array => BookingProduct::bookable_names(),
				),
				'date_from'  => array(
					'label' => __( 'From', 'bs-store-booking' ),
					'type'  => 'date',
				),
				'date_to'    => array(
					'label' => __( 'To', 'bs-store-booking' ),
					'type'  => 'date',
					'help'  => __( 'Leave empty for one day.', 'bs-store-booking' ),
				),
				'closed'     => array(
					'label' => __( 'Closed', 'bs-store-booking' ),
					'type'  => 'switch',
					'help'  => __( 'Switch off to open with the hours below instead of the weekly hours.', 'bs-store-booking' ),
				),
				'hours'      => array(
					'label' => __( 'Opening hours', 'bs-store-booking' ),
					'type'  => 'text',
					'help'  => __( 'For example 10:00-14:00 or 09:00-12:00, 13:00-16:00. Needed when the date is not closed.', 'bs-store-booking' ),
				),
				'note'       => array(
					'label' => __( 'Note', 'bs-store-booking' ),
					'type'  => 'text',
					'help'  => __( 'For example "Christmas".', 'bs-store-booking' ),
				),
			)
		);
	}

	/**
	 * Store-wide defaults.
	 */
	private static function settings(): SettingsScreen {
		$minutes = static fn( string $label, string $help ): array => array(
			'label' => $label,
			'type'  => 'number',
			'help'  => $help,
			'check' => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value <= 1440,
		);

		return new SettingsScreen(
			'bs-store-booking-settings',
			__( 'Booking settings', 'bs-store-booking' ),
			array(
				'BS_BOOKING_BUFFER_BEFORE' => $minutes( __( 'Buffer before (minutes)', 'bs-store-booking' ), __( 'Default for new bookable products: time kept free before each booking, for example to prepare a room.', 'bs-store-booking' ) ),
				'BS_BOOKING_BUFFER_AFTER'  => $minutes( __( 'Buffer after (minutes)', 'bs-store-booking' ), __( 'Default for new bookable products: time kept free after each booking, for example to clean.', 'bs-store-booking' ) ),
				'BS_BOOKING_STEP'          => $minutes( __( 'Time step (minutes)', 'bs-store-booking' ), __( 'Default for new bookable products: bookings start every this many minutes from opening time.', 'bs-store-booking' ) ),
				'BS_BOOKING_HOLD_MINUTES'  => $minutes( __( 'Time kept in a cart (minutes)', 'bs-store-booking' ), __( 'Default for new bookable products: how long a time in a cart stays reserved before others can book it again.', 'bs-store-booking' ) ),
				'BS_BOOKING_CANCEL_HOURS'  => $minutes( __( 'Customers may cancel until (hours before)', 'bs-store-booking' ), __( 'Customers can cancel an order of bookings from their account until this many hours before the first booking starts. 0 means customers cannot cancel; they contact you instead.', 'bs-store-booking' ) ),
			)
		);
	}
}
