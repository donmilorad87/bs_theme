<?php
/**
 * Queries of the booking tables.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Service;

use BlazingSun\StoreBooking\Model\Booking;
use BlazingSun\StoreBooking\Model\BookingBlock;
use BlazingSun\StoreBooking\Model\BookingRule;
use DateTimeImmutable;
use DateTimeZone;
use wpdb;

/**
 * Reads and tidies bookings, blocks and opening hours. Booking times are UTC in the database, blocks local.
 */
final class BookingRepository {

	/** Most rows one list reads (a calendar month of a busy shop stays far below). */
	private const LIMIT = 2000;

	/**
	 * Constructor.
	 *
	 * @param wpdb         $db WordPress database.
	 * @param DateTimeZone $tz Site time zone.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly DateTimeZone $tz
	) {}

	/**
	 * Weekly ranges of a product: ISO weekday => ranges.
	 *
	 * @param int $id_product Product.
	 * @return array<int,array<int,array{0:string,1:string}>>
	 */
	public function weekly( int $id_product ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; opening hours must be fresh.
		$rows   = $this->db->get_results( $this->db->prepare( 'SELECT weekday, time_from, time_to FROM %i WHERE id_product = %d ORDER BY weekday, time_from', BookingRule::table(), $id_product ), ARRAY_A );
		$weekly = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$weekly[ (int) $row['weekday'] ][] = array( (string) $row['time_from'], (string) $row['time_to'] );
		}

