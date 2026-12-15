<?php
/**
 * Product editor, Booking tab: sells the product as times instead of a quantity in stock.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Admin\Pages;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\ProductTabs\TabInterface;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreBooking\Model\BookingProduct;
use BlazingSun\StoreBooking\Service\BookingRules;
use BlazingSun\StoreBooking\Service\BookingService;
use BlazingSun\StoreBooking\Service\Hours;

/**
 * Added through the bs_store_product_tabs filter. A bookable product's quantity in stock is not used.
 */
final class BookingTab implements TabInterface {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Tab id.
	 */
	public function slug(): string {
		return 'booking';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Booking', 'bs-store-booking' );
	}

	/**
	 * Place in the tab bar: after Prices and Virtual product.
	 */
	public function position(): int {
		return 26;
	}

	/**
	 * Prints the booking fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$row    = BookingProduct::for_product( $product->id() ) ?? $this->defaults( $product->id() );
		$weekly = ( BookingService::create( $GLOBALS['wpdb'], wp_timezone() ) )->repository()->weekly( $product->id() );
		echo '<table class="form-table" role="presentation">';
		ProductFields::checkbox( __( 'Sold by booking', 'bs-store-booking' ), 'bs_booking_is_bookable', ProductPage::old( 'bs_booking_is_bookable', $row->get( 'is_bookable' ) ), __( 'Customers pick a date and a time on the product page instead of a quantity; the stock is not used. Set the type on the Information tab to Virtual when nothing is delivered. Cash on delivery and Pay at the store need a carrier, so keep the type Standard and add a free carrier (for example "At our place") if you want them. Products with combinations cannot be booked.', 'bs-store-booking' ) );
		ProductFields::select( __( 'Length', 'bs-store-booking' ), 'bs_booking_duration_mode', self::modes(), ProductPage::old( 'bs_booking_duration_mode', $row->get( 'duration_mode' ) ) );
		foreach ( self::labels() as $column => $label ) {
			ProductFields::text( $label['label'], 'bs_booking_' . $column, ProductPage::old( 'bs_booking_' . $column, $row->get( $column ) ), $label['help'], 'small-text' );
		}
		ProductFields::select( __( 'Price', 'bs-store-booking' ), 'bs_booking_price_unit', self::units(), ProductPage::old( 'bs_booking_price_unit', $row->get( 'price_unit' ) ), __( 'The product price (Prices tab, with taxes, discounts and vouchers) is paid this many times. In the cart the quantity is the number of hours or steps.', 'bs-store-booking' ) );
		echo '</table><h3>' . esc_html__( 'Weekly opening hours', 'bs-store-booking' ) . '</h3><p class="description">' . esc_html__( 'Times customers can book, in the site\'s time zone. Several ranges are separated by commas, for example 09:00-12:00, 13:00-17:00. Leave a day empty when closed. Holidays and special days: Booking → Special dates. Times you want to keep free: Booking → Blocked times.', 'bs-store-booking' ) . '</p><table class="form-table" role="presentation">';
		foreach ( self::weekdays() as $day => $name ) {
			ProductFields::text( $name, 'bs_booking_hours_' . $day, ProductPage::old( 'bs_booking_hours_' . $day, Hours::format( $weekly[ $day ] ?? array() ) ) );
		}
		echo '</table>';
	}

	/**
	 * Checks the fields (written in after_save()).
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		unset( $product );

		return self::read( $input )['errors'];
	}

	/**
	 * Writes the booking settings and the weekly hours.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$posted = self::read( $input );
		$row    = BookingProduct::for_product( $product->id() );
		if ( null === $row && 0 === (int) $posted['row']['is_bookable'] ) {
			return array();
		}
		$row ??= new BookingProduct( array( 'id_product' => $product->id() ) );
		foreach ( $posted['row'] as $column => $value ) {
			$row->set( $column, $value );
		}
		$repo = BookingService::create( $GLOBALS['wpdb'], wp_timezone() )->repository();
		if ( ! $row->save() || ! $repo->replace_weekly( $product->id(), $posted['weekly'] ) ) {
			return array( 'bs_booking_is_bookable' => __( 'The booking settings could not be saved. Try again.', 'bs-store-booking' ) );
		}

		return array();
	}

	/**
	 * Posted values, checked.
	 *
	 * @param array<string,mixed> $input Posted form.
	 * @return array{row:array<string,int|string>,weekly:array<int,array<int,array{0:string,1:string}>>,errors:array<string,string>}
	 */
	private static function read( array $input ): array {
		$text   = static fn( string $name ): string => is_scalar( $input[ $name ] ?? null ) ? trim( sanitize_text_field( (string) $input[ $name ] ) ) : '';
		$row    = array(
			'is_bookable'   => '1' === $text( 'bs_booking_is_bookable' ) ? 1 : 0,
			'duration_mode' => $text( 'bs_booking_duration_mode' ),
			'price_unit'    => $text( 'bs_booking_price_unit' ),
		);
		$errors = array();
		foreach ( self::labels() as $column => $label ) {
			$raw            = $text( 'bs_booking_' . $column );
			$row[ $column ] = ctype_digit( $raw ) ? (int) $raw : -1;
		}
		$check = new BookingProduct( $row + array( 'id_product' => 1 ) );
		$names = array_map( static fn( array $label ): string => $label['label'], self::labels() ) + array(
			'duration_mode' => __( 'Length', 'bs-store-booking' ),
			'price_unit'    => __( 'Price', 'bs-store-booking' ),
		);
		foreach ( array_keys( $check->validate() ) as $column ) {
			/* translators: %s: field label. */
			$errors[ 'bs_booking_' . $column ] = sprintf( __( '%s is not valid.', 'bs-store-booking' ), $names[ $column ] ?? $column );
		}
		$weekly = array();
		foreach ( self::weekdays() as $day => $name ) {
			$ranges = Hours::parse( $text( 'bs_booking_hours_' . $day ) );
			if ( null === $ranges ) {
				/* translators: %s: day of the week. */
				$errors[ 'bs_booking_hours_' . $day ] = sprintf( __( 'The hours of %s cannot be read. Write them like 09:00-12:00, 13:00-17:00.', 'bs-store-booking' ), $name );
			}
			$weekly[ $day ] = $ranges ?? array();
		}

		return array(
			'row'    => $row,
			'weekly' => array_filter( $weekly ),
			'errors' => $errors,
		);
	}

