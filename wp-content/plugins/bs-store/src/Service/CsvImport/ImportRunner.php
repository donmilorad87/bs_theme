<?php
/**
 * Runs a CSV import one chunk at a time.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StockService;
use wpdb;

/**
 * The state of an import is a plain array (kept by the admin page between requests): file, separators, mapping,
 * lines to skip, byte offset, line number, counters and errors. run_chunk() takes it and returns it moved on.
 */
final class ImportRunner {

	/** Lines per request, small enough for shared hosting. */
	public const CHUNK = 200;

	/** Most line errors kept for the report. */
	public const MAX_ERRORS = 500;

	/**
	 * Constructor.
	 *
	 * @param ImporterInterface $importer Importer of the chosen entity.
	 */
	public function __construct( private readonly ImporterInterface $importer ) {}

	/**
	 * What can be imported: entity => label.
	 *
	 * @return array<string,string>
	 */
	public static function entities(): array {
		return array(
			'categories'    => __( 'Categories', 'bs-store' ),
			'products'      => __( 'Products', 'bs-store' ),
			'combinations'  => __( 'Combinations', 'bs-store' ),
			'customers'     => __( 'Customers', 'bs-store' ),
			'addresses'     => __( 'Addresses', 'bs-store' ),
			'manufacturers' => __( 'Manufacturers', 'bs-store' ),
			'suppliers'     => __( 'Suppliers', 'bs-store' ),
		);
	}

	/**
	 * The importer of an entity, null for an unknown one.
	 *
	 * @param string             $entity Entity key.
	 * @param wpdb               $db     WordPress database object.
	 * @param StockService|null  $stock  Quantities (products, combinations).
	 * @param Configuration|null $config Store settings (tax rates, default customer group).
	 */
	public static function importer( string $entity, wpdb $db, ?StockService $stock, ?Configuration $config = null ): ?ImporterInterface {
		return match ( $entity ) {
			'categories'    => new CategoryImporter(),
			'products'      => new ProductImporter( $db, $stock, $config ),
			'combinations'  => new CombinationImporter( $db, $stock ),
			'customers'     => new CustomerImporter( $db, $config ),
			'addresses'     => new AddressImporter( $db ),
			'manufacturers' => new ManufacturerImporter(),
			'suppliers'     => new SupplierImporter(),
			default         => null,
		};
	}

	/**
	 * State of an import that has not started.
	 *
	 * @param string            $file      CSV file.
	 * @param string            $separator Field separator.
	 * @param string            $multiple  Multiple-value separator.
	 * @param array<int,string> $mapping   Mapping.
	 * @param int               $skip      Lines to skip at the top (the header).
	 * @return array<string,mixed>
	 */
	public static function initial_state( string $file, string $separator, string $multiple, array $mapping, int $skip ): array {
		return array(
			'file'          => $file,
			'separator'     => $separator,
			'multiple'      => $multiple,
			'mapping'       => $mapping,
			'skip'          => max( 0, $skip ),
			'reference_key' => false,
			'force_ids'     => false,
			'offset'        => 0,
			'line'          => 0,
			'created'       => 0,
			'updated'       => 0,
			'skipped'       => 0,
			'errors'        => array(),
			'done'          => false,
		);
	}

	/**
	 * Imports the next lines.
	 *
	 * @param array<string,mixed> $state State.
	 * @param int                 $limit Lines to read.
	 * @return array<string,mixed> State after the chunk; 'done' is true at the end of the file.
	 */
	public function run_chunk( array $state, int $limit = self::CHUNK ): array {
		$chunk   = CsvReader::read( (string) $state['file'], (string) $state['separator'], (int) $state['offset'], $limit );
		$options = new ImportOptions( (string) $state['multiple'], ! empty( $state['reference_key'] ), ! empty( $state['force_ids'] ) );
		$columns = $this->importer->columns();
		foreach ( $chunk['rows'] as $cells ) {
			$line = ++$state['line'];
			if ( $line <= $state['skip'] || array() === $cells ) {
				continue;
			}
			$row     = ColumnMapper::combine( $cells, (array) $state['mapping'] );
			$missing = array_filter( array_keys( $columns ), static fn( string $key ): bool => ! empty( $columns[ $key ]['required'] ) && '' === ( $row[ $key ] ?? '' ) );
			$result  = array() === $missing
				? $this->importer->import_row( $row, $options )
				/* translators: %s: column names. */
				: RowResult::skipped( array( sprintf( __( 'Required value missing: %s.', 'bs-store' ), implode( ', ', array_map( static fn( string $key ): string => $columns[ $key ]['label'], $missing ) ) ) ) );
			++$state[ $result->status ];
			foreach ( $result->errors as $error ) {
				if ( count( $state['errors'] ) < self::MAX_ERRORS ) {
					$state['errors'][] = array( $line, $error );
				}
			}
		}
		$state['offset'] = $chunk['offset'];
		$state['done']   = $chunk['eof'];

		return $state;
	}

	/**
	 * A sample file: the header row of every column and one example line.
	 *
	 * @param ImporterInterface $importer  Importer.
	 * @param string            $separator Field separator.
	 */
	public static function sample( ImporterInterface $importer, string $separator ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory buffer for fputcsv().
		if ( false === $handle ) {
			return '';
		}
		$columns = $importer->columns();
		fputcsv( $handle, array_column( $columns, 'label' ), $separator, '"', '' );
		fputcsv( $handle, array_column( $columns, 'example' ), $separator, '"', '' );
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.

		return $csv;
	}
}
