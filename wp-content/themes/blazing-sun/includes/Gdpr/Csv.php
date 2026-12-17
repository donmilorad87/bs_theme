<?php
/**
 * Csv — CSV lines that spreadsheets cannot run as formulas: a value starting
 * with = + - @ tab or carriage return gets a leading apostrophe (OWASP).
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class Csv {

	public static function cell( mixed $value ): string {
		$text = is_scalar( $value ) ? (string) $value : '';
		if ( '' !== $text && false !== strpbrk( $text[0], "=+-@\t\r" ) ) {
			$text = "'" . $text;
		}

		return '"' . str_replace( '"', '""', $text ) . '"';
	}

	/**
	 * @param array<int,mixed> $values One row.
	 */
	public static function line( array $values ): string {
		return implode( ',', array_map( array( self::class, 'cell' ), $values ) ) . "\r\n";
	}

	/** Starts a CSV download (UTF-8 with BOM, so spreadsheets read accents). */
	public static function headers( string $name ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- byte order mark of a CSV download.
	}
}
