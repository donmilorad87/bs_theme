<?php
/**
 * Url — validated absolute or relative URL string.
 *
 * @package BlazingSun\ValueObjects
 */

declare(strict_types=1);

namespace BlazingSun\ValueObjects;

use InvalidArgumentException;

final class Url {

	public function __construct( public readonly string $value ) {
		if ( '' === $value ) {
			throw new InvalidArgumentException( 'Url must not be empty' );
		}
		if ( false === filter_var( $value, FILTER_VALIDATE_URL ) ) {
			throw new InvalidArgumentException( 'Invalid URL: ' . esc_html( $value ) );
		}
	}

	public function __toString(): string {
		return $this->value;
	}

	public function host(): string {
		$host = wp_parse_url( $this->value, PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	public function path(): string {
		$path = wp_parse_url( $this->value, PHP_URL_PATH );
		return is_string( $path ) ? $path : '';
	}

	public static function try_from( ?string $raw ): ?self {
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		if ( false === filter_var( $raw, FILTER_VALIDATE_URL ) ) {
			return null;
		}
		return new self( $raw );
	}
}
