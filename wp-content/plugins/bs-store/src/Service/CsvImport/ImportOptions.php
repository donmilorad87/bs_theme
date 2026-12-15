<?php
/**
 * Choices of one CSV import that the importers need while reading a row.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

/**
 * Value object; the field separator and "delete all" are the runner's business, not the importers'.
 */
final class ImportOptions {

	/**
	 * Constructor.
	 *
	 * @param string $multiple_separator Separator inside one cell holding several values (categories, tags, image URLs).
	 * @param bool   $reference_key      Products: find an existing product by its reference instead of its id.
	 * @param bool   $force_ids          Give new rows the id from the file instead of the next free one.
	 */
	public function __construct(
		public readonly string $multiple_separator = ',',
		public readonly bool $reference_key = false,
		public readonly bool $force_ids = false
	) {}

	/**
	 * The values of a cell holding several, trimmed, empty ones left out.
	 *
	 * @param string $value Cell.
	 * @return string[]
	 */
	public function split( string $value ): array {
		$separator = '' === $this->multiple_separator ? ',' : $this->multiple_separator;

		return array_values( array_filter( array_map( 'trim', explode( $separator, $value ) ), static fn( string $item ): bool => '' !== $item ) );
	}
}
