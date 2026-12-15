<?php
/**
 * Pure rules of the marketplace: seller states, product visibility, commission rates, shop addresses, ownership.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * No WordPress calls and no database here, so every rule is unit-tested.
 */
final class SellerRules {

	public const PENDING   = 'pending';
	public const ACTIVE    = 'active';
	public const SUSPENDED = 'suspended';
	public const REJECTED  = 'rejected';
	public const STATUSES  = array( self::PENDING, self::ACTIVE, self::SUSPENDED, self::REJECTED );

	/** Moderation of a seller's product. */
	public const APPROVED         = 'approved';
	public const PENDING_REVIEW   = 'pending';
	public const REJECTED_PRODUCT = 'rejected';
	public const MODERATION       = array( self::APPROVED, self::PENDING_REVIEW, self::REJECTED_PRODUCT );

	public const PAYOUT_BANK   = 'bank';
	public const PAYOUT_PAYPAL = 'paypal';

	/** Action => [from status, to status]. */
	public const TRANSITIONS = array(
		'approve'   => array( self::PENDING, self::ACTIVE ),
		'reject'    => array( self::PENDING, self::REJECTED ),
		'suspend'   => array( self::ACTIVE, self::SUSPENDED ),
		'reinstate' => array( self::SUSPENDED, self::ACTIVE ),
		'reapply'   => array( self::REJECTED, self::PENDING ),
	);

	/** Paths of the seller dashboard below /<store>/seller/; no shop may take them as its address. */
	public const RESERVED = array( 'apply', 'dashboard', 'products', 'product', 'orders', 'order', 'payouts', 'profile', 'seller', 'sellers', 'shop', 'new', 'exchanges', 'exchange', 'checkout' );

	/**
	 * Status after an action, or null when the action is not allowed from this status.
	 *
	 * @param string $from   Current status.
	 * @param string $action approve | reject | suspend | reinstate | reapply.
	 */
	public static function transition( string $from, string $action ): ?string {
		$move = self::TRANSITIONS[ $action ] ?? null;

		return null !== $move && $move[0] === $from ? $move[1] : null;
	}

	/**
	 * Actions allowed from a status.
	 *
	 * @param string $from Current status.
	 * @return string[]
	 */
	public static function actions( string $from ): array {
		return array_keys( array_filter( self::TRANSITIONS, static fn( array $move ): bool => $move[0] === $from ) );
	}

	/**
	 * Status of a new seller.
	 *
	 * @param bool $auto_approve Setting "approve new sellers automatically".
	 */
	public static function first_status( bool $auto_approve ): string {
		return $auto_approve ? self::ACTIVE : self::PENDING;
	}

	/**
	 * Moderation status of a new product.
	 *
	 * @param bool $moderation Setting "check sellers' products before they go live".
	 */
	public static function first_moderation( bool $moderation ): string {
		return $moderation ? self::PENDING_REVIEW : self::APPROVED;
	}

	/**
	 * Whether a seller's product is shown and sold: seller active, product approved, seller's own switch on.
	 *
	 * @param string $seller_status Seller status.
	 * @param string $moderation    Product moderation status.
	 * @param bool   $seller_active Seller's on/off switch of the product.
	 */
	public static function product_live( string $seller_status, string $moderation, bool $seller_active ): bool {
		return self::ACTIVE === $seller_status && self::APPROVED === $moderation && $seller_active;
	}

	/**
	 * A commission percentage typed by a person (0 to 100, comma or point), or null when empty or not valid.
	 *
	 * @param string $typed Typed value.
	 */
	public static function rate( string $typed ): ?float {
		$typed = str_replace( ',', '.', trim( $typed ) );
		if ( 1 !== preg_match( '/^\d{1,3}(\.\d{1,3})?$/', $typed ) ) {
			return null;
		}
		$rate = (float) $typed;

		return $rate <= 100.0 ? $rate : null;
	}

	/**
	 * Rate of a sale: the seller's own rate, else the category's, else the default (0 when that is broken too).
	 *
	 * @param string $seller   Seller override ('' = none).
	 * @param string $category Rate of the product's default category ('' = none).
	 * @param string $fallback Default rate (setting BS_MP_COMMISSION).
	 */
	public static function commission_rate( string $seller, string $category, string $fallback ): float {
		return self::rate( $seller ) ?? self::rate( $category ) ?? self::rate( $fallback ) ?? 0.0;
	}

	/**
	 * Shop address made from its name (latin letters, digits, dashes); '' when nothing usable is left.
	 *
	 * @param string $name Shop name.
	 */
	public static function slug( string $name ): string {
		$text = function_exists( 'remove_accents' ) ? remove_accents( $name ) : $name;

		return mb_substr( trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $text ) ), '-' ), 0, 64 );
	}

	/**
	 * Whether a shop address may be used: 3 to 64 lower-case latin letters, digits and dashes, not a dashboard path.
	 *
	 * @param string $slug Address.
	 */
	public static function slug_allowed( string $slug ): bool {
		return 1 === preg_match( '/^[a-z0-9](?:[a-z0-9-]{1,62})[a-z0-9]$/', $slug ) && ! in_array( $slug, self::RESERVED, true );
	}

	/**
	 * Whether a seller owns an object whose owner is $owner (null = the shop's own, owned by no seller).
	 *
	 * @param int|null $owner     Owner seller id of the object.
	 * @param int      $id_seller Seller asking.
	 */
	public static function owns( ?int $owner, int $id_seller ): bool {
		return null !== $owner && $id_seller > 0 && $owner === $id_seller;
	}
}
