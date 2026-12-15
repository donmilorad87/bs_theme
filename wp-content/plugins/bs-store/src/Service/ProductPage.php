<?php
/**
 * What the product page shows.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Product;

/**
 * Builds the product page view (see StorefrontPages for the common keys). The combinations with their attribute ids,
 * prices, images and availability go into 'picker', which the template prints as one JSON block for the picker script.
 */
final class ProductPage {

	/**
	 * Constructor.
	 *
	 * @param Configuration     $config    Store settings.
	 * @param ProductRepository $products  Products.
	 * @param CatalogRepository $catalog   Categories, brands.
	 * @param ProductPresenter  $presenter Prices and availability.
	 * @param StoreLinks        $links     Store URLs.
	 * @param StorefrontPages   $pages     Breadcrumb.
	 * @param PriceService      $prices    Prices (quantity discount steps).
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly ProductRepository $products,
		private readonly CatalogRepository $catalog,
		private readonly ProductPresenter $presenter,
		private readonly StoreLinks $links,
		private readonly StorefrontPages $pages,
		private readonly PriceService $prices
	) {}

	/**
	 * Product page view.
	 *
	 * @param Product $product An enabled product.
	 * @return array<string,mixed>
	 */
	public function view( Product $product ): array {
		$id     = $product->id();
		$picker = $this->picker( $product );
		$groups = $this->groups( $id );
		if ( '0' === (string) $this->config->get( 'BS_DISP_UNAVAILABLE_ATTR', '1' ) ) {
			list( $groups, $picker ) = self::hide_sold_out( $groups, $picker );
		}
		$default = $picker['default'];
		$name    = StoreText::get( (string) $product->get( 'name' ) );
		$url     = $this->links->product( $id );
		$images  = $this->products->images( $id );
		$prices  = $this->presenter->price_block( $product, $default );
		$state   = $this->presenter->availability_of( $product, $default );

		$view = array(
			'template'            => 'product',
			'id'                  => $id,
			'title'               => $name,
			'reference'           => (string) $product->get( 'reference' ),
			'condition'           => $this->condition( $product ),
			'description_short'   => StoreText::get( (string) $product->get( 'description_short' ) ),
			'description'         => StoreText::get( (string) $product->get( 'description' ) ),
			'images'              => $images,
			'availability'        => $state,
			'minimal_quantity'    => max( 1, (int) $product->get( 'minimal_quantity' ) ),
			'default_combination' => $default,
			'online_only'         => 1 === (int) $product->get( 'online_only' ),
			'on_sale'             => 1 === (int) $product->get( 'on_sale' ),
			'can_buy'             => $state['orderable'] && $prices['show_price'],
			'customizable'        => (int) $product->get( 'customizable' ),
			'customization'       => array_map(
				static fn( array $field ): array => array( 'name' => StoreText::get( $field['name'] ) ) + $field,
				$this->products->customization_fields( $id )
			),
			'quantity_discounts'  => $this->quantity_discounts( $product, $default ),
			// BS_DISPLAY_DISCOUNT_PRICE: the discount table shows the new unit price instead of the saving.
			'discount_as_price'   => '1' === $this->config->get( 'BS_DISPLAY_DISCOUNT_PRICE', '0' ),
			'features'            => $this->features( $id ),
			'attachments'         => $this->attachments( $id ),
			'accessories'         => $this->presenter->cards( $this->products->accessories( $id ) ),
			'pack'                => $this->pack( $product ),
			'groups'              => $groups,
			'picker'              => $picker,
			'manufacturer'        => $this->manufacturer( $product ),
			'canonical'           => $url,
			'breadcrumb'          => $this->breadcrumb( $product, $name, $url ),
			'meta_title'          => StoreText::get( (string) $product->get( 'meta_title' ) ),
			'meta_description'    => StoreText::get( (string) $product->get( 'meta_description' ) ),
			'image'               => $images[0]['id_attachment'] ?? 0,
			'og_type'             => 'product',
			'noindex'             => false,
		) + $prices;

		$view['schema'] = array( $this->schema( $view ) );

		return $view;
	}

