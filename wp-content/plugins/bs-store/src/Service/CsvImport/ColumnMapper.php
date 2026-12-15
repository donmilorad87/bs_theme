<?php
/**
 * Which column of the file goes into which field of the importer.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

/**
 * A mapping is a list: file column index => importer column key, '' for "skip this column".
 */
final class ColumnMapper {

	/**
	 * Header text reduced for comparison: lower case, without "(…)", "*", "#" and anything but letters and digits.
	 *
	 * @param string $text Header cell, column key or label.
	 */
	public static function normalise( string $text ): string {
		$text = (string) preg_replace( '/\([^)]*\)/u', '', mb_strtolower( $text ) );

		return (string) preg_replace( '/[^\pL\pN]+/u', '', $text );
	}

	/**
	 * Guesses the mapping from a header row by column key, label and aliases. Each importer column is used once.
	 *
	 * @param array<int,string>                $header  Header row.
	 * @param array<string,array<string,mixed>> $columns Importer columns.
	 * @return array<int,string>
	 */
	public static function auto_map( array $header, array $columns ): array {
		$names = array();
		foreach ( $columns as $key => $column ) {
			foreach ( array_merge( array( $key, (string) $column['label'] ), (array) ( $column['aliases'] ?? array() ) ) as $name ) {
				$names[ self::normalise( (string) $name ) ] ??= $key;
			}
		}
		$mapping = array();
		$used    = array();
		foreach ( array_values( $header ) as $index => $cell ) {
			$key               = $names[ self::normalise( (string) $cell ) ] ?? '';
			$mapping[ $index ] = '' === $key || isset( $used[ $key ] ) ? '' : $key;
			$used[ $key ]      = true;
		}

		return $mapping;
	}

	/**
	 * Required importer columns the mapping does not use.
	 *
	 * @param array<int,string>                 $mapping Mapping.
	 * @param array<string,array<string,mixed>> $columns Importer columns.
	 * @return string[] Column keys.
	 */
	public static function missing_required( array $mapping, array $columns ): array {
		$missing = array();
		foreach ( $columns as $key => $column ) {
			if ( ! empty( $column['required'] ) && ! in_array( $key, $mapping, true ) ) {
				$missing[] = (string) $key;
			}
		}

		return $missing;
	}

	/**
	 * A posted mapping cut to the file's column count, every value an importer column used once, else ''.
	 *
	 * @param array<int|string,mixed>           $posted  Posted selects, keyed by column index.
	 * @param array<string,array<string,mixed>> $columns Importer columns.
	 * @param int                               $count   Columns in the file.
	 * @return array<int,string>
	 */
	public static function clean_mapping( array $posted, array $columns, int $count ): array {
		$mapping = array();
		for ( $index = 0; $index < $count; $index++ ) {
			$key               = is_string( $posted[ $index ] ?? null ) ? $posted[ $index ] : '';
			$mapping[ $index ] = isset( $columns[ $key ] ) && ! in_array( $key, $mapping, true ) ? $key : '';
		}

		return $mapping;
	}

	/**
	 * One record as importer column => trimmed cell; skipped columns left out.
	 *
	 * @param array<int,string> $cells   Record.
	 * @param array<int,string> $mapping Mapping.
	 * @return array<string,string>
	 */
	public static function combine( array $cells, array $mapping ): array {
		$row = array();
		foreach ( $mapping as $index => $key ) {
			if ( '' !== $key && isset( $cells[ $index ] ) ) {
				$row[ $key ] = trim( $cells[ $index ] );
			}
		}

		return $row;
	}
}
