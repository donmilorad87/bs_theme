<?php
/**
 * Imports products.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Admin\Pages\ProductTabs\PricesTab;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Feature;
use BlazingSun\Store\Model\FeatureValue;
use BlazingSun\Store\Model\Image;
use BlazingSun\Store\Model\Manufacturer;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\SpecificPrice;
use BlazingSun\Store\Model\Supplier;
use BlazingSun\Store\Model\Tag;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\StockService;
use BlazingSun\Store\Service\TaxCalculator;
use wpdb;

/**
 * A product is found by its id (or its reference, when the import is told so); otherwise it is new.
 * Empty cells leave a column as it is. Categories, manufacturer, supplier, tags and features named in the file
 * are created when missing; images are downloaded into the media library.
 */
final class ProductImporter implements ImporterInterface {

	/** Columns copied as text. */
	private const TEXT = array( 'name', 'reference', 'supplier_reference', 'ean13', 'upc', 'unity', 'meta_title', 'meta_keywords', 'meta_description', 'link_rewrite', 'available_now', 'available_later' );

	/** Columns holding a number of 0 or more. */
	private const DECIMAL = array( 'wholesale_price', 'ecotax', 'width', 'height', 'depth', 'weight', 'additional_shipping_cost' );

	/** Switches. */
	private const SWITCHES = array( 'active', 'on_sale', 'online_only', 'available_for_order', 'show_price' );

