<?php
/**
 * Iso2Code — branded two-letter language code (e.g. "en", "sr").
 *
 * @package BlazingSun\ValueObjects
 */

declare(strict_types=1);

namespace BlazingSun\ValueObjects;

use InvalidArgumentException;

final class Iso2Code {

	public function __construct( public readonly string $value ) {
		if ( '' === $value ) {
			throw new InvalidArgumentException( 'Iso2 code must not be empty' );
		}
		if ( ! preg_match( '/^[a-z]{2,3}$/', $value ) ) {
			throw new InvalidArgumentException( 'Iso2 code must be 2-3 lowercase letters: ' . esc_html( $value ) );
		}
	}

	public function __toString(): string {
		return $this->value;
	}

	public function equals( self $other ): bool {
		return $this->value === $other->value;
	}

	/** Returns null if the input is invalid (no exception). */
	public static function try_from( ?string $raw ): ?self {
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		$cleaned = strtolower( trim( $raw ) );
		if ( ! preg_match( '/^[a-z]{2,3}$/', $cleaned ) ) {
			return null;
		}
		return new self( $cleaned );
	}
}
