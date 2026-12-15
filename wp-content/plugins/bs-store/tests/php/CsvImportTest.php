<?php
/**
 * Tests for the CSV import: the reader, header auto-mapping, value splitting, the runner and each importer's row mapping.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CsvImport\AddressImporter;
use BlazingSun\Store\Service\CsvImport\CategoryImporter;
use BlazingSun\Store\Service\CsvImport\ColumnMapper;
use BlazingSun\Store\Service\CsvImport\CombinationImporter;
use BlazingSun\Store\Service\CsvImport\CsvReader;
use BlazingSun\Store\Service\CsvImport\CustomerImporter;
use BlazingSun\Store\Service\CsvImport\ImporterInterface;
use BlazingSun\Store\Service\CsvImport\ImportOptions;
use BlazingSun\Store\Service\CsvImport\ImportRunner;
use BlazingSun\Store\Service\CsvImport\Lookup;
use BlazingSun\Store\Service\CsvImport\ManufacturerImporter;
use BlazingSun\Store\Service\CsvImport\ProductImporter;
use BlazingSun\Store\Service\CsvImport\RowResult;
use BlazingSun\Store\Service\CsvImport\SupplierImporter;
use PHPUnit\Framework\TestCase;
use wpdb;

final class CsvImportTest extends TestCase {

	/** @var string[] */
	private array $files = array();

	protected function setUp(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = new wpdb();
	}

	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			unlink( $file );
		}
	}

	private function file( string $content ): string {
		$path          = (string) tempnam( sys_get_temp_dir(), 'bscsv' );
		$this->files[] = $path;
		file_put_contents( $path, $content );

		return $path;
	}

	// CSV reader.

	public function testReadsSemicolonFileWithQuotesAndBom(): void {
		$path   = $this->file( "\xEF\xBB\xBFName;Price\n\"Shoe; red\";12,5\n\"Say \"\"hi\"\"\";3\n" );
		$result = CsvReader::read( $path, ';', 0, 10 );
		$this->assertSame( array( array( 'Name', 'Price' ), array( 'Shoe; red', '12,5' ), array( 'Say "hi"', '3' ) ), $result['rows'] );
		$this->assertTrue( $result['eof'] );
	}

	public function testReadsCommaSeparatedAndMultilineCells(): void {
		$path = $this->file( "a,b\n\"line one\nline two\",x\n" );
		$this->assertSame( array( array( 'a', 'b' ), array( "line one\nline two", 'x' ) ), CsvReader::read( $path, ',', 0, 10 )['rows'] );
	}

	public function testEmptyLinesComeBackEmptySoLineNumbersStayRight(): void {
		$path = $this->file( "a;b\n\n;\n\r\nc;d\n" );
		$this->assertSame( array( array( 'a', 'b' ), array(), array(), array(), array( 'c', 'd' ) ), CsvReader::read( $path, ';', 0, 10 )['rows'] );
	}

	public function testReadsInChunksFromAByteOffset(): void {
		$path  = $this->file( "\xEF\xBB\xBFh\n1\n2\n3\n" );
		$first = CsvReader::read( $path, ';', 0, 2 );
		$this->assertSame( array( array( 'h' ), array( '1' ) ), $first['rows'] );
		$this->assertFalse( $first['eof'] );
		$next = CsvReader::read( $path, ';', $first['offset'], 2 );
		$this->assertSame( array( array( '2' ), array( '3' ) ), $next['rows'] );
		$this->assertSame( array(), CsvReader::read( $path, ';', $next['offset'], 2 )['rows'] );
	}

	public function testConvertsWindows1252ToUtf8(): void {
		$path = $this->file( "Caf\xE9;\x80\n" );
		$this->assertSame( array( array( 'Café', '€' ) ), CsvReader::read( $path, ';', 0, 1 )['rows'] );
	}

	public function testTextCheckRefusesBinaryFiles(): void {
		$this->assertTrue( CsvReader::looks_like_text( $this->file( "a;b\n1;2\n" ) ) );
		$this->assertFalse( CsvReader::looks_like_text( $this->file( "PK\x03\x04\x00\x00binary" ) ) );
		$this->assertFalse( CsvReader::looks_like_text( $this->file( '' ) ), 'empty file' );
	}

	public function testMissingFileReadsAsEndOfFile(): void {
		$result = CsvReader::read( '/nonexistent/file.csv', ';', 0, 5 );
		$this->assertSame( array(), $result['rows'] );
		$this->assertTrue( $result['eof'] );
	}

	// Header mapping and splitting.

	public function testAutoMapsHeaderByThirtyBeesNamesKeysAndLabels(): void {
		$columns = ( new ProductImporter( $GLOBALS['wpdb'] ) )->columns();
		$header  = array( 'Product ID', 'Active (0/1)', 'Name *', 'Categories (x;y;z...)', 'URL rewritten', 'price_tex', 'Something else', 'Name' );
		$this->assertSame( array( 'id', 'active', 'name', 'category', 'link_rewrite', 'price_tex', '', '' ), ColumnMapper::auto_map( $header, $columns ), 'a column is mapped once' );
	}

	public function testMissingRequiredColumns(): void {
		$columns = ( new CombinationImporter( $GLOBALS['wpdb'] ) )->columns();
		$this->assertSame( array( 'attribute' ), ColumnMapper::missing_required( array( 'id_product', 'group', '' ), $columns ) );
		$this->assertSame( array(), ColumnMapper::missing_required( array( 'group', 'attribute' ), $columns ) );
	}

	public function testPostedMappingIsWhitelisted(): void {
		$columns = ( new SupplierImporter() )->columns();
		$this->assertSame( array( 'name', '', '', 'active' ), ColumnMapper::clean_mapping( array( 'name', 'DROP TABLE', 'name', 'active', 'description' ), $columns, 4 ) );
		$this->assertSame(
			array( 'id', '', 'name' ),
			ColumnMapper::clean_mapping(
				array(
					2 => 'name',
					0 => 'id',
				),
				$columns,
				3
			),
			'posted selects keep their column index'
		);
	}

	public function testCombineTrimsAndDropsSkippedColumns(): void {
		$this->assertSame(
			array(
				'name'   => 'Shoe',
				'active' => '1',
			),
			ColumnMapper::combine( array( ' Shoe ', 'x', '1' ), array( 'name', '', 'active', 'price_tex' ) )
		);
	}

	public function testSplitsMultipleValues(): void {
		$this->assertSame( array( 'a', 'b c', 'd' ), ( new ImportOptions( ',' ) )->split( ' a, b c ,,d ' ) );
		$this->assertSame( array( 'a,b', 'c' ), ( new ImportOptions( ';' ) )->split( 'a,b;c' ) );
		$this->assertSame( array(), ( new ImportOptions( ',' ) )->split( '  ' ) );
	}

	public function testBooleansAndNumbers(): void {
		$this->assertSame( 1, Lookup::boolean( 'Yes' ) );
		$this->assertSame( 1, Lookup::boolean( '1' ) );
		$this->assertSame( 0, Lookup::boolean( '0' ) );
		$this->assertSame( 0, Lookup::boolean( 'no' ) );
		$this->assertSame( 12.5, Lookup::number( '12,5' ) );
		$this->assertSame( -3.0, Lookup::number( '-3' ) );
		$this->assertNull( Lookup::number( 'abc' ) );
		$this->assertNull( Lookup::number( '' ) );
	}

	// Runner.

	public function testRunnerSkipsLinesCountsResultsAndContinues(): void {
		$path     = $this->file( "name\nA\n\nB\nbad\nC\n" );
		$importer = new class() implements ImporterInterface {
			/** @var string[] */
			public array $seen = array();
			public function columns(): array {
				return array(
					'name' => array(
						'label'    => 'Name',
						'required' => true,
						'example'  => 'x',
					),
				);
			}
			public function import_row( array $row, ImportOptions $options ): RowResult {
				$this->seen[] = $row['name'];
				return 'bad' === $row['name'] ? RowResult::skipped( array( 'Bad name' ) ) : ( 'B' === $row['name'] ? RowResult::updated() : RowResult::created() );
			}
			public function delete_all(): bool {
				return true;
			}
		};
		$runner   = new ImportRunner( $importer );
		$state    = ImportRunner::initial_state( $path, ';', ',', array( 'name' ), 1 );
		$state    = $runner->run_chunk( $state, 4 );
		$this->assertFalse( $state['done'] );
		$this->assertSame( array( 'A', 'B' ), $importer->seen, 'header skipped, empty line ignored' );
		$state = $runner->run_chunk( $state, 3 );
		$this->assertTrue( $state['done'] );
		$this->assertSame( array( 'A', 'B', 'bad', 'C' ), $importer->seen );
		$this->assertSame( array( 2, 1, 1 ), array( $state['created'], $state['updated'], $state['skipped'] ) );
		$this->assertSame( array( array( 5, 'Bad name' ) ), $state['errors'], 'error carries the line number of the file' );
	}

	public function testRunnerReportsRowsWithoutRequiredValues(): void {
		$path   = $this->file( "name;x\n;1\n" );
		$runner = new ImportRunner( new SupplierImporter() );
		$state  = $runner->run_chunk( ImportRunner::initial_state( $path, ';', ',', array( 'name', '' ), 1 ), 10 );
		$this->assertSame( 1, $state['skipped'] );
		$this->assertSame( 2, $state['errors'][0][0] );
	}

	public function testSampleCsvHasHeaderAndExampleLine(): void {
		$csv   = ImportRunner::sample( new SupplierImporter(), ';' );
		$lines = explode( "\n", trim( $csv ) );
		$this->assertCount( 2, $lines );
		$this->assertStringStartsWith( 'ID;', $lines[0] );
		$header = str_getcsv( $lines[0], ';', '"', '' );
		$this->assertSame( array_keys( ( new SupplierImporter() )->columns() ), ColumnMapper::auto_map( $header, ( new SupplierImporter() )->columns() ), 'a sample maps onto itself' );
	}

	public function testEveryEntityHasAnImporterAndASample(): void {
		foreach ( array_keys( ImportRunner::entities() ) as $entity ) {
			$importer = ImportRunner::importer( $entity, $GLOBALS['wpdb'], null );
			$this->assertInstanceOf( ImporterInterface::class, $importer, $entity );
			foreach ( $importer->columns() as $key => $column ) {
				$this->assertArrayHasKey( 'label', $column, $entity . '.' . $key );
				$this->assertArrayHasKey( 'example', $column, $entity . '.' . $key );
			}
		}
		$this->assertNull( ImportRunner::importer( 'alias', $GLOBALS['wpdb'], null ) );
	}

	// Products.

	public function testPriceTaxIncludedIsConvertedWithTheRate(): void {
		$this->assertSame( 100.0, ProductImporter::price_excl( '', '120', 20.0 ) );
		$this->assertSame( 80.0, ProductImporter::price_excl( '80', '120', 20.0 ), 'tax excluded wins when both are given' );
		$this->assertSame( 33.333333, ProductImporter::price_excl( '', '40', 20.0 ) );
		$this->assertSame( 40.0, ProductImporter::price_excl( '', '40', 0.0 ) );
		$this->assertNull( ProductImporter::price_excl( '', '', 20.0 ) );
		$this->assertNull( ProductImporter::price_excl( 'ten', '', 20.0 ) );
		$this->assertNull( ProductImporter::price_excl( '-5', '', 20.0 ) );
	}

	public function testProductFieldsAreNormalised(): void {
		$fields = ProductImporter::fields(
			array(
				'name'             => 'iPod Nano',
				'active'           => 'yes',
				'on_sale'          => '0',
				'ean13'            => '1234567890123',
				'weight'           => '0,068',
				'minimal_quantity' => '2',
				'visibility'       => 'everywhere',
				'condition'        => 'used',
				'out_of_stock'     => '1',
				'meta_keywords'    => 'a;b',
				'description'      => '<p>New</p><script>x</script>',
				'available_date'   => '2013-03-01',
				'width'            => '',
			)
		);
		$this->assertSame( 'iPod Nano', $fields['name'] );
		$this->assertSame( 1, $fields['active'] );
		$this->assertSame( 0, $fields['on_sale'] );
		$this->assertSame( 0.068, $fields['weight'] );
		$this->assertSame( 2, $fields['minimal_quantity'] );
		$this->assertSame( 'both', $fields['visibility'], 'unknown visibility falls back to everywhere' );
		$this->assertSame( 'used', $fields['condition'] );
		$this->assertSame( 1, $fields['out_of_stock'] );
		$this->assertSame( '<p>New</p>', $fields['description'] );
		$this->assertSame( '2013-03-01', $fields['available_date'] );
		$this->assertArrayNotHasKey( 'width', $fields, 'an empty cell leaves the column as it is' );
		$this->assertArrayNotHasKey( 'category', $fields, 'not a plain column' );
	}

	public function testProductRowWithoutNameIsSkipped(): void {
		$result = ( new ProductImporter( $GLOBALS['wpdb'] ) )->import_row( array( 'reference' => 'X' ), new ImportOptions() );
		$this->assertSame( RowResult::SKIPPED, $result->status );
		$this->assertNotEmpty( $result->errors );
	}

	public function testFeaturesAreParsed(): void {
		$this->assertSame(
			array(
				array(
					'name'     => 'Material',
					'value'    => 'Cotton',
					'position' => 2,
				),
				array(
					'name'     => 'Weight',
					'value'    => '0,5 kg',
					'position' => 0,
				),
			),
			ProductImporter::parse_features( array( 'Material:Cotton:2', 'Weight:0,5 kg', 'broken', ':empty name' ) )
		);
	}

	public function testDiscountBecomesASpecificPrice(): void {
		$row = ProductImporter::discount(
			array(
				'reduction_percent' => '5.5',
				'reduction_from'    => '2013-06-01',
				'reduction_to'      => '2018-12-31',
			),
			9
		);
		$this->assertSame( 'percentage', $row['row']['reduction_type'] );
		$this->assertSame( 0.055, $row['row']['reduction'] );
		$this->assertSame( -1.0, $row['row']['price'], 'keeps the base price' );
		$this->assertSame( '2013-06-01 00:00:00', $row['row']['from'] );
		$this->assertSame( '2018-12-31 23:59:59', $row['row']['to'] );
		$this->assertSame( 9, $row['row']['id_product'] );

		$amount = ProductImporter::discount( array( 'reduction_price' => '3' ), 9 );
		$this->assertSame( 'amount', $amount['row']['reduction_type'] );
		$this->assertSame( 3.0, $amount['row']['reduction'] );

		$this->assertNull( ProductImporter::discount( array( 'reduction_price' => '0' ), 9 ), 'no discount' );
		$this->assertNotEmpty( ProductImporter::discount( array( 'reduction_percent' => '150' ), 9 )['errors'] );
		$this->assertNotEmpty(
			ProductImporter::discount(
				array(
					'reduction_percent' => '5',
					'reduction_from'    => '1st June',
				),
				9
			)['errors']
		);
	}

	// Combinations.

	public function testAttributePairsAreParsed(): void {
		$this->assertSame(
			array(
				array(
					array(
						'group'          => 'Color',
						'type'           => 'color',
						'group_position' => 0,
						'value'          => 'Blue',
						'position'       => 0,
					),
					array(
						'group'          => 'Disk space',
						'type'           => 'select',
						'group_position' => 3,
						'value'          => '16GB',
						'position'       => 1,
					),
				),
				'',
			),
			CombinationImporter::parse_attributes( array( 'Color:color:0', 'Disk space:select:3' ), array( 'Blue:0', '16GB:1' ) )
		);
	}

	public function testAttributeErrors(): void {
		$this->assertNotSame( '', CombinationImporter::parse_attributes( array( 'Color' ), array( 'Blue', 'Red' ) )[1], 'counts differ' );
		$this->assertNotSame( '', CombinationImporter::parse_attributes( array(), array() )[1], 'nothing given' );
		$this->assertSame( 'select', CombinationImporter::parse_attributes( array( 'Size:dropdown' ), array( 'M' ) )[0][0]['type'], 'unknown type falls back to a drop-down' );
	}

	public function testCombinationWithoutProductIsSkipped(): void {
		$GLOBALS['wpdb']->results = array( null );
		$result                   = ( new CombinationImporter( $GLOBALS['wpdb'] ) )->import_row(
			array(
				'id_product' => '404',
				'group'      => 'Size:select',
				'attribute'  => 'M',
			),
			new ImportOptions()
		);
		$this->assertSame( RowResult::SKIPPED, $result->status );
	}

	// Customers and addresses.

	public function testCustomerFields(): void {
		$fields = CustomerImporter::fields(
			array(
				'email'      => ' Peter.Pan@Example.com ',
				'firstname'  => 'Peter',
				'lastname'   => 'Pan',
				'passwd'     => 'secret',
				'birthday'   => '1987-04-02',
				'id_gender'  => '1',
				'newsletter' => '1',
				'active'     => '1',
			)
		);
		$this->assertSame( 'peter.pan@example.com', $fields['email'] );
		$this->assertSame( '1987-04-02', $fields['birthday'] );
		$this->assertSame( 1, $fields['id_gender'] );
		$this->assertArrayNotHasKey( 'passwd', $fields, 'passwords from a file are never used' );
		$this->assertSame( '', CustomerImporter::fields( array( 'birthday' => '02.04.1987' ) )['birthday'], 'a date in another format is dropped' );
	}

	public function testCustomerWithInvalidEmailIsSkipped(): void {
		$result = ( new CustomerImporter( $GLOBALS['wpdb'] ) )->import_row(
			array(
				'email'     => 'not-an-email',
				'firstname' => 'A',
				'lastname'  => 'B',
			),
			new ImportOptions()
		);
		$this->assertSame( RowResult::SKIPPED, $result->status );
	}

	public function testAddressFields(): void {
		$fields = AddressImporter::fields(
			array(
				'alias'          => 'Home',
				'address1'       => '360W; 42nd Street',
				'postcode'       => '12001',
				'country'        => 'United States',
				'customer_email' => 'x@example.com',
			)
		);
		$this->assertSame( '360W; 42nd Street', $fields['address1'] );
		$this->assertSame( '12001', $fields['postcode'] );
		$this->assertArrayNotHasKey( 'country', $fields, 'resolved to an id separately' );
	}

	public function testAddressOfUnknownCustomerIsSkipped(): void {
		// Customer lookup by email: count 0, no rows.
		$GLOBALS['wpdb']->results = array( 0, array() );
		$result                   = ( new AddressImporter( $GLOBALS['wpdb'] ) )->import_row(
			array(
				'alias'          => 'Home',
				'customer_email' => 'nobody@example.com',
				'lastname'       => 'Pan',
				'firstname'      => 'Peter',
				'address1'       => 'Street 1',
				'city'           => 'X',
				'country'        => 'US',
			),
			new ImportOptions()
		);
		$this->assertSame( RowResult::SKIPPED, $result->status );
		$this->assertStringContainsString( 'nobody@example.com', $result->errors[0] );
	}

	// Categories, manufacturers, suppliers.

	public function testCategoryParentPath(): void {
		$this->assertSame( array( 'Clothes', 'Shoes' ), CategoryImporter::path( ' Clothes / Shoes ' ) );
		$this->assertSame( array(), CategoryImporter::path( '' ) );
	}

	public function testManufacturerIsCreatedByName(): void {
		// Lookup by name: count 0, no rows.
		$GLOBALS['wpdb']->results = array( 0, array() );
		$result                   = ( new ManufacturerImporter() )->import_row(
			array(
				'name'   => 'Apple',
				'active' => '1',
			),
			new ImportOptions()
		);
		$this->assertSame( RowResult::CREATED, $result->status, implode( ' ', $result->errors ) );
		$insert = array_values( array_filter( $GLOBALS['wpdb']->calls, static fn( array $c ): bool => 'insert' === $c[0] ) )[0][1];
		$this->assertSame( 'wp_bs_store_manufacturer', $insert[0] );
		$this->assertSame( 'Apple', $insert[1]['name'] );
		$this->assertSame( 1, $insert[1]['active'] );
	}

	public function testManufacturerWithInvalidNameIsSkippedWithReason(): void {
		$GLOBALS['wpdb']->results = array( 0, array() );
		$result                   = ( new SupplierImporter() )->import_row( array( 'name' => 'A {b}' ), new ImportOptions() );
		$this->assertSame( RowResult::SKIPPED, $result->status );
		$this->assertStringContainsString( 'name', $result->errors[0] );
	}
}