	/**
	 * Leaves out sold-out combinations (out of stock, no backorders) and the attribute values only they use, as thirty
	 * bees does when "show variants that are out of stock" (BS_DISP_UNAVAILABLE_ATTR) is off. When every combination is
	 * sold out nothing is left out, so the page still shows the product as out of stock.
	 *
	 * @param array<int,array<string,mixed>>                                   $groups Attribute groups (groups()).
	 * @param array{default:int,combinations:array<int,array<string,mixed>>} $picker Picker data (picker()).
	 * @return array{0:array<int,array<string,mixed>>,1:array{default:int,combinations:array<int,array<string,mixed>>}}
	 */
	public static function hide_sold_out( array $groups, array $picker ): array {
		$kept = array_values( array_filter( $picker['combinations'], static fn( array $row ): bool => 'out_of_stock' !== $row['availability']['state'] ) );
		if ( array() === $kept || count( $kept ) === count( $picker['combinations'] ) ) {
			return array( $groups, $picker );
		}
		$used = array_flip( array_merge( ...array_map( static fn( array $row ): array => $row['attributes'], $kept ) ) );
		foreach ( $groups as $index => $group ) {
			$groups[ $index ]['values'] = array_values( array_filter( $group['values'], static fn( array $value ): bool => isset( $used[ $value['id'] ] ) ) );
		}
		$ids = array_column( $kept, 'id' );

		return array(
			array_values( array_filter( $groups, static fn( array $group ): bool => array() !== $group['values'] ) ),
			array(
				'default'      => in_array( $picker['default'], $ids, true ) ? $picker['default'] : $ids[0],
				'combinations' => $kept,
			),
		);
	}

	/**
	 * Data of the combination picker: every combination with its attribute ids, price, reference, images and availability.
	 *
	 * @param Product $product Product.
	 * @return array{default:int,combinations:array<int,array<string,mixed>>}
	 */
	private function picker( Product $product ): array {
		$id     = $product->id();
		$images = $this->products->combination_images( $id );
		$out    = array();
		foreach ( $this->products->combinations( $id ) as $row ) {
			$ipa   = (int) $row['id_product_attribute'];
			$price = $this->presenter->price_block( $product, $ipa );
			$out[] = array(
				'id'               => $ipa,
				'attributes'       => array_map( 'intval', (array) $row['attributes'] ),
				'reference'        => '' !== (string) $row['reference'] ? (string) $row['reference'] : (string) $product->get( 'reference' ),
				'price'            => $price['price_formatted'],
				'old_price'        => $price['old_price_formatted'],
				'reduction'        => $price['reduction'],
				'images'           => $images[ $ipa ] ?? array(),
				'availability'     => $this->presenter->availability_of( $product, $ipa ),
				'minimal_quantity' => max( 1, (int) $row['minimal_quantity'] ),
			);
		}

		return array(
			'default'      => (int) $product->get( 'cache_default_attribute' ),
			'combinations' => $out,
		);
	}

	/**
	 * Attribute groups of the combinations, each with its values, for the selectors.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{id:int,name:string,type:string,values:array<int,array{id:int,name:string,color:string}>}>
	 */
	private function groups( int $id ): array {
		$groups = array();
		foreach ( $this->products->attribute_values( $id ) as $row ) {
			$group = $row['id_attribute_group'];
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array(
					'id'     => $group,
					'name'   => StoreText::get( $row['group_name'] ),
					'type'   => $row['group_type'],
					'values' => array(),
				);
			}
			$groups[ $group ]['values'][] = array(
				'id'    => $row['id_attribute'],
				'name'  => StoreText::get( $row['name'] ),
				'color' => 1 === preg_match( '/^#[0-9a-fA-F]{3,8}$/', $row['color'] ) ? $row['color'] : '',
			);
		}

