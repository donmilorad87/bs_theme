<?php
/**
 * A seller's products: they are normal store products (catalogue, cart, prices, taxes, stock, combinations, images all
 * the store's own), owned through bs_store_mp_product and switched on or off by the marketplace rules.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

use BlazingSun\Store\Admin\Pages\ProductTabs\SeoTab;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\AttributeGroup;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Image;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\TaxRulesGroup;
use BlazingSun\Store\Service\CategoryTree;
use BlazingSun\Store\Service\CombinationService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\SpecificPriceRuleApplier;
use BlazingSun\Store\Service\StockService;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerCategory;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use wpdb;

/**
 * Business logic only: the controllers check who is asking (SellerAccess) before calling in.
 */
final class SellerProducts {

	/** Most images a product may have. */
	public const MAX_IMAGES = 10;

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db      WordPress database.
	 * @param Configuration $config  Store settings.
	 * @param StockService  $stock   Store quantities.
	 * @param MediaUploads  $uploads Image uploads.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly StockService $stock,
		private readonly MediaUploads $uploads
	) {}

	/**
	 * Choices of the product form: open categories, tax rules, allowed types, attribute values and their groups.
	 *
	 * @return array<string,mixed>
	 */
	public function context(): array {
		$open       = array_filter( SellerCategory::all(), static fn( array $c ): bool => $c['open'] );
		$categories = array_intersect_key( CategoryTree::options( Category::tree_rows() ), $open );
		$groups     = array();
		$labels     = array();
		$group_name = array_map( static fn( string $n ): string => StoreText::get( $n ), AttributeGroup::options( 'name' ) );
		foreach ( Attribute::paginate( array( 'per_page' => 2000 ) )['rows'] as $value ) {
			$group                            = (int) $value->get( 'id_attribute_group' );
			$groups[ $value->id() ]           = $group;
			$labels[ $group ][ $value->id() ] = StoreText::get( (string) $value->get( 'name' ) );
		}

		return array(
			'categories'  => array_map( static fn( string $n ): string => StoreText::get( $n ), $categories ),
			'taxes'       => TaxRulesGroup::options( 'name' ),
			'types'       => (string) $this->config->get( 'BS_MP_PRODUCT_TYPES', 'both' ),
			'groups'      => $groups,
			'group_names' => $group_name,
			'values'      => $labels,
			'exchange'    => '1' === $this->config->get( 'BS_MP_EXCHANGE', '1' ),
		);
	}

	/**
	 * Number of products of a seller.
	 *
	 * @param Seller $seller Seller.
	 */
	public function count( Seller $seller ): int {
		return SellerProduct::paginate(
			array(
				'where'    => array( 'id_seller' => $seller->id() ),
				'per_page' => 1,
			)
		)['total'];
	}

	/**
	 * Creates or updates a seller's product from the form.
	 *
	 * @param Seller              $seller Seller (checked by the caller: active, and owner of $owned).
	 * @param SellerProduct|null  $owned  Ownership row of the product changed, null for a new one.
	 * @param array<string,mixed> $input  Posted form.
	 * @param array<int,array<string,mixed>> $files Uploaded images (MediaUploads::files()).
	 * @return array{id:int,saved:bool,errors:array<string,string>} saved: the product was written (errors may still name
	 *         images or a combination that were not).
	 */
	public function save( Seller $seller, ?SellerProduct $owned, array $input, array $files ): array {
		$context = $this->context();
		$read    = ProductInput::parse( $input, $context );
		if ( null === $owned && $this->count( $seller ) >= (int) $this->config->get( 'BS_MP_MAX_PRODUCTS', '100' ) ) {
			$read['errors']['form'] = __( 'Your shop has reached the largest number of products allowed. Remove a product first.', 'bs-store-marketplace' );
		}
		$product = null === $owned ? new Product() : Product::find( (int) $owned->get( 'id_product' ) );
		if ( null === $product ) {
			$read['errors']['form'] = __( 'This product no longer exists.', 'bs-store-marketplace' );
		}
		if ( array() !== $read['errors'] || null === $product ) {
			return array(
				'id'     => null === $owned ? 0 : (int) $owned->get( 'id_product' ),
				'saved'  => false,
				'errors' => $read['errors'],
			);
		}
		$owned ??= new SellerProduct(
			array(
				'id_seller' => $seller->id(),
				'status'    => SellerRules::first_moderation( '1' === $this->config->get( 'BS_MP_MODERATION', '0' ) ),
			)
		);
		$owned->set( 'seller_active', $read['values']['active'] );
		$owned->set( 'exchange_open', empty( $input['exchange_open'] ) ? 0 : 1 );
		if ( SellerRules::REJECTED_PRODUCT === $owned->get( 'status' ) ) {
			// A rejected product the seller changed goes back to the queue.
			$owned->set( 'status', SellerRules::PENDING_REVIEW );
		}
		if ( ! $this->write_product( $product, $read['values'], SellerRules::product_live( (string) $seller->get( 'status' ), (string) $owned->get( 'status' ), 1 === $read['values']['active'] ) ) ) {
			return array(
				'id'     => $product->id(),
				'saved'  => false,
				'errors' => array( 'form' => __( 'The product could not be saved. Please try again.', 'bs-store-marketplace' ) ),
			);
		}
		$owned->set( 'id_product', $product->id() );
		$errors  = $owned->save() ? array() : array( 'form' => __( 'The product could not be saved. Please try again.', 'bs-store-marketplace' ) );
		$errors += $this->write_stock( $product->id(), $read );
		$errors += $this->write_images( $seller, $product, $input, $files );
		( new SpecificPriceRuleApplier( $this->db ) )->apply_to_product( $product->id() );
		do_action( 'bs_store_catalog_changed' );

		return array(
			'id'     => $product->id(),
			'saved'  => true,
			'errors' => $errors,
		);
	}

	/**
	 * Writes the store product and its category.
	 *
	 * @param Product                        $product Product.
	 * @param array<string,int|float|string> $values  Checked values.
	 * @param bool                           $live    Whether it is shown and sold.
	 */
	private function write_product( Product $product, array $values, bool $live ): bool {
		$new = 0 === $product->id();
		foreach ( array( 'name', 'description_short', 'description', 'price', 'id_tax_rules_group' ) as $column ) {
			$product->set( $column, $values[ $column ] );
		}
		$product->set( 'id_category_default', $values['id_category'] );
		$product->set( 'is_virtual', 'virtual' === $values['type'] ? 1 : 0 );
		$product->set( 'active', $live ? 1 : 0 );
		if ( $new ) {
			$product->set( 'link_rewrite', SeoTab::rewrite( (string) $values['name'] ) );
			$product->set( 'available_for_order', 1 );
			$product->set( 'show_price', 1 );
			$product->set( 'visibility', 'both' );
			$product->set( 'condition', 'new' );
		}
		if ( '' === (string) $product->get( 'link_rewrite' ) ) {
			$product->set( 'link_rewrite', 'product' );
		}
		if ( ! $product->save() ) {
			return false;
		}

		return Association::replace( 'category_product', 'id_product', $product->id(), 'id_category', array( (int) $values['id_category'] ) );
	}

	/**
	 * Quantity of a simple product, or the combinations: new one, quantities, removals.
	 *
	 * @param int                 $id_product Product.
	 * @param array<string,mixed> $read       ProductInput::parse() result.
	 * @return array<string,string>
	 */
	private function write_stock( int $id_product, array $read ): array {
		$combos   = new CombinationService( $this->db, $this->stock );
		$existing = $combos->existing( $id_product );
		$done     = true;
		foreach ( array_intersect( $read['delete'], array_keys( $existing ) ) as $id ) {
			$done = $combos->delete( $id_product, (int) $id ) && $done;
		}
		foreach ( array_intersect_key( $read['combinations'], $existing ) as $id => $quantity ) {
			$done = $this->stock->set_quantity( $id_product, (int) $id, (int) $quantity ) && $done;
		}
		$errors = array();
		if ( null !== $read['combination'] ) {
			$combination = new Combination( array( 'price' => $read['combination']['price'] ) );
			$problem     = $combos->save( $combination, $id_product, $read['combination']['attributes'], array(), $read['combination']['quantity'], false );
			if ( '' !== $problem ) {
				$errors['combination_attributes'] = 'exists' === $problem ? __( 'This product already has a combination with these values.', 'bs-store-marketplace' ) : __( 'The combination could not be added. Choose at most one value of each attribute.', 'bs-store-marketplace' );
			}
		}
		if ( array() === $combos->existing( $id_product ) ) {
			$done = $this->stock->set_quantity( $id_product, 0, (int) $read['values']['quantity'] ) && $done;
		}

		return $done ? $errors : $errors + array( 'quantity' => __( 'The quantities could not be saved. Please try again.', 'bs-store-marketplace' ) );
	}

	/**
	 * Removes ticked images and adds the uploaded ones.
	 *
	 * @param Seller                         $seller  Seller (owner of uploaded files).
	 * @param Product                        $product Product.
	 * @param array<string,mixed>            $input   Posted form (image_delete[]).
	 * @param array<int,array<string,mixed>> $files   Uploads.
	 * @return array<string,string>
	 */
	private function write_images( Seller $seller, Product $product, array $input, array $files ): array {
		$repo   = new ProductRepository( $this->db );
		$remove = array_map( 'absint', is_array( $input['image_delete'] ?? null ) ? $input['image_delete'] : array() );
		foreach ( $repo->images( $product->id() ) as $image ) {
			if ( in_array( $image['id_image'], $remove, true ) ) {
				$this->remove_image( $image['id_image'], $image['id_attachment'], (int) $seller->get( 'id_user' ) );
			}
		}
		$left   = $repo->images( $product->id() );
		$errors = array();
		foreach ( array_slice( $files, 0, max( 0, self::MAX_IMAGES - count( $left ) ) ) as $index => $file ) {
			$kept = $this->uploads->keep( $file, (string) $product->get( 'name' ) );
			if ( ! is_int( $kept ) ) {
				$errors['images'] = MediaUploads::message( $kept, (int) $this->config->get( 'BS_MP_IMAGE_MAX_KB', '4096' ) );
				continue;
			}
			$image = new Image(
				array(
					'id_product'    => $product->id(),
					'id_attachment' => $kept,
					'position'      => count( $left ) + $index + 1,
					'cover'         => array() === $left && 0 === $index ? 1 : 0,
					'legend'        => mb_substr( (string) $product->get( 'name' ), 0, 128 ),
				)
			);
			if ( ! $image->save() ) {
				$errors['images'] = MediaUploads::message( 'failed', 0 );
			}
		}
		if ( count( $files ) > self::MAX_IMAGES - count( $left ) ) {
			/* translators: %d: most images per product. */
			$errors['images'] = sprintf( __( 'A product can have up to %d images; the others were not added.', 'bs-store-marketplace' ), self::MAX_IMAGES );
		}
		$this->repair_cover( $product->id() );

		return $errors;
	}

	/**
	 * Removes one image of a product (row, combination links and the file the seller uploaded).
	 *
	 * @param int $id_image      Image row.
	 * @param int $id_attachment Its media-library file.
	 * @param int $id_user       Seller's user.
	 */
	private function remove_image( int $id_image, int $id_attachment, int $id_user ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; combinations no longer show a removed image.
		$this->db->delete( $this->db->prefix . 'bs_store_product_attribute_image', array( 'id_image' => $id_image ), array( '%d' ) );
		if ( ( new Image( array( 'id_image' => $id_image ) ) )->delete() ) {
			MediaUploads::discard( $id_attachment, $id_user );
		}
	}

	/**
	 * Makes the first image the cover when no image is.
	 *
	 * @param int $id_product Product.
	 */
	private function repair_cover( int $id_product ): void {
		$images = ( new ProductRepository( $this->db ) )->images( $id_product );
		if ( array() !== $images && array() === array_filter( array_column( $images, 'cover' ) ) ) {
			$cover = Image::find( $images[0]['id_image'] );
			$cover?->set( 'cover', 1 );
			$cover?->save();
		}
	}

	/**
	 * Deletes a seller's product; one that was ordered is only switched off (old orders keep showing it).
	 *
	 * @param Seller        $seller Seller (owner, checked by the caller).
	 * @param SellerProduct $owned  Ownership row.
	 * @return string deleted | disabled | failed
	 */
	public function remove( Seller $seller, SellerProduct $owned ): string {
		$id      = (int) $owned->get( 'id_product' );
		$product = Product::find( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$ordered = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d', $this->db->prefix . 'bs_store_order_detail', $id ) ) > 0;
		if ( null === $product || $ordered ) {
			$owned->set( 'seller_active', 0 );
			$done = $owned->save() && $this->sync( $owned, $seller );

			return $done ? 'disabled' : 'failed';
		}
		foreach ( ( new ProductRepository( $this->db ) )->images( $id ) as $image ) {
			MediaUploads::discard( $image['id_attachment'], (int) $seller->get( 'id_user' ) );
		}
		$done = $product->delete() && $owned->delete();
		do_action( 'bs_store_catalog_changed' );
		if ( ! $done ) {
			Log::write( 'Deleting product ' . $id . ' of seller ' . $seller->id() . ' failed.' );
		}

		return $done ? 'deleted' : 'failed';
	}

	/**
	 * Switches the store product on or off by the marketplace rules (seller active, approved, seller's switch).
	 *
	 * @param SellerProduct $owned  Ownership row.
	 * @param Seller|null   $seller Its seller (loaded when null).
	 */
	public function sync( SellerProduct $owned, ?Seller $seller = null ): bool {
		$seller ??= Seller::find( (int) $owned->get( 'id_seller' ) );
		$live     = null !== $seller && SellerRules::product_live( (string) $seller->get( 'status' ), (string) $owned->get( 'status' ), 1 === (int) $owned->get( 'seller_active' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one column.
		$done = false !== $this->db->update( Product::table(), array( 'active' => $live ? 1 : 0 ), array( 'id_product' => (int) $owned->get( 'id_product' ) ), array( '%d' ), array( '%d' ) );
		do_action( 'bs_store_catalog_changed' );

		return $done;
	}

	/**
	 * Applies the rules to every product of a seller (after the seller's status changed).
	 *
	 * @param Seller $seller Seller.
	 */
	public function sync_seller( Seller $seller ): bool {
		$done = true;
		foreach ( SellerProduct::paginate(
			array(
				'where'    => array( 'id_seller' => $seller->id() ),
				'per_page' => 5000,
			)
		)['rows'] as $owned ) {
			$done = $this->sync( $owned, $seller ) && $done;
		}

		return $done;
	}

	/**
	 * A product as the seller's form and the API show it.
	 *
	 * @param SellerProduct $owned Ownership row.
	 * @return array<string,mixed>|null Null when the store product is gone.
	 */
	public function view( SellerProduct $owned ): ?array {
		$id      = (int) $owned->get( 'id_product' );
		$product = Product::find( $id );
		if ( null === $product ) {
			return null;
		}
		$repo   = new ProductRepository( $this->db );
		$combos = array();
		foreach ( $repo->combinations( $id ) as $row ) {
			$combos[] = array(
				'id'         => (int) $row['id_product_attribute'],
				'attributes' => array_map( 'intval', $row['attributes'] ),
				'price'      => (float) $row['price'],
				'quantity'   => $this->stock->quantity( $id, (int) $row['id_product_attribute'] ),
			);
		}

		return array(
			'id'                 => $id,
			'name'               => StoreText::get( (string) $product->get( 'name' ) ),
			'description_short'  => (string) $product->get( 'description_short' ),
			'description'        => (string) $product->get( 'description' ),
			'id_category'        => (int) $product->get( 'id_category_default' ),
			'price'              => (float) $product->get( 'price' ),
			'id_tax_rules_group' => (int) $product->get( 'id_tax_rules_group' ),
			'quantity'           => $this->stock->quantity( $id, 0 ),
			'active'             => (int) $owned->get( 'seller_active' ),
			'exchange_open'      => (int) $owned->get( 'exchange_open' ),
			'live'               => 1 === (int) $product->get( 'active' ),
			'type'               => 1 === (int) $product->get( 'is_virtual' ) ? 'virtual' : 'standard',
			'status'             => (string) $owned->get( 'status' ),
			'status_reason'      => (string) $owned->get( 'status_reason' ),
			'combinations'       => $combos,
			'images'             => array_map(
				static fn( array $image ): array => array(
					'id'    => $image['id_image'],
					'url'   => (string) ( bs_store_image_src( $image['id_attachment'], 'home' )['url'] ?? '' ),
					'cover' => 1 === $image['cover'],
				),
				$repo->images( $id )
			),
			'url'                => bs_store_links()->product( $id ),
		);
	}
}
