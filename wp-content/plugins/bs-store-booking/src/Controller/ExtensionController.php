<?php
/**
 * Plugs booking into BS Store: the Booking menu section, the product editor tab, the store templates, the tidy-up.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Controller;

use BlazingSun\StoreBooking\Admin\Pages\BookingTab;
use BlazingSun\StoreBooking\Admin\Sections\Booking;
use BlazingSun\StoreBooking\Service\BookingService;

/**
 * Only the store's own extension points (filters) are used; nothing of the store is replaced.
 */
final class ExtensionController {

	/** Cron event that tidies holds and completes past bookings (holds are also tidied on every availability read). */
	public const CRON = 'bs_store_booking_tidy';

	/** Store templates this plugin ships (templates/public/<name>.php); a theme copy under bs-store/ still wins. */
	public const TEMPLATES = array( 'booking-form', 'booking-account' );

	/**
	 * Constructor.
	 *
	 * @param BookingService $bookings Bookings.
	 */
	public function __construct( private readonly BookingService $bookings ) {}

	/**
	 * Hooks into WordPress and BS Store.
	 */
	public function register(): void {
		add_filter( 'bs_store_section_classes', array( $this, 'section' ) );
		add_filter( 'bs_store_product_tabs', array( $this, 'tab' ) );
		add_filter( 'bs_store_template_path', array( $this, 'template_path' ), 10, 2 );
		add_action( self::CRON, array( $this, 'tidy' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON );
		}
	}

	/**
	 * Filter bs_store_section_classes: the Booking menu section of the store.
	 *
	 * @param mixed $classes Section classes by slug.
	 * @return array<string,string>
	 */
	public function section( $classes ): array {
		return ( is_array( $classes ) ? $classes : array() ) + array( 'booking' => Booking::class );
	}

	/**
	 * Filter bs_store_product_tabs: the Booking tab of the product editor.
	 *
	 * @param mixed $classes Tab classes.
	 * @return string[]
	 */
	public function tab( $classes ): array {
		$classes   = is_array( $classes ) ? $classes : array();
		$classes[] = BookingTab::class;

		return $classes;
	}

	/**
	 * Filter bs_store_template_path: this plugin's templates, unless the theme has its own copy.
	 *
	 * @param mixed $path Path found by the store.
	 * @param mixed $name Template name.
	 */
	public function template_path( $path, $name ): string {
		$path = (string) $path;
		if ( ! in_array( $name, self::TEMPLATES, true ) || '' !== locate_template( 'bs-store/' . $name . '.php' ) ) {
			return $path;
		}

		return dirname( __DIR__, 2 ) . '/templates/public/' . $name . '.php';
	}

	/**
	 * Cron: runs out holds, removes holds of removed cart lines, completes past bookings.
	 */
	public function tidy(): void {
		$this->bookings->repository()->tidy( time() );
	}
}
