<?php
/**
 * Pure arithmetic of a seller's balance.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * Pending: earnings not settled yet (the order has not reached the settle status, or the waiting days are not over).
 * Available: settled earnings less what was paid out. Paid: every payout. Cancelled parts never count.
 */
final class Balance {

	/**
	 * A seller's balance.
	 *
	 * @param array<int,array{earning:float|string,status:string,date_settle:string|null}> $parts Seller's order parts.
	 * @param float                                                                           $paid  Sum of the payouts.
	 * @param string                                                                          $now   Current site time (Y-m-d H:i:s).
	 * @return array{pending:float,available:float,paid:float,earned:float}
	 */
	public static function compute( array $parts, float $paid, string $now ): array {
		$pending = 0.0;
		$settled = 0.0;
		foreach ( $parts as $part ) {
			if ( 'cancelled' === $part['status'] ) {
				continue;
			}
			$date = (string) ( $part['date_settle'] ?? '' );
			if ( self::is_date( $date ) && $date <= $now ) {
				$settled += (float) $part['earning'];
			} else {
				$pending += (float) $part['earning'];
			}
		}

		return array(
			'pending'   => round( $pending, 2 ),
			'available' => round( $settled - $paid, 2 ),
			'paid'      => round( $paid, 2 ),
			'earned'    => round( $pending + $settled, 2 ),
		);
	}

	/**
	 * Whether a payout of this amount may be recorded: more than 0 and not more than the available balance.
	 *
	 * @param float $amount    Payout.
	 * @param float $available Available balance.
	 */
	public static function payout_allowed( float $amount, float $available ): bool {
		return $amount > 0 && round( $amount, 2 ) <= round( $available, 2 );
	}

	/**
	 * When an earning becomes available: the moment the settle status was reached plus the waiting days.
	 *
	 * @param string $reached Site time the status was reached (Y-m-d H:i:s).
	 * @param int    $days    Waiting days (setting BS_MP_SETTLE_DAYS).
	 */
	public static function settle_date( string $reached, int $days ): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( $reached . ' UTC' ) + max( 0, $days ) * 86400 );
	}

	/**
	 * Whether a database date is set (not empty, not the zero date).
	 *
	 * @param string $date Date.
	 */
	public static function is_date( string $date ): bool {
		return 1 === preg_match( '/^[1-9]\d{3}-\d{2}-\d{2}/', $date );
	}
}