		return array_values( $groups );
	}

	/**
	 * Quantity discount steps with the unit price at each step.
	 *
	 * @param Product $product Product.
	 * @param int     $default_combination Default combination.
	 * @return array<int,array{quantity:int,price:string,saving:string}>
	 */
	private function quantity_discounts( Product $product, int $default_combination ): array {
		if ( ! $this->presenter->shows_price( $product ) ) {
			return array();
		}
		$steps = array();
		foreach ( $this->prices->quantity_discounts( $product->id() ) as $row ) {
			$quantity = (int) $row['from_quantity'];
			if ( $quantity <= 1 ) {
				continue;
			}
			$price   = $this->presenter->price_block( $product, (int) $row['id_product_attribute'] > 0 ? (int) $row['id_product_attribute'] : $default_combination, $quantity );
			$steps[] = array(
				'quantity' => $quantity,
				'price'    => $price['price_formatted'],
				'saving'   => $price['reduction'],
			);
		}

		return $steps;
	}

	/**
	 * Feature name / value pairs.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{name:string,value:string}>
	 */
	private function features( int $id ): array {
		return array_map(
			static fn( array $row ): array => array(
				'name'  => StoreText::get( $row['name'] ),
				'value' => StoreText::get( $row['value'] ),
			),
			$this->products->features( $id )
		);
	}

	/**
	 * Documents to download, with their media-library URL.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{name:string,description:string,url:string,size:int}>
	 */
	private function attachments( int $id ): array {
		$out = array();
		foreach ( $this->products->attachments( $id ) as $row ) {
			$url = wp_get_attachment_url( $row['file'] );
			if ( false === $url ) {
				continue;
			}
			$out[] = array(
				'name'        => StoreText::get( $row['name'] ),
				'description' => StoreText::get( $row['description'] ),
				'url'         => $url,
				'size'        => $row['file_size'],
			);
		}

		return $out;
	}

	/**
	 * Products in the pack, with links to those still sold.
	 *
	 * @param Product $product Product.
	 * @return array<int,array{name:string,url:string,quantity:int}>
	 */
	private function pack( Product $product ): array {
		if ( 1 !== (int) $product->get( 'cache_is_pack' ) ) {
			return array();
		}

		return array_map(
			fn( array $item ): array => array(
				'name'     => StoreText::get( $item['name'] ),
				'url'      => 1 === $item['active'] ? $this->links->product( $item['id_product'], $item['id_product_attribute'] ) : '',
				'quantity' => $item['quantity'],
			),
			$this->products->pack_items( $product->id() )
		);
	}

	/**
	 * Brand name and page.
	 *
	 * @param Product $product Product.
	 * @return array{name:string,url:string}|null
	 */
	private function manufacturer( Product $product ): ?array {
		$row = $this->catalog->brand( 'manufacturer', (int) $product->get( 'id_manufacturer' ) );

		return null === $row || 1 !== (int) $row['active'] ? null : array(
			'name' => StoreText::get( (string) $row['name'] ),
			'url'  => $this->links->manufacturer( (int) $row['id_manufacturer'] ),
		);
	}

	/**
	 * Condition label, '' when the shop hides it (BS_SHOW_CONDITION).
	 *
	 * @param Product $product Product.
	 * @return array{value:string,label:string}
	 */
	private function condition( Product $product ): array {
		$value  = (string) $product->get( 'condition' );
		$labels = array(
			'new'         => __( 'New', 'bs-store' ),
			'used'        => __( 'Used', 'bs-store' ),
			'refurbished' => __( 'Refurbished', 'bs-store' ),
		);

		return array(
			'value' => $value,
			'label' => '1' === $this->config->get( 'BS_SHOW_CONDITION', '1' ) ? ( $labels[ $value ] ?? '' ) : '',
		);
	}

	/**
	 * Breadcrumb through the default category.
	 *
	 * @param Product $product Product.
	 * @param string  $name    Product name.
	 * @param string  $url     Product URL.
	 * @return array<int,array{label:string,url:string}>
	 */
	private function breadcrumb( Product $product, string $name, string $url ): array {
		$tail = array();
		foreach ( $this->catalog->chain( (int) $product->get( 'id_category_default' ) ) as $row ) {
			if ( (int) $row['level_depth'] > 1 && 1 === (int) $row['active'] ) {
				$tail[] = array(
					'label' => StoreText::get( (string) $row['name'] ),
					'url'   => $this->links->category( (int) $row['id_category'] ),
				);
			}
		}
		$tail[] = array(
			'label' => $name,
			'url'   => $url,
		);

		return $this->pages->crumbs( $tail );
	}

	/**
	 * Schema.org Product node.
	 *
	 * @param array<string,mixed> $view Product view.
	 * @return array<string,mixed>
	 */
	private function schema( array $view ): array {
		$currency = Currency::find( (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '0' ) );
		$images   = array();
		foreach ( $view['images'] as $image ) {
			$src = wp_get_attachment_image_url( $image['id_attachment'], 'large' );
			if ( false !== $src ) {
				$images[] = $src;
			}
		}

		return StoreSchema::product(
			array(
				'url'         => $view['canonical'],
				'name'        => $view['title'],
				'description' => '' !== $view['description_short'] ? $view['description_short'] : $view['description'],
				'sku'         => $view['reference'],
				'images'      => $images,
				'brand'       => $view['manufacturer']['name'] ?? '',
				'condition'   => $view['condition']['value'],
				'price'       => $view['price'],
				'currency'    => null === $currency ? '' : (string) $currency->get( 'iso_code' ),
				'state'       => $view['availability']['state'],
				'show_price'  => $view['show_price'] && null !== $currency,
			)
		);
	}
}
