<?php
/**
 * Pure rules of an exchange between two sellers: states, who may act, amounts, expiry, money.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\StoreMarketplace\Service\Balance;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Side A proposes (offers one of their products for one of B's), B answers. Each answer is accept, reject or a
 * counter-offer, which the other side answers in turn. Accepted: both products are held (stock −1 each); each side
 * gives the address they want to receive at and the payer pays the difference. Agreed: both send, both confirm
 * receipt; then completed. No WordPress calls and no database here.
 */
final class ExchangeRules {

	public const PROPOSED  = 'proposed';
	public const COUNTERED = 'countered';
	public const ACCEPTED  = 'accepted';
	public const AGREED    = 'agreed';
	public const COMPLETED = 'completed';
	public const REJECTED  = 'rejected';
	public const WITHDRAWN = 'withdrawn';
	public const EXPIRED   = 'expired';
	public const CANCELLED = 'cancelled';

	/** States in negotiation, holding stock, finished. */
	public const OPEN   = array( self::PROPOSED, self::COUNTERED );
	public const LIVE   = array( self::PROPOSED, self::COUNTERED, self::ACCEPTED, self::AGREED );
	public const FINAL  = array( self::COMPLETED, self::REJECTED, self::WITHDRAWN, self::EXPIRED, self::CANCELLED );
	public const STATES = array( self::PROPOSED, self::COUNTERED, self::ACCEPTED, self::AGREED, self::COMPLETED, self::REJECTED, self::WITHDRAWN, self::EXPIRED, self::CANCELLED );

	/** Sides. */
	public const A = 'a';
	public const B = 'b';

	/** Who pays the difference. */
	public const PAYER_A    = 'a';
	public const PAYER_B    = 'b';
	public const PAYER_NONE = 'none';
	public const PAYERS     = array( self::PAYER_A, self::PAYER_B, self::PAYER_NONE );

	/** Largest difference accepted. */
	public const MAX_AMOUNT = 1000000000.0;

	/** Action => [states it is allowed in, state after it (null: unchanged)]. */
	private const ACTIONS = array(
		'accept'   => array( self::OPEN, self::ACCEPTED ),
		'reject'   => array( self::OPEN, self::REJECTED ),
		'counter'  => array( self::OPEN, self::COUNTERED ),
		'withdraw' => array( self::OPEN, self::WITHDRAWN ),
		'address'  => array( array( self::ACCEPTED ), null ),
		'ship'     => array( array( self::AGREED ), null ),
		'receive'  => array( array( self::AGREED ), null ),
		'expire'   => array( array( self::PROPOSED, self::COUNTERED, self::ACCEPTED ), self::EXPIRED ),
		'cancel'   => array( self::LIVE, self::CANCELLED ),
		'complete' => array( array( self::AGREED ), self::COMPLETED ),
	);

	/** Answers that only the side who did not make the last offer may give. */
	private const ANSWERS = array( 'accept', 'reject', 'counter' );

	/**
	 * Whether a side may take an action now.
	 *
	 * @param string $state   Current state.
	 * @param string $side    Side acting (a | b).
	 * @param string $last_by Side who made the current offer.
	 * @param string $action  accept | reject | counter | withdraw | address | ship | receive.
	 */
	public static function may( string $state, string $side, string $last_by, string $action ): bool {
		if ( ! in_array( $side, array( self::A, self::B ), true ) || in_array( $action, array( 'expire', 'cancel', 'complete' ), true ) ) {
			return false;
		}
		$rule = self::ACTIONS[ $action ] ?? null;
		if ( null === $rule || ! in_array( $state, $rule[0], true ) ) {
			return false;
		}

		return ! in_array( $action, self::ANSWERS, true ) || $side !== $last_by;
	}

