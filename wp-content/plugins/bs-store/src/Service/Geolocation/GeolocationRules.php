<?php
/**
 * What a visitor may do in the store, from their country and the Geolocation settings
 * (thirty bees FrontController::geolocationManagement() and isInWhitelistForGeolocation()).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * Order of the checks: a local address is never limited, a whitelisted address is never limited, a private network
 * address follows BS_GEOLOCATION_PRIVATE, a visitor from an allowed country may do everything, a visitor from another
 * country gets BS_GEOLOCATION_BEHAVIOR, and a visitor whose country is not known gets BS_GEOLOCATION_NA_BEHAVIOR.
 */
final class GeolocationRules {

	/** Every store feature. */
	public const FULL = 'full';

	/** Catalogue visible, no cart or order. */
	public const NO_ORDER = 'no_order';

	/** "Not available in your country" page instead of the store. */
	public const NO_CATALOG = 'no_catalog';

	/** Setting values, as thirty bees stores them (_PS_GEOLOCATION_NO_CATALOG_ = 0, _PS_GEOLOCATION_NO_ORDER_ = 1, -1 = all). */
	public const BEHAVIOR_ALL        = -1;
	public const BEHAVIOR_NO_CATALOG = 0;
	public const BEHAVIOR_NO_ORDER   = 1;

	/**
	 * BS_GEOLOCATION_PRIVATE (a Blazing Sun addition): a private network address is treated as "country cannot be
	 * found" (thirty bees), is not limited, or gets the country of the network's public address.
	 */
	public const PRIVATE_UNKNOWN = 'unknown';
	public const PRIVATE_SKIP    = 'skip';
	public const PRIVATE_PUBLIC  = 'public';

	/**
	 * Allowed ISO codes, upper case, as keys.
	 *
	 * @var array<string,true>
	 */
	private array $allowed;

	/**
	 * Constructor.
	 *
	 * @param string[] $allowed     ISO codes of the countries from which the store may be used.
	 * @param int      $behavior    BEHAVIOR_* for visitors from other countries.
	 * @param int      $na_behavior BEHAVIOR_* for visitors whose country is not known.
	 * @param string[] $whitelist   Valid IpAddress entries that are never limited.
	 * @param string   $private_mode PRIVATE_* for private network addresses.
	 * @param \Closure|null $public_country Returns the country of the network's public address (?string); called only
	 *                                      for a private address with PRIVATE_PUBLIC, because it may ask an outside service.
	 */
	public function __construct(
		array $allowed,
		private readonly int $behavior,
		private readonly int $na_behavior,
		private readonly array $whitelist,
		private readonly string $private_mode = self::PRIVATE_UNKNOWN,
		private readonly ?\Closure $public_country = null
	) {
		$this->allowed = array_fill_keys( array_map( static fn( string $iso ): string => strtoupper( trim( $iso ) ), $allowed ), true );
	}

	/**
	 * Builds the rules from the stored settings.
	 *
	 * @param string|null $allowed     BS_ALLOWED_COUNTRIES (ISO codes, comma-separated).
	 * @param string|null $behavior    BS_GEOLOCATION_BEHAVIOR.
	 * @param string|null $na_behavior BS_GEOLOCATION_NA_BEHAVIOR.
	 * @param string|null $whitelist   BS_GEOLOCATION_WHITELIST (entries separated by commas or lines).
	 * @param string|null $private_mode BS_GEOLOCATION_PRIVATE.
	 * @param \Closure|null $public_country See the constructor.
	 */
	public static function from_settings( ?string $allowed, ?string $behavior, ?string $na_behavior, ?string $whitelist, ?string $private_mode = null, ?\Closure $public_country = null ): self {
		return new self(
			array_values( array_filter( array_map( 'trim', explode( ',', (string) $allowed ) ) ) ),
			(int) ( $behavior ?? self::BEHAVIOR_NO_CATALOG ),
			(int) ( $na_behavior ?? self::BEHAVIOR_ALL ),
			IpAddress::parse_list( (string) $whitelist )['valid'],
			self::private_mode( $private_mode ),
			$public_country
		);
	}

	/**
	 * A BS_GEOLOCATION_PRIVATE value, PRIVATE_UNKNOWN when it is not one of the three.
	 *
	 * @param string|null $value Stored or posted value.
	 */
	public static function private_mode( ?string $value ): string {
		return in_array( $value, array( self::PRIVATE_SKIP, self::PRIVATE_PUBLIC ), true ) ? (string) $value : self::PRIVATE_UNKNOWN;
	}

	/**
	 * FULL, NO_ORDER or NO_CATALOG for a visitor.
	 *
	 * @param string      $ip      Visitor address.
	 * @param string|null $country ISO code found for the address, null when not known.
	 */
	public function decide( string $ip, ?string $country ): string {
		// Only the server itself (loopback, WordPress' own requests; no address at all on the command line) and whitelisted
		// addresses are always exempt. A private network address — a visitor on the same network, or a local copy — has
		// no country: by default it gets the "country cannot be found" behaviour, as in thirty bees.
		$kind = IpAddress::kind( $ip );
		if ( in_array( $kind, array( 'loopback', 'invalid' ), true ) || $this->whitelisted( $ip ) ) {
			return self::FULL;
		}
		if ( 'private' === $kind && self::PRIVATE_SKIP === $this->private_mode ) {
			return self::FULL;
		}
		if ( 'private' === $kind && null === $country && self::PRIVATE_PUBLIC === $this->private_mode && null !== $this->public_country ) {
			$country = ( $this->public_country )();
		}
		if ( null === $country ) {
			return self::outcome( $this->na_behavior );
		}

		return $this->allows( $country ) ? self::FULL : self::outcome( $this->behavior );
	}

	/**
	 * Whether a country is in the allowed list.
	 *
	 * @param string $country ISO code.
	 */
	public function allows( string $country ): bool {
		return isset( $this->allowed[ strtoupper( $country ) ] );
	}

	/**
	 * Whether the address is on the whitelist.
	 *
	 * @param string $ip Address.
	 */
	private function whitelisted( string $ip ): bool {
		foreach ( $this->whitelist as $entry ) {
			if ( IpAddress::matches( $ip, $entry ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Outcome of a behaviour setting; an unknown value limits nothing.
	 *
	 * @param int $behavior BEHAVIOR_*.
	 */
	private static function outcome( int $behavior ): string {
		return match ( $behavior ) {
			self::BEHAVIOR_NO_CATALOG => self::NO_CATALOG,
			self::BEHAVIOR_NO_ORDER   => self::NO_ORDER,
			default                   => self::FULL,
		};
	}
}
