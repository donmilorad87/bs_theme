<?php
/**
 * Reads a CSV file in chunks.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

/**
 * fgetcsv() on a file handle, resumable from a byte offset so a large file is read over several requests.
 * Cells come back as UTF-8 (a file saved by Excel in Windows-1252 is converted); a UTF-8 byte-order mark is dropped.
 */
final class CsvReader {

	/** Longest record read in one piece; a longer one is cut by fgetcsv(). */
	public const MAX_LINE_BYTES = 1048576;

	private const BOM = "\xEF\xBB\xBF";

	/**
	 * Whether a file looks like text: not empty and no NUL byte in its first 8 KB.
	 *
	 * @param string $path File.
	 */
	public static function looks_like_text( string $path ): bool {
		$handle = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading an uploaded file line by line.
		if ( false === $handle ) {
			return false;
		}
		$start = (string) fread( $handle, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see above.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.

		return '' !== $start && ! str_contains( $start, "\0" );
	}

	/**
	 * Up to $limit records from a byte offset. A blank line comes back as an empty array, so the caller can count lines.
	 *
	 * @param string $path      File.
	 * @param string $separator Field separator (one character).
	 * @param int    $offset    Byte offset to start at (0, or the offset returned by the previous call).
	 * @param int    $limit     Most records to read.
	 * @return array{rows:array<int,array<int,string>>,offset:int,eof:bool}
	 */
	public static function read( string $path, string $separator, int $offset, int $limit ): array {
		$handle = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading an uploaded file line by line.
		if ( false === $handle ) {
			return array(
				'rows'   => array(),
				'offset' => $offset,
				'eof'    => true,
			);
		}
		if ( 0 === $offset && self::BOM !== fread( $handle, 3 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see above.
			rewind( $handle );
		} elseif ( $offset > 0 ) {
			fseek( $handle, $offset );
		}
		$rows = array();
		for ( $count = 0; $count < $limit; $count++ ) {
			$record = fgetcsv( $handle, self::MAX_LINE_BYTES, '' === $separator ? ';' : $separator[0], '"', '' );
			if ( false === $record ) {
				break;
			}
			$rows[] = self::clean( $record );
		}
		$result = array(
			'rows'   => $rows,
			'offset' => (int) ftell( $handle ),
			'eof'    => feof( $handle ) || false === fgetc( $handle ),
		);
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.

		return $result;
	}

	/**
	 * Cells as UTF-8 strings; a record with nothing but empty cells is an empty array.
	 *
	 * @param array<int,string|null> $record Record from fgetcsv().
	 * @return array<int,string>
	 */
	private static function clean( array $record ): array {
		$cells = array();
		foreach ( $record as $cell ) {
			$cell    = (string) $cell;
			$cells[] = mb_check_encoding( $cell, 'UTF-8' ) ? $cell : (string) mb_convert_encoding( $cell, 'UTF-8', 'Windows-1252' );
		}

		return '' === trim( implode( '', $cells ) ) ? array() : $cells;
	}
}
