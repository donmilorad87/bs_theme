<?php
/**
 * UserId — branded positive integer for user IDs.
 *
 * @package BlazingSun\ValueObjects
 */

declare(strict_types=1);

namespace BlazingSun\ValueObjects;

use InvalidArgumentException;

final class UserId {

	public function __construct( public readonly int $value ) {
		if ( $value <= 0 ) {
			throw new InvalidArgumentException( 'UserId must be a positive integer' );
		}
	}

	public function __toString(): string {
		return (string) $this->value;
	}

	public function equals( self $other ): bool {
		return $this->value === $other->value;
	}

	public static function try_from( int|string|null $raw ): ?self {
		if ( null === $raw ) {
			return null;
		}
		$int = (int) $raw;
		return $int > 0 ? new self( $int ) : null;
	}
}
