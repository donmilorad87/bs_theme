<?php
/**
 * ThemeModReader — typed adapter over `get_theme_mod()`.
 *
 * Exists so CssFragmentBuilder implementations can ask for strictly-typed
 * values (string/bool/int) without sprinkling ad-hoc casts at each call
 * site, and so tests can substitute a pure-PHP reader to exercise the
 * builders without touching WordPress state.
 *
 * @package BlazingSun\Css
 */

declare(strict_types=1);

namespace BlazingSun\Css;

final class ThemeModReader {

	/**
	 * Raw passthrough — use for cases that genuinely want the WP-returned
	 * value (arrays, mixed shapes) before branding.
	 */
	public function raw( string $name, mixed $default_value = null ): mixed {
		return get_theme_mod( $name, $default_value );
	}

	public function string( string $name, string $default_value ): string {
		$value = get_theme_mod( $name, $default_value );
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		return $default_value;
	}

	/**
	 * Accepts the usual WP customizer boolean-ish forms:
	 * true / 1 / '1' / 'true' / 'yes' / 'on' → true
	 * false / 0 / '0' / '' / 'no' / 'off' / 'false' → false
	 * Anything else falls back to the default.
	 */
	public function bool( string $name, bool $default_value ): bool {
		$value = get_theme_mod( $name, $default_value );
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return 0 !== $value;
		}
		if ( is_string( $value ) ) {
			$normalised = strtolower( trim( $value ) );
			if ( in_array( $normalised, array( '1', 'true', 'yes', 'on' ), true ) ) {
				return true;
			}
			if ( in_array( $normalised, array( '0', '', 'false', 'no', 'off' ), true ) ) {
				return false;
			}
		}
		return $default_value;
	}

	public function int( string $name, int $default_value ): int {
		$value = get_theme_mod( $name, $default_value );
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && is_numeric( $value ) ) {
			return (int) $value;
		}
		if ( is_float( $value ) ) {
			return (int) $value;
		}
		return $default_value;
	}
}
