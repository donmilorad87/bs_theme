<?php
/**
 * Product editor, Information tab: type, name, codes, status, visibility, options, condition, descriptions, tags.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\StockManagementPage;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\Tag;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\FriendlyUrl;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\StoreHtml;

/**
 * The tab a new product is first saved from.
 */
final class InformationTab implements TabInterface {

	public const TYPE_STANDARD = 0;
	public const TYPE_PACK     = 1;
	public const TYPE_VIRTUAL  = 2;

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
		return 'information';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Information', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 10;
	}

	/**
	 * Type of a product: pack, virtual or standard.
	 *
	 * @param Product $product Product.
	 */
	public static function type( Product $product ): int {
		if ( 1 === $product->get( 'cache_is_pack' ) ) {
			return self::TYPE_PACK;
		}

		return 1 === $product->get( 'is_virtual' ) ? self::TYPE_VIRTUAL : self::TYPE_STANDARD;
	}

	/**
	 * Type chosen in the posted form (Information is shown on every saved product), else the saved one.
	 *
	 * @param Product             $product Product.
	 * @param array<string,mixed> $input   Posted form.
	 */
	public static function posted_type( Product $product, array $input ): int {
		$type = isset( $input['type_product'] ) && is_scalar( $input['type_product'] ) ? (int) $input['type_product'] : self::type( $product );

		return in_array( $type, array( self::TYPE_PACK, self::TYPE_VIRTUAL ), true ) ? $type : self::TYPE_STANDARD;
	}

	/**
	 * Settings a new product starts with: the Home category, and warehouses when BS_FORCE_ASM_NEW_PRODUCT asks.
	 *
	 * @param Product $product New product.
	 */
	private function new_product_defaults( Product $product ): void {
		if ( 0 === $product->get( 'id_category_default' ) ) {
			$product->set( 'id_category_default', self::home_category() );
		}
		if ( '1' === $this->config->get( 'BS_ADVANCED_STOCK_MANAGEMENT', '0' ) && '1' === $this->config->get( 'BS_FORCE_ASM_NEW_PRODUCT', '0' ) ) {
			$product->set( 'advanced_stock_management', 1 );
		}
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$tags = $product->id() > 0 ? implode( ', ', ( new ProductRepository( $GLOBALS['wpdb'] ) )->tags( $product->id() ) ) : '';
		$old  = static fn( string $field ) => ProductPage::old( $field, $product->get( $field ) );
		echo '<table class="form-table" role="presentation">';
		ProductFields::select(
			__( 'Type', 'bs-store' ),
			'type_product',
			array(
				self::TYPE_STANDARD => __( 'Standard product', 'bs-store' ),
				self::TYPE_PACK     => __( 'Pack of existing products', 'bs-store' ),
				self::TYPE_VIRTUAL  => __( 'Virtual product (download or service)', 'bs-store' ),
			),
			ProductPage::old( 'type_product', self::type( $product ) ),
			__( 'A pack is sold as one product made of other products. A virtual product is not shipped.', 'bs-store' )
		);
		ProductFields::text( __( 'Name', 'bs-store' ), 'name', $old( 'name' ), '', 'large-text' );
		ProductFields::text( __( 'Reference', 'bs-store' ), 'reference', $old( 'reference' ), __( 'Your own product code (SKU).', 'bs-store' ) );
		ProductFields::text( __( 'EAN-13 or JAN barcode', 'bs-store' ), 'ean13', $old( 'ean13' ), __( 'The 13-digit number under the barcode (Europe, Japan).', 'bs-store' ) );
		ProductFields::text( __( 'UPC barcode', 'bs-store' ), 'upc', $old( 'upc' ), __( 'The 12-digit number under the barcode (USA, Canada).', 'bs-store' ) );
		ProductFields::checkbox( __( 'Enabled', 'bs-store' ), 'active', $old( 'active' ), __( 'Customers can see and buy this product.', 'bs-store' ) );
		$this->render_redirect( $product );
		ProductFields::select( __( 'Visibility', 'bs-store' ), 'visibility', self::visibilities(), $old( 'visibility' ), __( 'Where customers can find this product.', 'bs-store' ) );
		ProductFields::checkbox( __( 'Available for order', 'bs-store' ), 'available_for_order', $old( 'available_for_order' ), __( 'When off, the product is shown but cannot be bought.', 'bs-store' ) );
		ProductFields::checkbox( __( 'Show price', 'bs-store' ), 'show_price', $old( 'show_price' ), __( 'Always shown while the product is available for order.', 'bs-store' ) );
		ProductFields::checkbox( __( 'Online only', 'bs-store' ), 'online_only', $old( 'online_only' ), __( 'Shows "online only" on the product: not sold in your shops.', 'bs-store' ) );
		ProductFields::select( __( 'Condition', 'bs-store' ), 'condition', self::conditions(), $old( 'condition' ) );
		ProductFields::editor( __( 'Summary', 'bs-store' ), 'description_short', $old( 'description_short' ), $this->summary_help() );
		ProductFields::editor( __( 'Description', 'bs-store' ), 'description', $old( 'description' ) );
		ProductFields::text( __( 'Tags', 'bs-store' ), 'tags', ProductPage::old( 'tags', $tags ), __( 'Words customers may search for, separated by commas.', 'bs-store' ), 'large-text' );
		echo '</table>';
	}

	/**
	 * Reads the fields into the product's columns.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$text = static fn( string $field ): string => isset( $input[ $field ] ) && is_scalar( $input[ $field ] ) ? sanitize_text_field( (string) $input[ $field ] ) : '';
		$type = self::posted_type( $product, $input );
		foreach ( array( 'name', 'reference', 'ean13', 'upc' ) as $field ) {
			$product->set( $field, $text( $field ) );
		}
		foreach ( array( 'active', 'available_for_order', 'show_price', 'online_only' ) as $field ) {
			$product->set( $field, isset( $input[ $field ] ) ? 1 : 0 );
		}
		if ( 1 === $product->get( 'available_for_order' ) ) {
			$product->set( 'show_price', 1 );
		}
		$product->set( 'visibility', array_key_exists( $text( 'visibility' ), self::visibilities() ) ? $text( 'visibility' ) : 'both' );
		$product->set( 'condition', array_key_exists( $text( 'condition' ), self::conditions() ) ? $text( 'condition' ) : 'new' );
		$product->set( 'cache_is_pack', self::TYPE_PACK === $type ? 1 : 0 );
		$product->set( 'is_virtual', self::TYPE_VIRTUAL === $type ? 1 : 0 );
		foreach ( array( 'description_short', 'description' ) as $field ) {
			$product->set( $field, isset( $input[ $field ] ) && is_string( $input[ $field ] ) ? StoreHtml::clean( $input[ $field ], '1' === $this->config->get( 'BS_ALLOW_HTML_IFRAME', '0' ) ) : '' );
		}
		$redirect = $text( 'redirect_type' );
		$product->set( 'redirect_type', in_array( $redirect, array( '301', '302' ), true ) ? $redirect : '404' );
		$target = is_array( $input['id_product_redirected'] ?? null ) ? absint( reset( $input['id_product_redirected'] ) ) : 0;
		$product->set( 'id_product_redirected', '404' === $product->get( 'redirect_type' ) || $target === $product->id() ? 0 : $target );
		// BS_FORCE_FRIENDLY_PRODUCT: the friendly URL follows the name on every save.
		if ( '' === (string) $product->get( 'link_rewrite' ) || '1' === $this->config->get( 'BS_FORCE_FRIENDLY_PRODUCT', '0' ) ) {
			$product->set( 'link_rewrite', FriendlyUrl::make( (string) $product->get( 'name' ), '1' === $this->config->get( 'BS_ALLOW_ACCENTED_CHARS_URL', '1' ) ) );
		}
		if ( 0 === $product->id() ) {
			$this->new_product_defaults( $product );
		}

		return $this->errors( $product );
	}

	/**
	 * Saves the tags; a new product also goes into its default category.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$warehouse = (int) $this->config->get( 'BS_DEFAULT_WAREHOUSE_NEW_PRODUCT', '0' );
		// A new product (the form had no id) gets the default warehouse when the shop uses warehouses.
		if ( 0 === absint( $input['id'] ?? 0 ) && $warehouse > 0 && 1 === (int) $product->get( 'advanced_stock_management' ) ) {
			list( $manager ) = StockManagementPage::services( $this->config );
			$manager->set_location( $product->id(), 0, $warehouse, '' );
		}
		$ids = array();
		foreach ( self::tag_names( is_scalar( $input['tags'] ?? null ) ? (string) $input['tags'] : '' ) as $name ) {
			$found = Tag::paginate(
				array(
					'where'    => array( 'name' => $name ),
					'per_page' => 1,
				)
			)['rows'];
			$tag   = $found[0] ?? new Tag( array( 'name' => $name ) );
			if ( $tag->id() > 0 || $tag->save() ) {
				$ids[] = $tag->id();
			}
		}
		$done = Association::replace( 'product_tag', 'id_product', $product->id(), 'id_tag', $ids );
		$home = (int) $product->get( 'id_category_default' );
		if ( $home > 0 && array() === Association::ids( 'category_product', 'id_product', $product->id(), 'id_category' ) ) {
			$done = Association::replace( 'category_product', 'id_product', $product->id(), 'id_category', array( $home ) ) && $done;
		}

		return $done ? array() : array( 'tags' => __( 'The tags could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Tag names typed in the Tags field: comma-separated, trimmed, without duplicates or characters tags may not hold.
	 *
	 * @param string $typed Field value.
	 * @return string[]
	 */
	public static function tag_names( string $typed ): array {
		$names = array();
		foreach ( explode( ',', $typed ) as $name ) {
			$name = trim( sanitize_text_field( $name ) );
			if ( '' !== $name && mb_strlen( $name ) <= 32 && 1 === preg_match( '/^[^<>={}]*$/u', $name ) ) {
				$names[ mb_strtolower( $name ) ] ??= $name;
			}
		}

		return array_values( $names );
	}

	/**
	 * Checks the columns this tab sets.
	 *
	 * @param Product $product Product with the tab's columns set.
	 * @return array<string,string>
	 */
	private function errors( Product $product ): array {
		$errors = ProductPage::column_errors(
			$product,
			array(
				'name'      => __( 'Name', 'bs-store' ),
				'reference' => __( 'Reference', 'bs-store' ),
				'condition' => __( 'Condition', 'bs-store' ),
			)
		);
		if ( 1 !== preg_match( '/^[0-9]{0,13}$/', (string) $product->get( 'ean13' ) ) ) {
			$errors['ean13'] = __( 'The EAN-13 barcode may only hold up to 13 digits.', 'bs-store' );
		}
		if ( 1 !== preg_match( '/^[0-9]{0,12}$/', (string) $product->get( 'upc' ) ) ) {
			$errors['upc'] = __( 'The UPC barcode may only hold up to 12 digits.', 'bs-store' );
		}
		$limit = (int) $this->config->get( 'BS_PRODUCT_SHORT_DESC_LIMIT', '800' );
		if ( $limit > 0 && mb_strlen( wp_strip_all_tags( (string) $product->get( 'description_short' ) ) ) > $limit ) {
			/* translators: %d: number of characters. */
			$errors['description_short'] = sprintf( __( 'The summary may hold up to %d characters.', 'bs-store' ), $limit );
		}
		if ( '404' !== $product->get( 'redirect_type' ) && 0 === $product->get( 'id_product_redirected' ) && 0 === $product->get( 'active' ) ) {
			$errors['id_product_redirected'] = __( 'Choose the product visitors are sent to, or choose "Show a page not found".', 'bs-store' );
		}

		return $errors;
	}

	/**
	 * Where visitors of a disabled product go.
	 *
	 * @param Product $product Product being edited.
	 */
	private function render_redirect( Product $product ): void {
		ProductFields::select(
			__( 'When disabled', 'bs-store' ),
			'redirect_type',
			array(
				'404' => __( 'Show a page not found', 'bs-store' ),
				'301' => __( 'Send visitors to another product, for good (301)', 'bs-store' ),
				'302' => __( 'Send visitors to another product, for now (302)', 'bs-store' ),
			),
			ProductPage::old( 'redirect_type', $product->get( 'redirect_type' ) ),
			__( 'What visitors see when they open this product while it is disabled.', 'bs-store' )
		);
		$target = ProductPage::old( 'id_product_redirected', array( $product->get( 'id_product_redirected' ) ) );
		ProductFields::picker(
			__( 'Send them to', 'bs-store' ),
			'id_product_redirected',
			( new ProductRepository( $GLOBALS['wpdb'] ) )->labels( array_map( 'absint', (array) $target ) ),
			array(
				'single'  => true,
				'exclude' => $product->id(),
			)
		);
	}

	/**
	 * Help text of the summary, with the length limit.
	 */
	private function summary_help(): string {
		$limit = (int) $this->config->get( 'BS_PRODUCT_SHORT_DESC_LIMIT', '800' );

		/* translators: %d: number of characters. */
		return sprintf( __( 'Shown in product lists and at the top of the product page. Up to %d characters.', 'bs-store' ), $limit );
	}

	/**
	 * Visibility choices.
	 *
	 * @return array<string,string>
	 */
	private static function visibilities(): array {
		return array(
			'both'    => __( 'Everywhere', 'bs-store' ),
			'catalog' => __( 'Catalog only', 'bs-store' ),
			'search'  => __( 'Search only', 'bs-store' ),
			'none'    => __( 'Nowhere (only by its address)', 'bs-store' ),
		);
	}

	/**
	 * Condition choices.
	 *
	 * @return array<string,string>
	 */
	private static function conditions(): array {
		return array(
			'new'         => __( 'New', 'bs-store' ),
			'used'        => __( 'Used', 'bs-store' ),
			'refurbished' => __( 'Refurbished', 'bs-store' ),
		);
	}

	/**
	 * Id of the home category, where a new product goes first.
	 */
	private static function home_category(): int {
		$home = Category::paginate(
			array(
				'where'    => array( 'is_root_category' => 1 ),
				'per_page' => 1,
			)
		)['rows'];

		return isset( $home[0] ) ? $home[0]->id() : 0;
	}
}
