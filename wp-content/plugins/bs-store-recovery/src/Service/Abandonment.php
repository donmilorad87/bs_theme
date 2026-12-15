<?php
/**
 * Rules of a followed cart: furthest checkout step, kind (cart or checkout), and the status after idle time, new
 * activity, an order or an emptied cart.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

/**
 * Pure functions, no WordPress. Statuses: active (being filled), abandoned (idle with products), recovered (order
 * after abandonment or a reminder), converted (order without either), lost (emptied after abandonment, or too old).
 */
final class Abandonment {

	public const ACTIVE    = 'active';
	public const ABANDONED = 'abandoned';
	public const RECOVERED = 'recovered';
	public const CONVERTED = 'converted';
	public const LOST      = 'lost';

	/** Statuses that never change again. */
	public const CLOSED = array( self::RECOVERED, self::CONVERTED );

	/** Checkout steps in order (the store's five, then a payment that left for a gateway). */
	public const STEPS = array(
		'summary'         => 1,
		'login'           => 2,
		'address'         => 3,
		'shipping'        => 4,
		'payment'         => 5,
		'payment_started' => 6,
	);

	/**
	 * The further of two steps; unknown steps count as none.
	 *
	 * @param string $current Step recorded so far ('' for none).
	 * @param string $reached Step just reached.
	 */
	public static function furthest( string $current, string $reached ): string {
		return ( self::STEPS[ $reached ] ?? 0 ) > ( self::STEPS[ $current ] ?? 0 ) ? $reached : $current;
	}

	/**
	 * Abandoned cart (no checkout step) or abandoned checkout.
	 *
	 * @param string $step Furthest step.
	 */
	public static function kind( string $step ): string {
		return isset( self::STEPS[ $step ] ) ? 'checkout' : 'cart';
	}

	/**
	 * Status after time passed without activity (the cron).
	 *
	 * @param array{status:string,products:int,date_activity:int} $row          Row (date_activity as Unix time).
	 * @param int                                                 $now          Unix time.
	 * @param int                                                 $idle_minutes Minutes without activity before a cart counts as abandoned.
	 * @param int                                                 $lost_days    Days after which a cart is given up.
	 */
	public static function after_idle( array $row, int $now, int $idle_minutes, int $lost_days ): string {
		$status = $row['status'];
		if ( in_array( $status, self::CLOSED, true ) || self::LOST === $status ) {
			return $status;
		}
		$idle = $now - (int) $row['date_activity'];
		if ( $idle >= $lost_days * 86400 ) {
			return self::LOST;
		}
		if ( self::ACTIVE === $status && (int) $row['products'] > 0 && $idle >= $idle_minutes * 60 ) {
			return self::ABANDONED;
		}

		return $status;
	}

	/**
	 * Status after the visitor changed the cart or reached a checkout step again.
	 *
	 * @param string $status Current status.
	 */
	public static function after_activity( string $status ): string {
		return in_array( $status, self::CLOSED, true ) ? $status : self::ACTIVE;
	}

	/**
	 * Status once the cart became an order.
	 *
	 * @param array{status:string,reminders:int,clicks:int} $row Row.
	 */
	public static function after_order( array $row ): string {
		return self::ABANDONED === $row['status'] || (int) $row['reminders'] > 0 || (int) $row['clicks'] > 0 ? self::RECOVERED : self::CONVERTED;
	}

	/**
	 * Status once the visitor removed every product: lost after abandonment, otherwise the row is forgotten.
	 *
	 * @param string $status Current status.
	 * @return string A status, or "forget" to delete the row.
	 */
	public static function after_empty( string $status ): string {
		if ( in_array( $status, self::CLOSED, true ) ) {
			return $status;
		}

		return self::ABANDONED === $status ? self::LOST : 'forget';
	}
}
