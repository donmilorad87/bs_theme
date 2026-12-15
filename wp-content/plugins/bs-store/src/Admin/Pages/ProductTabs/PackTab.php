<?php
/**
 * Product editor, Pack tab (pack products only): the products inside the pack and how many of each.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;

/**
 * Posted as pack_items[] and pack_quantity[] (same order). A pack cannot hold itself or another pack.
 * When the product stops being a pack its items are removed, as in thirty bees.
 */
final class PackTab implements TabInterface {

	/** Most products in one pack. */
	private const MAX_ITEMS = 100;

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
		return 'pack';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Pack', 'bs-store' );
	}

	/**
	 * Place in the tab bar: right after Prices.
	 */
	public function position(): int {
		return 22;
	}

	/**
	 * Prints the item picker. The tab is hidden unless the Type on the Information tab is "Pack".
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$posted = ProductPage::old( 'pack_items', null );
		$items  = null === $posted ? self::saved( $product->id() ) : self::posted(
			array(
				'pack_items'    => $posted,
				'pack_quantity' => ProductPage::old( 'pack_quantity', array() ),
			)
		);
		$chosen = ( new ProductRepository( $GLOBALS['wpdb'] ) )->labels( array_keys( $items ) );
		foreach ( $chosen as $index => $label ) {
			$chosen[ $index ]['quantity'] = $items[ $label['id'] ];
		}
		printf( '<div data-bs-store-only-type="%d">', (int) InformationTab::TYPE_PACK );
		echo '<table class="form-table" role="presentation">';
		ProductFields::picker(
			__( 'Products in the pack', 'bs-store' ),
			'pack_items',
			$chosen,
			array(
				'exclude'  => $product->id(),
				'quantity' => 'pack_quantity',
				'help'     => __( 'Search for each product and set how many of it the pack holds. A pack cannot hold another pack.', 'bs-store' ),
			)
		);
		ProductFields::select(
			__( 'Stock taken when a pack is sold', 'bs-store' ),
			'pack_stock_type',
			array(
				3 => __( 'As set under Preferences → Products', 'bs-store' ),
				0 => __( 'From the pack only', 'bs-store' ),
				1 => __( 'From the products in the pack only', 'bs-store' ),
				2 => __( 'From both', 'bs-store' ),
			),
			ProductPage::old( 'pack_stock_type', $product->get( 'pack_stock_type' ) )
		);
		echo '</table></div>';
	}

	/**
	 * Checks the items and reads the stock setting.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		if ( InformationTab::TYPE_PACK !== InformationTab::posted_type( $product, $input ) ) {
			return array();
		}
		$stock = absint( is_scalar( $input['pack_stock_type'] ?? null ) ? $input['pack_stock_type'] : 3 );
		$product->set( 'pack_stock_type', $stock <= 3 ? $stock : 3 );
		$items = self::posted( $input );
		if ( array() === $items ) {
			return array( 'pack_items' => __( 'Add at least one product to the pack.', 'bs-store' ) );
		}
		foreach ( array_keys( $items ) as $id ) {
			$item = Product::find( $id );
			if ( null === $item || $id === $product->id() || 1 === $item->get( 'cache_is_pack' ) ) {
				return array( 'pack_items' => __( 'A pack can only hold existing products that are not packs themselves.', 'bs-store' ) );
			}
		}

		return array();
	}

	/**
	 * Replaces the items (or removes them when the product is no longer a pack).
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bs_store_pack';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done  = false !== $wpdb->delete( $table, array( 'id_product_pack' => $product->id() ), array( '%d' ) );
		$items = InformationTab::TYPE_PACK === InformationTab::type( $product ) ? self::posted( $input ) : array();
		foreach ( $items as $id => $quantity ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $wpdb->insert(
				$table,
				array(
					'id_product_pack'           => $product->id(),
					'id_product_item'           => $id,
					'id_product_attribute_item' => 0,
					'quantity'                  => $quantity,
				),
				array( '%d', '%d', '%d', '%d' )
			) && $done;
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Saving the pack of product ' . $product->id() . ' failed: ' . $wpdb->last_error );
		}

		return $done ? array() : array( 'pack_items' => __( 'The pack could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Posted items: product id => quantity (at least 1); the same product twice adds up.
	 *
	 * @param array<string,mixed> $input Posted form.
	 * @return array<int,int>
	 */
	public static function posted( array $input ): array {
		$ids        = array_values( (array) ( $input['pack_items'] ?? array() ) );
		$quantities = array_values( (array) ( $input['pack_quantity'] ?? array() ) );
		$items      = array();
		foreach ( array_slice( $ids, 0, self::MAX_ITEMS ) as $index => $id ) {
			$id = absint( $id );
			if ( $id > 0 ) {
				$items[ $id ] = ( $items[ $id ] ?? 0 ) + max( 1, absint( $quantities[ $index ] ?? 1 ) );
			}
		}

		return $items;
	}

	/**
	 * Saved items: product id => quantity.
	 *
	 * @param int $id Pack id.
	 * @return array<int,int>
	 */
	private static function saved( int $id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id_product_item, quantity FROM %i WHERE id_product_pack = %d', $wpdb->prefix . 'bs_store_pack', $id ), ARRAY_A );

		return array_map( 'intval', array_column( is_array( $rows ) ? $rows : array(), 'quantity', 'id_product_item' ) );
	}
}
