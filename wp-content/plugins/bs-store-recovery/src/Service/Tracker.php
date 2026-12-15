<?php
/**
 * Follows carts: every saved change, every checkout step reached, the contact typed, the order at the end.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

/**
 * No hooks, no superglobals: TrackingController hands over the cart summary and the contact it found.
 */
final class Tracker {

	/**
	 * Constructor.
	 *
	 * @param Repository $repo Rows.
	 */
	public function __construct( private readonly Repository $repo ) {}

	/**
	 * Columns of a cart summary (CartService::summary()): value, products, items. Pure.
	 *
	 * @param array<string,mixed> $summary Summary.
	 * @return array{total:float,total_text:string,products:int,items:string}
	 */
	public static function snapshot( array $summary ): array {
		$items = array();
		foreach ( array_slice( (array) ( $summary['items'] ?? array() ), 0, 50 ) as $item ) {
			$items[] = array(
				'id_product' => (int) ( $item['id_product'] ?? 0 ),
				'name'       => mb_substr( trim( (string) ( $item['name'] ?? '' ) . ' ' . (string) ( $item['attributes'] ?? '' ) ), 0, 200 ),
				'quantity'   => (int) ( $item['quantity'] ?? 0 ),
				'total'      => (string) ( $item['total_formatted'] ?? '' ),
			);
		}

		return array(
			'total'      => (float) ( $summary['totals']['total'] ?? 0 ),
			'total_text' => mb_substr( (string) ( $summary['totals']['total_formatted'] ?? '' ), 0, 64 ),
			'products'   => (int) ( $summary['count'] ?? 0 ),
			'items'      => (string) wp_json_encode( $items, JSON_UNESCAPED_UNICODE ),
		);
	}

