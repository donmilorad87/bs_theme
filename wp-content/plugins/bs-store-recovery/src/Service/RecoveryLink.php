<?php
/**
 * The signed, expiring link in every reminder: names the followed cart and the reminder (event) that was clicked.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

use BlazingSun\Store\Notify\Token;

/**
 * Pure: the key comes from the caller (NotificationFactory::secret() on a site). The link never logs anyone in.
 */
final class RecoveryLink {

	/** Query argument of the link. */
	public const ARG = 'bs_store_recover';

	/**
	 * Token for a cart and a reminder.
	 *
	 * @param int    $id_recovery_cart Followed cart.
	 * @param int    $id_event         Reminder event (0 for a link made in wp-admin).
	 * @param int    $expires          Unix time.
	 * @param string $key              Secret key.
	 */
	public static function token( int $id_recovery_cart, int $id_event, int $expires, string $key ): string {
		return Token::sign( array( 'r', (string) $id_recovery_cart, (string) $id_event ), $expires, $key );
	}

	/**
	 * Reads a token.
	 *
	 * @param string $token Token.
	 * @param int    $now   Unix time.
	 * @param string $key   Secret key.
	 * @return array{id_recovery_cart:int,id_event:int}|null
	 */
	public static function parse( string $token, int $now, string $key ): ?array {
		$parts = Token::verify( $token, $now, $key );
		if ( null === $parts || 3 !== count( $parts ) || 'r' !== $parts[0] || ! ctype_digit( $parts[1] ) || ! ctype_digit( $parts[2] ) || (int) $parts[1] <= 0 ) {
			return null;
		}

		return array(
			'id_recovery_cart' => (int) $parts[1],
			'id_event'         => (int) $parts[2],
		);
	}

	/**
	 * Where the link lands: the cart, or the checkout step the visitor left (a payment that left for a gateway
	 * lands on the payment step again).
	 *
	 * @param string $kind cart or checkout.
	 * @param string $step Furthest step.
	 * @return string cart, address, shipping or payment.
	 */
	public static function target( string $kind, string $step ): string {
		if ( 'checkout' !== $kind ) {
			return 'cart';
		}

		return match ( $step ) {
			'address', 'shipping', 'payment' => $step,
			'payment_started'                => 'payment',
			default                          => 'cart',
		};
	}
}
