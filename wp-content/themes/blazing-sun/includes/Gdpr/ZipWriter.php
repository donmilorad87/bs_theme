<?php
/**
 * ZipWriter — a ZIP archive of a few text files, without compression
 * ("stored"), so it needs no zip extension. Enough for data exports.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class ZipWriter {

	/**
	 * @param array<string,string> $files File name => contents.
	 * @return string The archive bytes.
	 */
	public static function build( array $files ): string {
		$data    = '';
		$central = '';
		// MS-DOS date/time fields, fixed: exports carry their date inside.
		$time = 0;
		$date = ( ( 2026 - 1980 ) << 9 ) | ( 1 << 5 ) | 1;

		foreach ( $files as $name => $contents ) {
			$crc    = crc32( $contents );
			$size   = strlen( $contents );
			$offset = strlen( $data );
			// Version 2.0, flag bit 11 = UTF-8 names, method 0 = stored.
			$fields = pack( 'vvvvvVVVvv', 20, 0x0800, 0, $time, $date, $crc, $size, $size, strlen( $name ), 0 );

			$data    .= "PK\x03\x04" . $fields . $name . $contents;
			$central .= "PK\x01\x02" . pack( 'v', 20 ) . $fields . pack( 'vvvVV', 0, 0, 0, 0, $offset ) . $name;
		}

		return $data . $central . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, count( $files ), count( $files ), strlen( $central ), strlen( $data ), 0 );
	}
}