	/**
	 * "2 × Candle (Red)" lines of a stored items column, for {products}. Pure.
	 *
	 * @param string $items items column.
	 */
	public static function product_lines( string $items ): string {
		$lines = array();
		foreach ( (array) json_decode( $items, true ) as $item ) {
			if ( is_array( $item ) ) {
				$lines[] = (int) ( $item['quantity'] ?? 0 ) . ' × ' . (string) ( $item['name'] ?? '' );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * A cart changed or a checkout step was reached.
	 *
	 * @param int                      $id_cart Store cart.
	 * @param int                      $id_shop Shop.
	 * @param array<string,mixed>|null $summary Cart summary, null when not known (only the step changed).
	 * @param string                   $step    Checkout step reached ('' for a cart change).
	 * @param array<string,mixed>      $contact id_customer, email, phone, locale ('' / 0 = unknown).
	 */
	public function touch( int $id_cart, int $id_shop, ?array $summary, string $step, array $contact ): void {
		$row    = $this->repo->by_cart( $id_cart );
		$status = null === $row ? Abandonment::ACTIVE : (string) $row['status'];
		if ( null !== $summary && 0 === (int) ( $summary['count'] ?? 0 ) ) {
			$this->emptied( $row );
			return;
		}
		if ( in_array( $status, Abandonment::CLOSED, true ) || ( null === $row && null === $summary ) ) {
			return;
		}
		$data = array(
			'id_shop'       => $id_shop,
			'status'        => Abandonment::after_activity( $status ),
			'date_activity' => Repository::dt( time() ),
			'next_at'       => null,
		) + array_filter( $contact ) + ( null === $summary ? array() : self::snapshot( $summary ) );
		if ( '' !== $step ) {
			$data['step'] = Abandonment::furthest( (string) ( $row['step'] ?? '' ), $step );
			$data['kind'] = Abandonment::kind( $data['step'] );
		}
		$id = $this->repo->save_cart( $id_cart, $data );
		if ( null === $row ) {
			$this->repo->event( $id, 'tracked' );
		} elseif ( Abandonment::ACTIVE !== $status ) {
			$this->repo->event( $id, 'returned' );
		}
		if ( '' !== $step && ( $data['step'] ?? '' ) !== ( $row['step'] ?? '' ) ) {
			$this->repo->event( $id, 'step', array( 'detail' => $step ) );
		}
		if ( ! empty( $contact['email'] ) && ( $row['email'] ?? '' ) !== $contact['email'] ) {
			$this->repo->event( $id, 'contact', array( 'detail' => 'email' ) );
		}
	}

	/**
	 * A contact was typed (email capture, SMS opt-in) for a followed cart.
	 *
	 * @param int                 $id_cart Store cart.
	 * @param array<string,mixed> $contact email and / or phone.
	 */
	public function contact( int $id_cart, array $contact ): bool {
		$row     = $this->repo->by_cart( $id_cart );
		$contact = array_filter( array_intersect_key( $contact, array_flip( array( 'email', 'phone', 'id_customer', 'locale' ) ) ) );
		if ( null === $row || array() === $contact || in_array( (string) $row['status'], Abandonment::CLOSED, true ) ) {
			return false;
		}
		$done = $this->repo->update( (int) $row['id_recovery_cart'], $contact );
		$new  = array_diff_assoc( array_intersect_key( $contact, array_flip( array( 'email', 'phone' ) ) ), $row );
		if ( $done && array() !== $new ) {
			$this->repo->event( (int) $row['id_recovery_cart'], 'contact', array( 'detail' => implode( ', ', array_keys( $new ) ) ) );
		}

		return $done;
	}

	/**
	 * The cart became an order.
	 *
	 * @param int    $id_cart  Store cart of the order.
	 * @param int    $id_order Order.
	 * @param float  $revenue  Order total paid (tax incl.).
	 */
	public function ordered( int $id_cart, int $id_order, float $revenue ): void {
		$rows = array_filter( $this->repo->for_order( $id_cart ), static fn( array $row ): bool => ! in_array( (string) $row['status'], Abandonment::CLOSED, true ) );
		// A merged cart is the one the reminder brought back: it gets the revenue; the visitor's own cart is a plain sale.
		usort( $rows, static fn( array $a, array $b ): int => array( (int) $b['clicks'], (int) $b['reminders'] ) <=> array( (int) $a['clicks'], (int) $a['reminders'] ) );
		foreach ( array_values( $rows ) as $i => $row ) {
			$this->close( $row, $id_order, 0 === $i ? $revenue : 0.0 );
		}
	}

	/**
	 * Closes one row after an order.
	 *
	 * @param array<string,mixed> $row      Row.
	 * @param int                 $id_order Order.
	 * @param float               $revenue  Revenue counted on this row.
	 */
	private function close( array $row, int $id_order, float $revenue ): void {
		$status  = Abandonment::after_order(
			array(
				'status'    => (string) $row['status'],
				'reminders' => (int) $row['reminders'],
				'clicks'    => (int) $row['clicks'],
			)
		);
		$click   = (int) $row['id_event_click'] > 0 ? $this->repo->find_event( (int) $row['id_event_click'] ) : null;
		$channel = Abandonment::RECOVERED !== $status ? '' : ( null === $click ? 'direct' : ( '' === (string) $click['channel'] ? 'link' : (string) $click['channel'] ) );
		$this->repo->update(
			(int) $row['id_recovery_cart'],
			array(
				'status'            => $status,
				'id_order'          => $id_order,
				'revenue'           => $revenue,
				'recovered_channel' => $channel,
				'date_closed'       => Repository::dt( time() ),
				'next_at'           => null,
			)
		);
		$this->repo->event(
			(int) $row['id_recovery_cart'],
			$status,
			array(
				'detail'  => '#' . $id_order,
				'channel' => $channel,
			)
		);
	}

	/**
	 * Every product was removed.
	 *
	 * @param array<string,mixed>|null $row Row.
	 */
	private function emptied( ?array $row ): void {
		if ( null === $row ) {
			return;
		}
		$next = Abandonment::after_empty( (string) $row['status'] );
		if ( 'forget' === $next ) {
			$this->repo->forget( (int) $row['id_recovery_cart'] );
		} elseif ( Abandonment::LOST === $next ) {
			$this->repo->update(
				(int) $row['id_recovery_cart'],
				array(
					'status'      => Abandonment::LOST,
					'products'    => 0,
					'date_closed' => Repository::dt( time() ),
				)
			);
			$this->repo->event( (int) $row['id_recovery_cart'], 'lost', array( 'detail' => 'emptied' ) );
		}
	}
}
