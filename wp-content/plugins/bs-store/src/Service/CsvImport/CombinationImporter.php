<?php
/**
 * Imports combinations of products.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\AttributeGroup;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\CombinationService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\StockService;
use wpdb;

/**
 * The product is found by its id or reference. Attributes are "Name:Type:Position" and values "Value:Position",
 * matched by their place in the two lists; missing groups and values are created. A product's combination with the
 * same values is updated, otherwise a new one is added — both through Service\CombinationService.
 */
final class CombinationImporter implements ImporterInterface {

	private const TYPES = array( 'select', 'radio', 'color' );

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db    WordPress database object.
	 * @param StockService|null $stock Quantities; null refuses rows (only the tests build the importer without it).
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly ?StockService $stock = null
	) {}

	/**
	 * Columns.
	 *
	 * @return array<string,array{label:string,required:bool,example:string,aliases?:string[]}>
	 */
	public function columns(): array {
		$column = static fn( string $label, string $example, bool $required = false, array $aliases = array() ): array => array(
			'label'    => $label,
			'required' => $required,
			'example'  => $example,
			'aliases'  => $aliases,
		);

		return array(
			'id_product'         => $column( __( 'Product ID', 'bs-store' ), '1' ),
			'product_reference'  => $column( __( 'Product reference', 'bs-store' ), '' ),
			'group'              => $column( __( 'Attribute (Name:Type:Position)', 'bs-store' ), 'Color:color:0,Size:select:1', true ),
			'attribute'          => $column( __( 'Value (Value:Position)', 'bs-store' ), 'Blue:0,M:1', true ),
			'supplier_reference' => $column( __( 'Supplier reference', 'bs-store' ), '' ),
			'reference'          => $column( __( 'Reference', 'bs-store' ), 'SHIRT-BLUE-M' ),
			'ean13'              => $column( __( 'EAN13', 'bs-store' ), '' ),
			'upc'                => $column( __( 'UPC', 'bs-store' ), '' ),
			'wholesale_price'    => $column( __( 'Cost price', 'bs-store' ), '', false, array( 'Wholesale price' ) ),
			'price'              => $column( __( 'Impact on price', 'bs-store' ), '2.5' ),
			'ecotax'             => $column( __( 'Ecotax', 'bs-store' ), '' ),
			'quantity'           => $column( __( 'Quantity', 'bs-store' ), '10' ),
			'minimal_quantity'   => $column( __( 'Minimal quantity', 'bs-store' ), '1' ),
			'weight'             => $column( __( 'Impact on weight', 'bs-store' ), '' ),
			'default_on'         => $column( __( 'Default (0 = No, 1 = Yes)', 'bs-store' ), '0' ),
			'available_date'     => $column( __( 'Combination availability date', 'bs-store' ), '', false, array( 'Combination available date' ) ),
			'image_position'     => $column( __( 'Image positions (x,y,z...)', 'bs-store' ), '', false, array( 'Image position' ) ),
			'image_url'          => $column( __( 'Image URLs (x,y,z...)', 'bs-store' ), '', false, array( 'Image URL' ) ),
		);
	}

	/**
	 * Attribute / value pairs from the two cells, split already.
	 *
	 * @param string[] $groups "Name:Type:Position" items.
	 * @param string[] $values "Value:Position" items.
	 * @return array{0:array<int,array{group:string,type:string,group_position:int,value:string,position:int}>,1:string} Pairs and '' or an error.
	 */
	public static function parse_attributes( array $groups, array $values ): array {
		if ( array() === $groups || count( $groups ) !== count( $values ) ) {
			return array( array(), __( 'Give as many values as attributes, in the same order.', 'bs-store' ) );
		}
		$pairs = array();
		foreach ( array_values( $groups ) as $index => $group ) {
			$g    = array_map( 'trim', explode( ':', $group ) );
			$v    = array_map( 'trim', explode( ':', (string) $values[ $index ] ) );
			$type = strtolower( $g[1] ?? '' );
			if ( '' === $g[0] || '' === $v[0] ) {
				return array( array(), __( 'An attribute or value has no name.', 'bs-store' ) );
			}
			$pairs[] = array(
				'group'          => $g[0],
				'type'           => in_array( $type, self::TYPES, true ) ? $type : 'select',
				'group_position' => absint( $g[2] ?? 0 ),
				'value'          => $v[0],
				'position'       => absint( $v[1] ?? 0 ),
			);
		}

		return array( $pairs, '' );
	}

	/**
	 * Imports one row.
	 *
	 * @param array<string,string> $row     Cells.
	 * @param ImportOptions        $options Choices.
	 */
	public function import_row( array $row, ImportOptions $options ): RowResult {
		$product = absint( $row['id_product'] ?? 0 ) > 0 ? Product::find( absint( $row['id_product'] ) ) : Lookup::find_by( Product::class, 'reference', $row['product_reference'] ?? '' );
		if ( null === $product ) {
			return RowResult::skipped( array( __( 'No product has this id or reference.', 'bs-store' ) ) );
		}
		list( $pairs, $error ) = self::parse_attributes( $options->split( $row['group'] ?? '' ), $options->split( $row['attribute'] ?? '' ) );
		$attribute_ids         = '' === $error ? $this->attribute_ids( $pairs ) : $error;
		if ( is_string( $attribute_ids ) ) {
			return RowResult::skipped( array( $attribute_ids ) );
		}
		if ( null === $this->stock ) {
			return RowResult::skipped( array( __( 'Stock is not available.', 'bs-store' ) ) );
		}
		$service     = new CombinationService( $this->db, $this->stock );
		$existing    = CombinationService::duplicate_of( $attribute_ids, $service->existing( $product->id() ), 0 );
		$combination = ( $existing > 0 ? Combination::find( $existing ) : null ) ?? new Combination( array( 'minimal_quantity' => 1 ) );
		foreach ( self::fields( $row ) as $column => $value ) {
			$combination->set( $column, $value );
		}
		$images  = $this->images( $product, $row, $options );
		$problem = $service->save( $combination, $product->id(), $attribute_ids, $images['ids'], isset( $row['quantity'] ) && '' !== $row['quantity'] ? (int) $row['quantity'] : null, 1 === Lookup::boolean( $row['default_on'] ?? '' ) );
		if ( '' !== $problem ) {
			/* translators: %s: problem code. */
			return RowResult::skipped( array_merge( array( sprintf( __( 'The combination could not be saved (%s).', 'bs-store' ), $problem ) ), $images['errors'] ) );
		}

		return $existing > 0 ? RowResult::updated( $images['errors'] ) : RowResult::created( $images['errors'] );
	}

	/**
	 * Deletes every combination with its values, images links and quantities.
	 */
	public function delete_all(): bool {
		$t = fn( string $table ): string => $this->db->prefix . 'bs_store_' . $table;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; one statement each instead of a service call per row.
		$done = true;
		foreach ( array( 'product_attribute_combination', 'product_attribute_image', 'product_attribute' ) as $table ) {
			$done = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i', $t( $table ) ) ) && $done;
		}
		foreach ( array( 'stock_available', 'product_supplier', 'specific_price' ) as $table ) {
			$done = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE id_product_attribute > 0', $t( $table ) ) ) && $done;
		}
		$done = false !== $this->db->query( $this->db->prepare( 'UPDATE %i SET cache_default_attribute = 0', $t( 'product' ) ) ) && $done;
		// phpcs:enable

		return $done;
	}

	/**
	 * Combination columns from a row; empty cells are left out.
	 *
	 * @param array<string,string> $row Cells.
	 * @return array<string,int|float|string>
	 */
	private static function fields( array $row ): array {
		$fields = array_filter( array_intersect_key( $row, array_flip( array( 'reference', 'supplier_reference', 'ean13', 'upc' ) ) ), static fn( string $value ): bool => '' !== $value );
		foreach ( array( 'wholesale_price', 'price', 'ecotax', 'weight' ) as $column ) {
			$number = Lookup::number( $row[ $column ] ?? '' );
			if ( null !== $number ) {
				$fields[ $column ] = $number;
			}
		}
		if ( '' !== ( $row['minimal_quantity'] ?? '' ) ) {
			$fields['minimal_quantity'] = max( 1, absint( $row['minimal_quantity'] ) );
		}
		if ( '' !== Lookup::date( $row['available_date'] ?? '' ) ) {
			$fields['available_date'] = Lookup::date( $row['available_date'] );
		}

		return $fields;
	}

	/**
	 * Value ids for the pairs, creating missing groups and values.
	 *
	 * @param array<int,array{group:string,type:string,group_position:int,value:string,position:int}> $pairs Pairs.
	 * @return int[]|string Ids, or why a group or value could not be created.
	 */
	private function attribute_ids( array $pairs ): array|string {
		$ids = array();
		foreach ( $pairs as $pair ) {
			$group = Lookup::find_by( AttributeGroup::class, 'name', $pair['group'] );
			if ( null === $group ) {
				$group = new AttributeGroup(
					array(
						'name'        => $pair['group'],
						'public_name' => $pair['group'],
						'group_type'  => $pair['type'],
						'position'    => $pair['group_position'],
					)
				);
				if ( ! $group->save() ) {
					return Lookup::message( $group->validate(), $pair['group'] );
				}
			}
			$found = Attribute::paginate(
				array(
					'where'    => array(
						'id_attribute_group' => $group->id(),
						'name'               => $pair['value'],
					),
					'per_page' => 1,
				)
			)['rows'];
			$value = $found[0] ?? new Attribute(
				array(
					'id_attribute_group' => $group->id(),
					'name'               => $pair['value'],
					'position'           => $pair['position'],
				)
			);
			if ( 0 === $value->id() && ! $value->save() ) {
				return Lookup::message( $value->validate(), $pair['value'] );
			}
			$ids[] = $value->id();
		}

		return $ids;
	}

	/**
	 * Images for the combination: product images by position, plus downloaded ones added to the product.
	 *
	 * @param Product              $product Product.
	 * @param array<string,string> $row     Cells.
	 * @param ImportOptions        $options Choices.
	 * @return array{ids:int[],errors:string[]}
	 */
	private function images( Product $product, array $row, ImportOptions $options ): array {
		$positions = array_map( 'absint', $options->split( $row['image_position'] ?? '' ) );
		$ids       = array();
		foreach ( ( new ProductRepository( $this->db ) )->images( $product->id() ) as $image ) {
			if ( in_array( $image['position'], $positions, true ) ) {
				$ids[] = $image['id_image'];
			}
		}
		$added = ProductImporter::add_images( $product, $options->split( $row['image_url'] ?? '' ), array() );

		return array(
			'ids'    => array_merge( $ids, $added['ids'] ),
			'errors' => $added['errors'],
		);
	}
}