	/**
	 * Settings of a product that has none yet: the store-wide defaults (Booking → Settings).
	 *
	 * @param int $id_product Product.
	 */
	private function defaults( int $id_product ): BookingProduct {
		return new BookingProduct(
			array(
				'id_product'        => $id_product,
				'duration_min'      => 60,
				'duration_max'      => 60,
				'slot_step_min'     => (int) $this->config->get( 'BS_BOOKING_STEP', '30' ),
				'buffer_before_min' => (int) $this->config->get( 'BS_BOOKING_BUFFER_BEFORE', '0' ),
				'buffer_after_min'  => (int) $this->config->get( 'BS_BOOKING_BUFFER_AFTER', '0' ),
				'hold_minutes'      => (int) $this->config->get( 'BS_BOOKING_HOLD_MINUTES', '15' ),
				'capacity'          => 1,
				'window_days'       => 90,
			)
		);
	}

	/**
	 * Labels and help of the number fields.
	 *
	 * @return array<string,array{label:string,help:string}>
	 */
	private static function labels(): array {
		return array(
			'duration_min'      => array(
				'label' => __( 'Length (minutes)', 'bs-store-booking' ),
				'help'  => __( 'Length of one booking, or the shortest a customer can choose.', 'bs-store-booking' ),
			),
			'duration_max'      => array(
				'label' => __( 'Longest length (minutes)', 'bs-store-booking' ),
				'help'  => __( 'Only when customers choose the length: the longest they can choose, in time steps.', 'bs-store-booking' ),
			),
			'slot_step_min'     => array(
				'label' => __( 'Time step (minutes)', 'bs-store-booking' ),
				'help'  => __( 'Bookings start every this many minutes from opening time, and a chosen length grows by this much.', 'bs-store-booking' ),
			),
			'buffer_before_min' => array(
				'label' => __( 'Buffer before (minutes)', 'bs-store-booking' ),
				'help'  => __( 'Kept free before each booking and never sold. It may reach before opening time.', 'bs-store-booking' ),
			),
			'buffer_after_min'  => array(
				'label' => __( 'Buffer after (minutes)', 'bs-store-booking' ),
				'help'  => __( 'Kept free after each booking and never sold. It may reach after closing time.', 'bs-store-booking' ),
			),
			'capacity'          => array(
				'label' => __( 'Bookings at the same time', 'bs-store-booking' ),
				'help'  => __( 'How many customers can book the same time, for example 1 for a room or 8 for a class.', 'bs-store-booking' ),
			),
			'lead_time_min'     => array(
				'label' => __( 'Book at least (minutes ahead)', 'bs-store-booking' ),
				'help'  => __( 'How long before the start a booking must be made. 0 means until it starts.', 'bs-store-booking' ),
			),
			'window_days'       => array(
				'label' => __( 'Book at most (days ahead)', 'bs-store-booking' ),
				'help'  => __( 'How far ahead customers can book. 0 means no limit.', 'bs-store-booking' ),
			),
			'hold_minutes'      => array(
				'label' => __( 'Time kept in a cart (minutes)', 'bs-store-booking' ),
				'help'  => __( 'How long a time in a cart stays reserved. If the customer has not ordered by then, others can book it again.', 'bs-store-booking' ),
			),
		);
	}

	/**
	 * Duration modes.
	 *
	 * @return array<string,string>
	 */
	private static function modes(): array {
		return array(
			BookingRules::FIXED => __( 'Always the same length', 'bs-store-booking' ),
			BookingRules::RANGE => __( 'The customer chooses the length', 'bs-store-booking' ),
		);
	}

	/**
	 * Price units.
	 *
	 * @return array<string,string>
	 */
	private static function units(): array {
		return array(
			BookingRules::PER_BOOKING => __( 'Per booking', 'bs-store-booking' ),
			BookingRules::PER_HOUR    => __( 'Per hour (a started hour counts as a whole one)', 'bs-store-booking' ),
			BookingRules::PER_SLOT    => __( 'Per time step', 'bs-store-booking' ),
		);
	}

	/**
	 * ISO weekday => name.
	 *
	 * @return array<int,string>
	 */
	public static function weekdays(): array {
		return array(
			1 => __( 'Monday', 'bs-store-booking' ),
			2 => __( 'Tuesday', 'bs-store-booking' ),
			3 => __( 'Wednesday', 'bs-store-booking' ),
			4 => __( 'Thursday', 'bs-store-booking' ),
			5 => __( 'Friday', 'bs-store-booking' ),
			6 => __( 'Saturday', 'bs-store-booking' ),
			7 => __( 'Sunday', 'bs-store-booking' ),
		);
	}
}