	/**
	 * Whether the shop's admin may cancel or complete now.
	 *
	 * @param string $state  Current state.
	 * @param string $action cancel | complete.
	 */
	public static function admin_may( string $state, string $action ): bool {
		return in_array( $action, array( 'cancel', 'complete' ), true ) && in_array( $state, self::ACTIONS[ $action ][0], true );
	}

	/**
	 * State after an action, null when the action is not allowed from this state.
	 *
	 * @param string $state  Current state.
	 * @param string $action Action.
	 */
	public static function next( string $state, string $action ): ?string {
		$rule = self::ACTIONS[ $action ] ?? null;

		return null !== $rule && in_array( $state, $rule[0], true ) ? ( $rule[1] ?? $state ) : null;
	}

	/**
	 * A difference typed by a person: [payer, amount], or null when not valid. Nothing to pay means nobody pays and
	 * nobody pays means no amount. Amount: digits with up to two decimals (comma or point).
	 *
	 * @param string $payer a | b | none.
	 * @param string $typed Amount typed.
	 * @return array{0:string,1:float}|null
	 */
	public static function offer( string $payer, string $typed ): ?array {
		if ( ! in_array( $payer, self::PAYERS, true ) ) {
			return null;
		}
		if ( self::PAYER_NONE === $payer ) {
			return array( self::PAYER_NONE, 0.0 );
		}
		$typed = str_replace( ',', '.', trim( $typed ) );
		if ( 1 !== preg_match( '/^\d{1,10}(\.\d{1,2})?$/', $typed ) || (float) $typed > self::MAX_AMOUNT ) {
			return null;
		}
		$amount = round( (float) $typed, 2 );

		return $amount > 0 ? array( $payer, $amount ) : array( self::PAYER_NONE, 0.0 );
	}

	/**
	 * Payer from what a side typed: me, them or none; '' when it is none of these.
	 *
	 * @param string $who  me | them | none.
	 * @param string $side Side typing.
	 */
	public static function payer_from( string $who, string $side ): string {
		return match ( $who ) {
			'me'    => $side,
			'them'  => self::other( $side ),
			'none'  => self::PAYER_NONE,
			default => '',
		};
	}

	/**
	 * The payer as a side reads it: me, them or none.
	 *
	 * @param string $payer Payer.
	 * @param string $side  Side reading.
	 */
	public static function payer_for( string $payer, string $side ): string {
		if ( self::PAYER_NONE === $payer ) {
			return 'none';
		}

		return $payer === $side ? 'me' : 'them';
	}

	/**
	 * Whether money changes hands.
	 *
	 * @param string $payer  Payer.
	 * @param float  $amount Difference.
	 */
	public static function needs_payment( string $payer, float $amount ): bool {
		return in_array( $payer, array( self::PAYER_A, self::PAYER_B ), true ) && $amount > 0;
	}

	/**
	 * Side who receives the difference ('' when nobody pays).
	 *
	 * @param string $payer Payer.
	 */
	public static function payee( string $payer ): string {
		return match ( $payer ) {
			self::PAYER_A => self::B,
			self::PAYER_B => self::A,
			default       => '',
		};
	}

	/**
	 * The other side.
	 *
	 * @param string $side Side.
	 */
	public static function other( string $side ): string {
		return self::A === $side ? self::B : self::A;
	}

	/**
	 * Whether an accepted exchange becomes agreed: both delivery addresses given and the difference paid when due.
	 *
	 * @param string $state     State.
	 * @param int    $address_a Address A receives at.
	 * @param int    $address_b Address B receives at.
	 * @param bool   $due       Whether a payment is due.
	 * @param bool   $paid      Whether it is paid.
	 */
	public static function ready( string $state, int $address_a, int $address_b, bool $due, bool $paid ): bool {
		return self::ACCEPTED === $state && $address_a > 0 && $address_b > 0 && ( ! $due || $paid );
	}