	/**
	 * Constructor.
	 *
	 * @param wpdb               $db     WordPress database object.
	 * @param StockService|null  $stock  Quantities; without it a quantity in the file is reported as not set.
	 * @param Configuration|null $config Store settings, for the tax rate of "price tax included"; without it that column is refused.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly ?StockService $stock = null,
		private readonly ?Configuration $config = null
	) {}

	/**
	 * Columns.
	 *
	 * @return array<string,array{label:string,required:bool,example:string,aliases?:string[]}>
	 */
	public function columns(): array {
		$c = static fn( string $label, string $example = '', array $aliases = array() ): array => array(
			'label'    => $label,
			'required' => false,
			'example'  => $example,
			'aliases'  => $aliases,
		);

		return array(
			'id'                       => $c( __( 'ID', 'bs-store' ), '', array( 'Product ID' ) ),
			'active'                   => $c( __( 'Active (0/1)', 'bs-store' ), '1' ),
			'name'                     => array( 'required' => true ) + $c( __( 'Name', 'bs-store' ), 'Cotton shirt' ),
			'category'                 => $c( __( 'Categories (x,y,z...)', 'bs-store' ), 'Clothes,Shirts' ),
			'price_tex'                => $c( __( 'Price tax excluded', 'bs-store' ), '20' ),
			'price_tin'                => $c( __( 'Price tax included', 'bs-store' ), '', array( 'Price tax excluded or Price tax included' ) ),
			'id_tax_rules_group'       => $c( __( 'Tax rule ID', 'bs-store' ), '1', array( 'Tax rules ID' ) ),
			'wholesale_price'          => $c( __( 'Cost price', 'bs-store' ), '8', array( 'Wholesale price' ) ),
			'on_sale'                  => $c( __( 'On sale (0/1)', 'bs-store' ), '0' ),
			'reduction_price'          => $c( __( 'Discount amount', 'bs-store' ) ),
			'reduction_percent'        => $c( __( 'Discount percent', 'bs-store' ), '10' ),
			'reduction_from'           => $c( __( 'Discount from (yyyy-mm-dd)', 'bs-store' ), '2026-01-01' ),
			'reduction_to'             => $c( __( 'Discount to (yyyy-mm-dd)', 'bs-store' ), '2026-12-31' ),
			'reference'                => $c( __( 'Reference #', 'bs-store' ), 'SHIRT-01' ),
			'supplier_reference'       => $c( __( 'Supplier reference #', 'bs-store' ) ),
			'supplier'                 => $c( __( 'Supplier', 'bs-store' ) ),
			'manufacturer'             => $c( __( 'Brand', 'bs-store' ), '', array( 'Manufacturer' ) ),
			'ean13'                    => $c( __( 'EAN13', 'bs-store' ) ),
			'upc'                      => $c( __( 'UPC', 'bs-store' ) ),
			'ecotax'                   => $c( __( 'Ecotax', 'bs-store' ) ),
			'width'                    => $c( __( 'Width', 'bs-store' ) ),
			'height'                   => $c( __( 'Height', 'bs-store' ) ),
			'depth'                    => $c( __( 'Depth', 'bs-store' ) ),
			'weight'                   => $c( __( 'Weight', 'bs-store' ), '0.2' ),
			'quantity'                 => $c( __( 'Quantity', 'bs-store' ), '25' ),
			'minimal_quantity'         => $c( __( 'Minimal quantity', 'bs-store' ), '1' ),
			'visibility'               => $c( __( 'Visibility (both, catalog, search, none)', 'bs-store' ), 'both' ),
			'additional_shipping_cost' => $c( __( 'Additional shipping cost', 'bs-store' ) ),
			'unity'                    => $c( __( 'Unit for the price per unit', 'bs-store' ), '', array( 'Unity' ) ),
			'unit_price'               => $c( __( 'Price per unit', 'bs-store' ), '', array( 'Unit price' ) ),
			'description_short'        => $c( __( 'Summary', 'bs-store' ), '<p>Soft cotton.</p>', array( 'Short description' ) ),
			'description'              => $c( __( 'Description', 'bs-store' ), '<p>A soft cotton shirt.</p>' ),
			'tags'                     => $c( __( 'Tags (x,y,z...)', 'bs-store' ), 'shirt,cotton' ),
		) + Lookup::meta_columns() + array(
			'link_rewrite'           => $c( __( 'Rewritten URL', 'bs-store' ), '', array( 'URL rewritten' ) ),
			'available_now'          => $c( __( 'Label when in stock', 'bs-store' ), '', array( 'Text when in stock' ) ),
			'available_later'        => $c( __( 'Label when backorder allowed', 'bs-store' ), '', array( 'Text when backorder allowed' ) ),
			'available_for_order'    => $c( __( 'Available for order (0 = No, 1 = Yes)', 'bs-store' ), '1' ),
			'available_date'         => $c( __( 'Product availability date', 'bs-store' ), '', array( 'Product available date' ) ),
			'show_price'             => $c( __( 'Show price (0 = No, 1 = Yes)', 'bs-store' ), '1' ),
			'image'                  => $c( __( 'Image URLs (x,y,z...)', 'bs-store' ), 'https://example.com/shirt.jpg' ),
			'image_alt'              => $c( __( 'Image alt texts (x,y,z...)', 'bs-store' ), 'Cotton shirt' ),
			'delete_existing_images' => $c( __( 'Delete existing images (0 = No, 1 = Yes)', 'bs-store' ), '0' ),
			'features'               => $c( __( 'Feature (Name:Value:Position)', 'bs-store' ), 'Material:Cotton:0' ),
			'online_only'            => $c( __( 'Available online only (0 = No, 1 = Yes)', 'bs-store' ), '0' ),
			'condition'              => $c( __( 'Condition (new, used, refurbished)', 'bs-store' ), 'new' ),
			'out_of_stock'           => $c( __( 'Action when out of stock (0 = deny, 1 = allow, 2 = default)', 'bs-store' ), '2' ),
		);
	}

