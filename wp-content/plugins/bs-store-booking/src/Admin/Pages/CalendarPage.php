<?php
/**
 * Booking → Calendar: bookings, holds and blocked times by month, week or day.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\CustomerViewPage;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreBooking\Model\Booking;
use BlazingSun\StoreBooking\Model\BookingProduct;
use BlazingSun\StoreBooking\Service\BookingRepository;
use BlazingSun\StoreBooking\Service\BookingRules;
use BlazingSun\StoreBooking\Service\BookingService;
use BlazingSun\StoreBooking\Service\CalendarGrid;
use DateTimeImmutable;

/**
 * Server-rendered grid (no calendar library). Read-only: blocked times are added on Booking → Blocked times.
 */
final class CalendarPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-booking-calendar';

	/**
	 * Constructor (no work: built on every wp-admin request).
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file BS Store's main file.
	 */
	public function __construct( Configuration $config, string $plugin_file ) {
		unset( $config, $plugin_file );
	}

	/**
	 * No form handlers: the page only reads.
	 */
	public function register(): void {}

	/**
	 * Prints the calendar.
	 */
	public function render(): void {
		$bookings = BookingService::create( $GLOBALS['wpdb'], wp_timezone() );
		$today    = wp_date( 'Y-m-d' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view, day and product only choose what is shown.
		list( $view, $date ) = CalendarGrid::normalise(
			isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '',
			isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '',
			$today
		);
		$product             = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0;
		// phpcs:enable
		list( $from, $to ) = CalendarGrid::range( $view, $date );
		$tz                = $bookings->timezone();
		$start             = ( new DateTimeImmutable( $from, $tz ) )->getTimestamp();
		$end               = ( new DateTimeImmutable( $to, $tz ) )->modify( '+1 day' )->getTimestamp();
		$repo              = $bookings->repository();
		$repo->tidy( time() );
		$products = BookingProduct::bookable_names();
		$version  = (string) get_file_data( BS_STORE_BOOKING_FILE, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_style( 'bs-store-booking-admin', plugins_url( 'assets/css/booking-admin.css', BS_STORE_BOOKING_FILE ), array(), $version );

		$bs_store_booking = array(
			'view'     => $view,
			'date'     => $date,
			'today'    => $today,
			'product'  => $product,
			'products' => $products,
			'days'     => CalendarGrid::days( $from, $to ),
			'items'    => $this->items( $bookings, $repo->calendar( $product, $start, $end, time() ), $repo->blocks( $product > 0 ? $product : -1, $start, $end ), $products ),
			'url'      => static fn( array $args ): string => add_query_arg(
				$args + array(
					'view'    => $view,
					'date'    => $date,
					'product' => $product,
				),
				admin_url( 'admin.php?page=' . self::SLUG )
			),
			'prev'     => CalendarGrid::shift( $view, $date, -1 ),
			'next'     => CalendarGrid::shift( $view, $date, 1 ),
			'block'    => $this->screen_url( 'bs-store-booking-blocks', array( 'action' => 'new' ) ),
			'title'    => $this->title( $view, $from, $to, $date ),
		);
		require dirname( BS_STORE_BOOKING_FILE ) . '/templates/admin/calendar.php';
	}

	/**
	 * Calendar items by local day, in time order.
	 *
	 * @param BookingService                                                     $bookings Bookings.
	 * @param Booking[]                                                          $rows     Bookings and holds.
	 * @param array<int,array{id:int,id_product:int,start:int,end:int,note:string}> $blocks   Owner blocks.
	 * @param array<int,string>                                                  $products Product names.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function items( BookingService $bookings, array $rows, array $blocks, array $products ): array {
		$tz    = $bookings->timezone();
		$items = array();
		foreach ( $rows as $row ) {
			$start                                      = BookingRepository::utc( (string) $row->get( 'date_start' ) );
			$end                                        = BookingRepository::utc( (string) $row->get( 'date_end' ) );
			$customer                                   = Customer::find( (int) $row->get( 'id_customer' ) );
			$held                                       = BookingRules::HELD === $row->get( 'status' );
			$items[ wp_date( 'Y-m-d', $start, $tz ) ][] = array(
				'kind'     => $held ? 'held' : 'booking',
				'start'    => $start,
				'end'      => $end,
				'occ_from' => BookingRepository::utc( (string) $row->get( 'occupied_start' ) ),
				'occ_to'   => BookingRepository::utc( (string) $row->get( 'occupied_end' ) ),
				'label'    => $bookings->label( $start, $end ),
				'time'     => wp_date( 'H:i', $start, $tz ) . '–' . wp_date( 'H:i', $end, $tz ),
				'product'  => $products[ (int) $row->get( 'id_product' ) ] ?? '#' . (int) $row->get( 'id_product' ),
				'order'    => $held ? '' : OrderAdmin::order_url( (int) $row->get( 'id_order' ) ),
				'customer' => null === $customer ? '' : trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
				'cust_url' => null === $customer ? '' : CustomerViewPage::url( $customer->id() ),
				'note'     => $held ? sprintf( /* translators: %s: time the hold runs out. */ __( 'In a cart until %s', 'bs-store-booking' ), wp_date( 'H:i', BookingRepository::utc( (string) $row->get( 'hold_expires' ) ), $tz ) ) : '',
			);
		}
		foreach ( $blocks as $block ) {
			$items[ wp_date( 'Y-m-d', $block['start'], $tz ) ][] = array(
				'kind'     => 'block',
				'start'    => $block['start'],
				'end'      => $block['end'],
				'occ_from' => $block['start'],
				'occ_to'   => $block['end'],
				'label'    => $bookings->label( $block['start'], $block['end'] ),
				'time'     => wp_date( 'H:i', $block['start'], $tz ) . '–' . wp_date( 'H:i', $block['end'], $tz ),
				'product'  => $products[ $block['id_product'] ] ?? __( 'Every bookable product', 'bs-store-booking' ),
				'order'    => $this->screen_url(
					'bs-store-booking-blocks',
					array(
						'action' => 'edit',
						'id'     => $block['id'],
					)
				),
				'customer' => '',
				'cust_url' => '',
				'note'     => '' === $block['note'] ? __( 'Blocked', 'bs-store-booking' ) : $block['note'],
			);
		}
		foreach ( $items as &$list ) {
			usort( $list, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		}

		return $items;
	}

	/**
	 * Address of another store screen.
	 *
	 * @param string                   $slug Screen slug.
	 * @param array<string,int|string> $args Query arguments.
	 */
	private function screen_url( string $slug, array $args ): string {
		$screen = Screens::find( $slug );

		return null === $screen ? '' : AdminController::screen_url( $screen, $args );
	}

	/**
	 * Heading of the view: "December 2026", "14 – 20 Dec 2026" or "Thursday 17 December 2026".
	 *
	 * @param string $view View.
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @param string $date Day asked for.
	 */
	private function title( string $view, string $from, string $to, string $date ): string {
		$ts = static fn( string $d ): int => ( new DateTimeImmutable( $d . ' 12:00', wp_timezone() ) )->getTimestamp();

		return match ( $view ) {
			'day'   => wp_date( 'l j F Y', $ts( $date ) ),
			'week'  => wp_date( 'j M', $ts( $from ) ) . ' – ' . wp_date( 'j M Y', $ts( $to ) ),
			default => wp_date( 'F Y', $ts( $date ) ),
		};
	}
}