	/**
	 * Whether both sides confirmed they received the other's item.
	 *
	 * @param string $received_a When A confirmed ('' or zero date: not yet).
	 * @param string $received_b When B confirmed.
	 */
	public static function completed( string $received_a, string $received_b ): bool {
		return Balance::is_date( $received_a ) && Balance::is_date( $received_b );
	}

	/**
	 * Whether an exchange runs out now: not answered, or accepted and not paid or confirmed, by its date. An order
	 * waiting for its payment (bank wire) stops the clock: the shop resolves it.
	 *
	 * @param string $state    State.
	 * @param string $expires  Expiry date (site time).
	 * @param int    $id_order Order of the payment, 0 for none.
	 * @param string $now      Site time.
	 */
	public static function expires( string $state, string $expires, int $id_order, string $now ): bool {
		return in_array( $state, self::ACTIONS['expire'][0], true ) && 0 === $id_order && Balance::is_date( $expires ) && $expires <= $now;
	}

	/**
	 * Expiry date for an offer or acceptance made now.
	 *
	 * @param string $now  Site time (Y-m-d H:i:s).
	 * @param int    $days Days (setting BS_MP_EXCHANGE_DAYS), at least 1.
	 */
	public static function expiry( string $now, int $days ): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( $now . ' UTC' ) + max( 1, $days ) * 86400 );
	}

	/**
	 * Whether both products are held from sale in this state.
	 *
	 * @param string $state State.
	 */
	public static function holds_stock( string $state ): bool {
		return in_array( $state, array( self::ACCEPTED, self::AGREED ), true );
	}

	/**
	 * Commission rate of exchanges: the exchange setting, else the marketplace's default rate.
	 *
	 * @param string $exchange BS_MP_EXCHANGE_COMMISSION ('' = default).
	 * @param string $fallback BS_MP_COMMISSION.
	 */
	public static function rate( string $exchange, string $fallback ): float {
		return SellerRules::commission_rate( '', $exchange, $fallback );
	}

	/**
	 * What the platform keeps of a difference and what the payee earns.
	 *
	 * @param float $amount    Difference paid.
	 * @param float $rate      Commission rate in percent.
	 * @param int   $precision Decimals of the currency.
	 * @return array{commission:float,earning:float}
	 */
	public static function money( float $amount, float $rate, int $precision ): array {
		$commission = round( max( 0.0, $amount ) * max( 0.0, $rate ) / 100, $precision );

		return array(
			'commission' => $commission,
			'earning'    => round( max( 0.0, $amount - $commission ), $precision ),
		);
	}

	/**
	 * Side of a seller in an exchange, null when the seller is not a party.
	 *
	 * @param int $seller_a  Seller of side A.
	 * @param int $seller_b  Seller of side B.
	 * @param int $id_seller Seller asking.
	 */
	public static function side_of( int $seller_a, int $seller_b, int $id_seller ): ?string {
		if ( SellerRules::owns( $seller_a, $id_seller ) ) {
			return self::A;
		}

		return SellerRules::owns( $seller_b, $id_seller ) ? self::B : null;
	}

	/**
	 * Dashboard list an exchange belongs to for a side: incoming (waits for my answer), outgoing (waits for the other
	 * side), active (accepted or agreed), history (finished).
	 *
	 * @param string $state   State.
	 * @param string $side    Side looking.
	 * @param string $last_by Side who made the current offer.
	 */
	public static function list_of( string $state, string $side, string $last_by ): string {
		if ( in_array( $state, self::OPEN, true ) ) {
			return $side === $last_by ? 'outgoing' : 'incoming';
		}

		return self::holds_stock( $state ) ? 'active' : 'history';
	}

	/**
	 * States of a dashboard list.
	 *
	 * @param string $tab incoming | outgoing | active | history.
	 * @return string[]
	 */
	public static function states_of( string $tab ): array {
		return match ( $tab ) {
			'incoming', 'outgoing' => self::OPEN,
			'active'               => array( self::ACCEPTED, self::AGREED ),
			default                => self::FINAL,
		};
	}
}