	/**
	 * Plain product columns from a row; empty cells and cells that are not valid are left out.
	 *
	 * @param array<string,string> $row Cells.
	 * @return array<string,int|float|string>
	 */
	public static function fields( array $row ): array {
		$row    = array_filter( $row, static fn( string $value ): bool => '' !== $value );
		$fields = array_intersect_key( $row, array_flip( self::TEXT ) );
		foreach ( array_intersect_key( $row, array_flip( array( 'description', 'description_short' ) ) ) as $column => $value ) {
			$fields[ $column ] = wp_kses_post( $value );
		}
		foreach ( array_intersect_key( $row, array_flip( self::DECIMAL ) ) as $column => $value ) {
			$number = Lookup::number( $value );
			if ( null !== $number && $number >= 0 ) {
				$fields[ $column ] = $number;
			}
		}
		foreach ( array_intersect_key( $row, array_flip( self::SWITCHES ) ) as $column => $value ) {
			$fields[ $column ] = Lookup::boolean( $value );
		}
		if ( isset( $row['minimal_quantity'] ) ) {
			$fields['minimal_quantity'] = max( 1, absint( $row['minimal_quantity'] ) );
		}
		if ( isset( $row['out_of_stock'] ) ) {
			$fields['out_of_stock'] = in_array( (int) $row['out_of_stock'], array( 0, 1 ), true ) ? (int) $row['out_of_stock'] : 2;
		}
		if ( isset( $row['visibility'] ) ) {
			$fields['visibility'] = in_array( $row['visibility'], array( 'both', 'catalog', 'search', 'none' ), true ) ? $row['visibility'] : 'both';
		}
		if ( isset( $row['condition'] ) ) {
			$fields['condition'] = in_array( $row['condition'], array( 'new', 'used', 'refurbished' ), true ) ? $row['condition'] : 'new';
		}
		if ( '' !== Lookup::date( $row['available_date'] ?? '' ) ) {
			$fields['available_date'] = Lookup::date( $row['available_date'] );
		}

		return $fields;
	}

	/**
	 * Price without tax from the two price cells: the tax-excluded one wins; the tax-included one is converted with the rate.
	 *
	 * @param string $tex  Price tax excluded cell.
	 * @param string $tin  Price tax included cell.
	 * @param float  $rate Tax rate in percent.
	 * @return float|null Null when neither cell holds a price of 0 or more.
	 */
	public static function price_excl( string $tex, string $tin, float $rate ): ?float {
		$excl = Lookup::number( $tex );
		if ( null !== $excl ) {
			return $excl >= 0 ? $excl : null;
		}
		$incl = Lookup::number( $tin );

		return null !== $incl && $incl >= 0 ? round( ( new TaxCalculator() )->remove( $incl, $rate ), 6 ) : null;
	}

	/**
	 * Features from "Name:Value:Position" items; items without a name or value are left out.
	 *
	 * @param string[] $items Items.
	 * @return array<int,array{name:string,value:string,position:int}>
	 */
	public static function parse_features( array $items ): array {
		$features = array();
		foreach ( $items as $item ) {
			$parts = array_map( 'trim', explode( ':', $item ) );
			if ( count( $parts ) < 2 || '' === $parts[0] || '' === $parts[1] ) {
				continue;
			}
			$features[] = array(
				'name'     => $parts[0],
				'value'    => $parts[1],
				'position' => absint( $parts[2] ?? 0 ),
			);
		}

		return $features;
	}