		return $weekly;
	}

	/**
	 * Replaces a product's weekly ranges.
	 *
	 * @param int                                                      $id_product Product.
	 * @param array<int,array<int,array{0:string,1:string}>> $weekly     ISO weekday => ranges.
	 */
	public function replace_weekly( int $id_product, array $weekly ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->delete( BookingRule::table(), array( 'id_product' => $id_product ), array( '%d' ) );
		foreach ( $weekly as $weekday => $ranges ) {
			foreach ( $ranges as $range ) {
				$rule = new BookingRule(
					array(
						'id_product' => $id_product,
						'weekday'    => $weekday,
						'time_from'  => $range[0],
						'time_to'    => $range[1],
					)
				);
				$done = $rule->save() && $done;
			}
		}

		return $done;
	}

	/**
	 * Exception rows of a product touching a date range.
	 *
	 * @param int    $id_product Product.
	 * @param string $from       First date.
	 * @param string $to         Last date.
	 * @return array<int,array<string,mixed>>
	 */
	public function exceptions( int $id_product, string $from, string $to ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT date_from, date_to, closed, hours FROM %i WHERE id_product = %d AND date_from <= %s AND (date_from >= %s OR date_to >= %s) ORDER BY date_from LIMIT %d', $this->db->prefix . 'bs_store_booking_exception', $id_product, $to, $from, $from, self::LIMIT ), ARRAY_A );

		return array_map( static fn( array $row ): array => array_map( 'strval', $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * What takes a product's time between two moments, as SlotFinder reads it: bookings and live holds (with their
	 * buffers) and owner blocks of the product or of every product.
	 *
	 * @param int $id_product Product.
	 * @param int $from       From (timestamp).
	 * @param int $to         To (timestamp).
	 * @param int $now        Now (timestamp): holds that ran out do not count.
	 * @return array<int,array{start:int,end:int,before:int,after:int,block?:bool}>
	 */
	public function taken( int $id_product, int $from, int $to, int $now ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh (read after the product lock).
		$rows  = $this->db->get_results( $this->db->prepare( "SELECT date_start, date_end, occupied_start, occupied_end FROM %i WHERE id_product = %d AND occupied_start < %s AND occupied_end > %s AND (status IN ('confirmed', 'completed') OR (status = 'held' AND hold_expires > %s)) LIMIT %d", Booking::table(), $id_product, gmdate( 'Y-m-d H:i:s', $to ), gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $now ), self::LIMIT ), ARRAY_A );
		$taken = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$start   = self::utc( (string) $row['date_start'] );
			$end     = self::utc( (string) $row['date_end'] );
			$taken[] = array(
				'start'  => $start,
				'end'    => $end,
				'before' => intdiv( $start - self::utc( (string) $row['occupied_start'] ), 60 ),
				'after'  => intdiv( self::utc( (string) $row['occupied_end'] ) - $end, 60 ),
			);
		}
		foreach ( $this->blocks( $id_product, $from, $to ) as $block ) {
			$taken[] = $block + array(
				'before' => 0,
				'after'  => 0,
				'block'  => true,
			);
		}

		return $taken;
	}

	/**
	 * Owner blocks of a product (or of every product) between two moments.
	 *
	 * @param int $id_product Product, 0 for the blocks of every product only.
	 * @param int $from       From (timestamp).
	 * @param int $to         To (timestamp).
	 * @return array<int,array{id:int,id_product:int,start:int,end:int,note:string}>
	 */
	public function blocks( int $id_product, int $from, int $to ): array {
		// Blocks are local times: widen by a day so the time zone never cuts one off, then compare as timestamps.
		$local = fn( int $ts ): string => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $this->tz )->format( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE (id_product = %d OR id_product = 0 OR %d = -1) AND date_start < %s AND date_end > %s ORDER BY date_start LIMIT %d', BookingBlock::table(), $id_product, $id_product, $local( $to + DAY_IN_SECONDS ), $local( $from - DAY_IN_SECONDS ), self::LIMIT ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$start = ( new DateTimeImmutable( (string) $row['date_start'], $this->tz ) )->getTimestamp();
			$end   = ( new DateTimeImmutable( (string) $row['date_end'], $this->tz ) )->getTimestamp();
			if ( $start < $to && $end > $from ) {
				$out[] = array(
					'id'         => (int) $row['id_booking_block'],
					'id_product' => (int) $row['id_product'],
					'start'      => $start,
					'end'        => $end,
					'note'       => (string) $row['note'],
				);
			}
		}

		return $out;
	}

	/**
	 * Bookings shown on the calendar (held, confirmed, completed) between two moments; id_product 0 = all.
	 *
	 * @param int $id_product Product or 0.
	 * @param int $from       From (timestamp).
	 * @param int $to         To (timestamp).
	 * @param int $now        Now: holds that ran out are left out.
	 * @return Booking[]
	 */
	public function calendar( int $id_product, int $from, int $to, int $now ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i WHERE (id_product = %d OR %d = 0) AND occupied_start < %s AND occupied_end > %s AND (status IN ('confirmed', 'completed') OR (status = 'held' AND hold_expires > %s)) ORDER BY date_start LIMIT %d", Booking::table(), $id_product, $id_product, gmdate( 'Y-m-d H:i:s', $to ), gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $now ), self::LIMIT ), ARRAY_A );

		return array_map( static fn( array $row ): Booking => new Booking( $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Bookings of a customer that came with an order, newest first.
	 *
	 * @param int $id_customer Customer.
	 * @return Booking[]
	 */
	public function for_customer( int $id_customer ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_customer = %d AND id_order > 0 ORDER BY date_start DESC LIMIT %d', Booking::table(), $id_customer, self::LIMIT ), ARRAY_A );

		return array_map( static fn( array $row ): Booking => new Booking( $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Bookings of an order.
	 *
	 * @param int $id_order Order.
	 * @return Booking[]
	 */
	public function for_order( int $id_order ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_order = %d ORDER BY date_start LIMIT %d', Booking::table(), $id_order, self::LIMIT ), ARRAY_A );

		return array_map( static fn( array $row ): Booking => new Booking( $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Bookings a cart brought to an order: not ordered yet and still in the cart (held, or a hold that ran out
	 * while the customer was paying).
	 *
	 * @param int $id_cart Cart.
	 * @return Booking[]
	 */
	public function for_cart( int $id_cart ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT b.* FROM %i b JOIN %i c ON c.id_customization = b.id_customization WHERE b.id_cart = %d AND b.id_order = 0 AND b.status IN ('held', 'cancelled') ORDER BY b.date_start LIMIT %d", Booking::table(), $this->db->prefix . 'bs_store_customization', $id_cart, self::LIMIT ), ARRAY_A );

		return array_map( static fn( array $row ): Booking => new Booking( $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Units of a cart's live holds of a product (rows whose cart line still exists).
	 *
	 * @param int $id_cart    Cart.
	 * @param int $id_product Product.
	 * @param int $now        Now.
	 */
	public function held_units( int $id_cart, int $id_product, int $now ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; must be fresh.
		return (int) $this->db->get_var( $this->db->prepare( "SELECT COALESCE(SUM(b.units), 0) FROM %i b JOIN %i c ON c.id_customization = b.id_customization WHERE b.id_cart = %d AND b.id_product = %d AND b.id_order = 0 AND b.status = 'held' AND b.hold_expires > %s", Booking::table(), $this->db->prefix . 'bs_store_customization', $id_cart, $id_product, gmdate( 'Y-m-d H:i:s', $now ) ) );
	}

	/**
	 * Tidies up: holds that ran out are cancelled, holds whose cart line was removed are deleted, bookings that
	 * ended are completed.
	 *
	 * @param int $now Now.
	 */
	public function tidy( int $now ): bool {
		$table = Booking::table();
		$time  = gmdate( 'Y-m-d H:i:s', $now );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$done = false !== $this->db->query( $this->db->prepare( "UPDATE %i SET status = 'cancelled' WHERE status = 'held' AND id_order = 0 AND hold_expires <= %s", $table, $time ) );
		$done = false !== $this->db->query( $this->db->prepare( "DELETE b FROM %i b LEFT JOIN %i c ON c.id_customization = b.id_customization WHERE b.id_order = 0 AND b.status IN ('held', 'cancelled') AND c.id_customization IS NULL", $table, $this->db->prefix . 'bs_store_customization' ) ) && $done;
		$done = false !== $this->db->query( $this->db->prepare( "UPDATE %i SET status = 'completed' WHERE status = 'confirmed' AND date_end <= %s", $table, $time ) ) && $done;
		// phpcs:enable
		if ( ! $done ) {
			self::log( 'Tidying the bookings failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Locks a product's booking settings row until the transaction ends: two customers booking the same product
	 * wait for each other, so both cannot take the last free time.
	 *
	 * @param int $id_product Product.
	 */
	public function lock_product( int $id_product ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; a locking read inside the caller's transaction.
		return null !== $this->db->get_var( $this->db->prepare( 'SELECT id_booking_product FROM %i WHERE id_product = %d AND is_bookable = 1 FOR UPDATE', $this->db->prefix . 'bs_store_booking_product', $id_product ) );
	}

	/**
	 * Id of the personalisation field that labels bookings in carts and orders ("Booking"). It belongs to no product
	 * (id_product 0), so no product page shows it as a field to fill in. Made on first use.
	 */
	public function customization_field(): int {
		$table = $this->db->prefix . 'bs_store_customization_field';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$id = (int) $this->db->get_var( $this->db->prepare( 'SELECT id_customization_field FROM %i WHERE id_product = 0 AND name = %s ORDER BY id_customization_field LIMIT 1', $table, 'Booking' ) );
		if ( $id > 0 ) {
			return $id;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->insert(
			$table,
			array(
				'id_product' => 0,
				'type'       => 1,
				'required'   => 0,
				'name'       => 'Booking',
			),
			array( '%d', '%d', '%d', '%s' )
		);
		if ( false === $done ) {
			self::log( 'Creating the booking field failed: ' . $this->db->last_error );
			return 0;
		}

		return (int) $this->db->insert_id;
	}

	/**
	 * Timestamp of a UTC "Y-m-d H:i:s".
	 *
	 * @param string $utc Time.
	 */
	public static function utc( string $utc ): int {
		return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}

	/**
	 * Logs a failure.
	 *
	 * @param string $message Message.
	 */
	public static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failure must leave a trace.
		error_log( '[bs-store-booking] ' . $message );
	}
}
