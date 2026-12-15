<?php
/**
 * Product editor, Associations tab: categories (tree of checkboxes + default category), accessories, manufacturer.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Manufacturer;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;

/**
 * The default category is always one of the ticked categories (ticked for the owner when it was not).
 */
final class AssociationsTab implements TabInterface {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Tab id.
	 */
	public function slug(): string {
		return 'associations';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Associations', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 40;
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$repository = new ProductRepository( $GLOBALS['wpdb'] );
		$categories = self::categories();
		$ticked     = array_map( 'absint', (array) ProductPage::old( 'categories', $repository->categories( $product->id() ) ) );
		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Categories', 'bs-store' ) . '</th><td>';
		echo '<fieldset class="bs-store-product__tree" aria-describedby="bs-store-product-categories-help"><legend class="screen-reader-text">' . esc_html__( 'Categories', 'bs-store' ) . '</legend>';
		foreach ( $categories as $id => $label ) {
			printf(
				'<label><input type="checkbox" name="categories[]" value="%1$d"%2$s> %3$s</label><br>',
				(int) $id,
				checked( in_array( (int) $id, $ticked, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset><p class="description" id="bs-store-product-categories-help">' . esc_html__( 'Tick every category the product is listed in.', 'bs-store' ) . '</p></td></tr>';
		ProductFields::select( __( 'Default category', 'bs-store' ), 'id_category_default', $categories, ProductPage::old( 'id_category_default', $product->get( 'id_category_default' ) ), __( 'Used in the product address and breadcrumb. It is ticked above for you if it is not.', 'bs-store' ) );
		ProductFields::picker(
			__( 'Accessories', 'bs-store' ),
			'accessories',
			$repository->labels( array_map( 'absint', (array) ProductPage::old( 'accessories', Association::ids( 'accessory', 'id_product_1', $product->id(), 'id_product_2' ) ) ) ),
			array(
				'exclude' => $product->id(),
				'help'    => __( 'Products suggested with this one on its page.', 'bs-store' ),
			)
		);
		ProductFields::select( __( 'Manufacturer', 'bs-store' ), 'id_manufacturer', array( 0 => __( 'None', 'bs-store' ) ) + Manufacturer::options( 'name' ), ProductPage::old( 'id_manufacturer', $product->get( 'id_manufacturer' ) ) );
		echo '</table>';
	}

	/**
	 * Reads the default category and the manufacturer.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$categories   = self::categories();
		$default      = absint( is_scalar( $input['id_category_default'] ?? null ) ? $input['id_category_default'] : 0 );
		$manufacturer = absint( is_scalar( $input['id_manufacturer'] ?? null ) ? $input['id_manufacturer'] : 0 );
		$product->set( 'id_manufacturer', array_key_exists( $manufacturer, Manufacturer::options( 'name' ) ) ? $manufacturer : 0 );
		if ( ! array_key_exists( $default, $categories ) ) {
			return array( 'id_category_default' => __( 'Choose the default category.', 'bs-store' ) );
		}
		$product->set( 'id_category_default', $default );

		return array();
	}

	/**
	 * Saves categories and accessories.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$valid   = array_keys( self::categories() );
		$ticked  = array_values( array_intersect( array_map( 'absint', (array) ( $input['categories'] ?? array() ) ), $valid ) );
		$ticked  = array_values( array_unique( array_merge( $ticked, array( (int) $product->get( 'id_category_default' ) ) ) ) );
		$current = ( new ProductRepository( $GLOBALS['wpdb'] ) )->categories( $product->id() );
		$done    = $this->link_categories( $product->id(), array_diff( $ticked, $current ), array_diff( $current, $ticked ) );

		$accessories = array_diff( array_map( 'absint', (array) ( $input['accessories'] ?? array() ) ), array( $product->id() ) );
		if ( ! Association::replace( 'accessory', 'id_product_1', $product->id(), 'id_product_2', $accessories ) ) {
			return array( 'accessories' => __( 'The accessories could not be saved. Try again.', 'bs-store' ) );
		}

		return $done ? array() : array( 'categories' => __( 'The categories could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Categories a product can be in: every category but the hidden root, indented by level.
	 *
	 * @return array<int,string>
	 */
	private static function categories(): array {
		$roots = array_column( array_filter( Category::tree_rows(), static fn( array $row ): bool => 0 === (int) $row['id_parent'] ), 'id_category' );

		return array_diff_key( Category::options(), array_flip( array_map( 'intval', $roots ) ) );
	}

	/**
	 * Adds the product at the end of new categories and takes it out of the unticked ones; positions in kept categories stay.
	 *
	 * @param int   $id     Product id.
	 * @param int[] $add    Categories to add.
	 * @param int[] $remove Categories to leave.
	 */
	private function link_categories( int $id, array $add, array $remove ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'bs_store_category_product';
		$done  = true;
		foreach ( $remove as $category ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $wpdb->delete(
				$table,
				array(
					'id_category' => $category,
					'id_product'  => $id,
				),
				array( '%d', '%d' )
			) && $done;
		}
		foreach ( $add as $category ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; positions must be read fresh.
			$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM %i WHERE id_category = %d', $table, $category ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $wpdb->insert(
				$table,
				array(
					'id_category' => $category,
					'id_product'  => $id,
					'position'    => null === $last ? 0 : (int) $last + 1,
				),
				array( '%d', '%d', '%d' )
			) && $done;
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Saving the categories of product ' . $id . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