	/**
	 * The specific price a discount in the file stands for (Product editor → Prices rules), null when there is no discount.
	 *
	 * @param array<string,string> $row        Cells.
	 * @param int                  $id_product Product.
	 * @return array{row:array<string,int|float|string>|null,errors:array<string,string>}|null
	 */
	public static function discount( array $row, int $id_product ): ?array {
		$percent = (float) Lookup::number( $row['reduction_percent'] ?? '' );
		$amount  = (float) Lookup::number( $row['reduction_price'] ?? '' );
		if ( $percent <= 0 && $amount <= 0 ) {
			return null;
		}
		$date = static fn( string $key, string $time ): string => '' === ( $row[ $key ] ?? '' ) ? '' : ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row[ $key ] ) ? $row[ $key ] . ' ' . $time : $row[ $key ] );

		return PricesTab::new_specific_price(
			array(
				'reduction_type'   => $amount > 0 ? 'amount' : 'percentage',
				'reduction'        => (string) ( $amount > 0 ? $amount : $percent ),
				'reduction_tax'    => '1',
				'leave_base_price' => '1',
				'from_quantity'    => '1',
				'from'             => $date( 'reduction_from', '00:00:00' ),
				'to'               => $date( 'reduction_to', '23:59:59' ),
			),
			$id_product
		);
	}

	/**
	 * Downloads images and adds them to a product; the first becomes the cover when the product has none.
	 *
	 * @param Product  $product Saved product.
	 * @param string[] $urls    Image addresses.
	 * @param string[] $alts    Captions, by the same index.
	 * @return array{ids:int[],errors:string[]} New image ids, messages of what failed.
	 */
	public static function add_images( Product $product, array $urls, array $alts ): array {
		global $wpdb;
		$existing = ( new ProductRepository( $wpdb ) )->images( $product->id() );
		$position = count( $existing );
		$cover    = in_array( 1, array_column( $existing, 'cover' ), true );
		$result   = array(
			'ids'    => array(),
			'errors' => array(),
		);
		foreach ( array_values( $urls ) as $index => $url ) {
			$legend     = mb_substr( $alts[ $index ] ?? (string) $product->get( 'name' ), 0, 128 );
			$attachment = ( new MediaImporter() )->import( $url, $legend );
			if ( is_string( $attachment ) ) {
				$result['errors'][] = $attachment;
				continue;
			}
			$image = new Image(
				array(
					'id_product'    => $product->id(),
					'id_attachment' => $attachment,
					'legend'        => $legend,
					'position'      => ++$position,
					'cover'         => $cover ? 0 : 1,
				)
			);
			if ( $image->save() ) {
				$cover           = true;
				$result['ids'][] = $image->id();
			} else {
				$result['errors'][] = Lookup::message( $image->validate(), $url );
			}
		}

		return $result;
	}

	/**
	 * Imports one row.
	 *
	 * @param array<string,string> $row     Cells.
	 * @param ImportOptions        $options Choices.
	 */
	public function import_row( array $row, ImportOptions $options ): RowResult {
		if ( '' === ( $row['name'] ?? '' ) ) {
			return RowResult::skipped( array( __( 'The product has no name.', 'bs-store' ) ) );
		}
		$id      = absint( $row['id'] ?? 0 );
		$found   = $options->reference_key ? Lookup::find_by( Product::class, 'reference', $row['reference'] ?? '' ) : ( $id > 0 ? Product::find( $id ) : null );
		$product = $found ?? new Product( array( 'active' => 1 ) );
		$errors  = $this->set_columns( $product, $row );
		if ( array() !== $errors ) {
			return RowResult::skipped( $errors );
		}
		$categories = $this->categories( $options->split( $row['category'] ?? '' ) );
		if ( is_string( $categories ) ) {
			return RowResult::skipped( array( $categories ) );
		}
		if ( array() !== $categories && ( null === $found || 0 === (int) $product->get( 'id_category_default' ) ) ) {
			$product->set( 'id_category_default', $categories[0] );
		} elseif ( null === $found ) {
			$product->set( 'id_category_default', CategoryImporter::home() );
		}
		if ( ! $product->save() ) {
			return RowResult::skipped( array( Lookup::message( $product->validate(), $row['name'] ) ) );
		}
		if ( null === $found && $options->force_ids && ! $options->reference_key ) {
			$product = Lookup::force_id( $product, $id ) ?? $product;
		}
		$errors = $this->after_save( $product, $row, $options, $categories );

		return null === $found ? RowResult::created( $errors ) : RowResult::updated( $errors );
	}

	/**
	 * Deletes every product with everything attached to it (combinations, images, prices, links, quantities).
	 * The media-library files of the images stay.
	 */
	public function delete_all(): bool {
		$t    = fn( string $table ): string => $this->db->prefix . 'bs_store_' . $table;
		$done = true;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; one statement each instead of Product::delete() per row.
		foreach ( array_merge( array_keys( Product::LINK_TABLES ), array( 'product_attribute_combination', 'product_attribute_image', 'product' ) ) as $table ) {
			$done = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i', $t( $table ) ) ) && $done;
		}
		$done = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE custom = 1', $t( 'feature_value' ) ) ) && $done;
		// phpcs:enable

		return $done;
	}

	/**
	 * Sets the plain columns, price, tax rule, manufacturer and supplier on a product; nothing is written except a new manufacturer or supplier.
	 *
	 * @param Product              $product Product.
	 * @param array<string,string> $row     Cells.
	 * @return string[] Why the row cannot be imported.
	 */
	private function set_columns( Product $product, array $row ): array {
		foreach ( self::fields( $row ) as $column => $value ) {
			$product->set( $column, $value );
		}
		if ( '' !== ( $row['id_tax_rules_group'] ?? '' ) ) {
			$product->set( 'id_tax_rules_group', absint( $row['id_tax_rules_group'] ) );
		}
		if ( '' !== ( $row['price_tex'] ?? '' ) || '' !== ( $row['price_tin'] ?? '' ) ) {
			if ( '' === ( $row['price_tex'] ?? '' ) && null === $this->config ) {
				return array( __( 'Prices with tax cannot be imported here.', 'bs-store' ) );
			}
			$rate  = null === $this->config ? 0.0 : ( new PriceService( $this->db, $this->config ) )->tax_rate( (int) $product->get( 'id_tax_rules_group' ) );
			$price = self::price_excl( $row['price_tex'] ?? '', $row['price_tin'] ?? '', $rate );
			if ( null === $price ) {
				return array( __( 'The price must be a number of 0 or more.', 'bs-store' ) );
			}
			$product->set( 'price', $price );
		}
		$unit = (float) Lookup::number( $row['unit_price'] ?? '' );
		if ( $unit > 0 ) {
			$product->set( 'unit_price_ratio', round( (float) $product->get( 'price' ) / $unit, 6 ) );
		}
		if ( '' === (string) $product->get( 'link_rewrite' ) ) {
			$product->set( 'link_rewrite', urldecode( sanitize_title( (string) $product->get( 'name' ) ) ) );
		}
		foreach ( array(
			'manufacturer' => Manufacturer::class,
			'supplier'     => Supplier::class,
		) as $column => $model ) {
			if ( '' !== ( $row[ $column ] ?? '' ) ) {
				$found = Lookup::find_or_create( $model, $row[ $column ], array( 'active' => 1 ) );
				if ( is_string( $found ) ) {
					return array( $found );
				}
				$product->set( 'id_' . $column, $found->id() );
			}
		}

		return array();
	}

	/**
	 * Category ids from ids, names or name paths ("Clothes/Shirts"); names that find nothing are created.
	 *
	 * @param string[] $values Ids or names.
	 * @return int[]|string Ids, or why one could not be found or created.
	 */
	private function categories( array $values ): array|string {
		$ids = array();
		foreach ( $values as $value ) {
			$id = CategoryImporter::parent_id( $value );
			if ( is_string( $id ) ) {
				return $id;
			}
			$ids[] = $id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Writes what needs the product id: categories, tags, features, quantity, discount and images.
	 *
	 * @param Product              $product    Saved product.
	 * @param array<string,string> $row        Cells.
	 * @param ImportOptions        $options    Choices.
	 * @param int[]                $categories Category ids from the file.
	 * @return string[] Messages of what failed.
	 */
	private function after_save( Product $product, array $row, ImportOptions $options, array $categories ): array {
		$errors = array();
		$id     = $product->id();
		$links  = array_unique( array_merge( Association::ids( 'category_product', 'id_product', $id, 'id_category' ), $categories, array( (int) $product->get( 'id_category_default' ) ) ) );
		if ( ! Association::replace( 'category_product', 'id_product', $id, 'id_category', $links ) ) {
			$errors[] = __( 'The categories could not be saved.', 'bs-store' );
		}
		if ( isset( $row['tags'] ) && ! $this->save_tags( $id, $options->split( $row['tags'] ) ) ) {
			$errors[] = __( 'The tags could not be saved.', 'bs-store' );
		}
		if ( ! $this->save_features( $id, self::parse_features( $options->split( $row['features'] ?? '' ) ) ) ) {
			$errors[] = __( 'Some features could not be saved.', 'bs-store' );
		}
		if ( '' !== ( $row['quantity'] ?? '' ) && ( null === $this->stock || ! $this->stock->set_quantity( $id, 0, (int) $row['quantity'] ) ) ) {
			$errors[] = __( 'The quantity could not be set (a product whose stock comes from warehouses keeps its quantity).', 'bs-store' );
		}
		$discount = self::discount( $row, $id );
		if ( null !== $discount ) {
			$errors = array_merge( $errors, $this->save_discount( $id, $discount ) );
		}
		if ( 1 === Lookup::boolean( $row['delete_existing_images'] ?? '' ) ) {
			$errors = array_merge( $errors, $this->delete_images( $id ) );
		}

		return array_merge( $errors, self::add_images( $product, $options->split( $row['image'] ?? '' ), $options->split( $row['image_alt'] ?? '' ) )['errors'] );
	}

	/**
	 * Replaces the tags of a product, creating new tags.
	 *
	 * @param int      $id    Product.
	 * @param string[] $names Tag names.
	 */
	private function save_tags( int $id, array $names ): bool {
		$ids = array();
		foreach ( $names as $name ) {
			$tag = Lookup::find_or_create( Tag::class, $name );
			if ( ! is_string( $tag ) ) {
				$ids[] = $tag->id();
			}
		}

		return Association::replace( 'product_tag', 'id_product', $id, 'id_tag', $ids ) && count( $ids ) === count( $names );
	}

	/**
	 * Sets feature values of a product, creating features and listed values that are missing.
	 *
	 * @param int                                                    $id       Product.
	 * @param array<int,array{name:string,value:string,position:int}> $features Features.
	 */
	private function save_features( int $id, array $features ): bool {
		$done  = true;
		$links = $this->db->prefix . 'bs_store_feature_product';
		foreach ( $features as $item ) {
			$feature = Lookup::find_or_create( Feature::class, $item['name'], array( 'position' => $item['position'] ) );
			if ( is_string( $feature ) ) {
				$done = false;
				continue;
			}
			$found = FeatureValue::paginate(
				array(
					'where'    => array(
						'id_feature' => $feature->id(),
						'value'      => $item['value'],
						'custom'     => 0,
					),
					'per_page' => 1,
				)
			)['rows'];
			$value = $found[0] ?? new FeatureValue(
				array(
					'id_feature' => $feature->id(),
					'value'      => $item['value'],
				)
			);
			if ( 0 === $value->id() && ! $value->save() ) {
				$done = false;
				continue;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom link table; one value per feature, as in the product editor.
			$this->db->delete(
				$links,
				array(
					'id_product' => $id,
					'id_feature' => $feature->id(),
				),
				array( '%d', '%d' )
			);
			$done = false !== $this->db->insert(
				$links,
				array(
					'id_feature'       => $feature->id(),
					'id_product'       => $id,
					'id_feature_value' => $value->id(),
				),
				array( '%d', '%d', '%d' )
			) && $done;
			// phpcs:enable
		}

		return $done;
	}

	/**
	 * Replaces the product's store-wide discount (the one an earlier import made) with the one from the file.
	 *
	 * @param int                                                                         $id       Product.
	 * @param array{row:array<string,int|float|string>|null,errors:array<string,string>} $discount Specific price or its errors.
	 * @return string[]
	 */
	private function save_discount( int $id, array $discount ): array {
		if ( null === $discount['row'] ) {
			return array_values( $discount['errors'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; only the plain store-wide row of this product.
		$this->db->delete(
			SpecificPrice::table(),
			array(
				'id_product'             => $id,
				'id_specific_price_rule' => 0,
				'id_product_attribute'   => 0,
				'id_customer'            => 0,
				'id_group'               => 0,
				'id_country'             => 0,
				'id_currency'            => 0,
				'id_cart'                => 0,
				'from_quantity'          => 1,
			),
			array_fill( 0, 9, '%d' )
		);

		return ( new SpecificPrice( $discount['row'] ) )->save() ? array() : array( __( 'The discount could not be saved.', 'bs-store' ) );
	}

	/**
	 * Deletes the image rows of a product (the media-library files stay).
	 *
	 * @param int $id Product.
	 * @return string[]
	 */
	private function delete_images( int $id ): array {
		$done = true;
		foreach ( ( new ProductRepository( $this->db ) )->images( $id ) as $image ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; combinations no longer show a deleted image.
			$done = false !== $this->db->delete( $this->db->prefix . 'bs_store_product_attribute_image', array( 'id_image' => $image['id_image'] ), array( '%d' ) ) && $done;
			$done = ( new Image( array( 'id_image' => $image['id_image'] ) ) )->delete() && $done;
		}

		return $done ? array() : array( __( 'The old images could not be removed.', 'bs-store' ) );
	}
}
