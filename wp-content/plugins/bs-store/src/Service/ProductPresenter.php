<?php
/**
 * What the storefront shows of a product: prices, flags, availability, link — ready for the templates.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Product;

/**
 * Prices use the default context (the visitors' group, default country and currency), so a catalogue page is the same
 * for every anonymous visitor and the theme's static HTML cache can keep it. Texts are not escaped here.
 */
final class ProductPresenter {

	/**
	 * Constructor.
	 *
	 * @param PriceService      $prices   Prices.
	 * @param StockService      $stock    Stock.
	 * @param ProductRepository $products Products.
	 * @param StoreLinks        $links    Store URLs.
	 * @param Configuration     $config   Store settings.
	 */
	public function __construct(
		private readonly PriceService $prices,
		private readonly StockService $stock,
		private readonly ProductRepository $products,
		private readonly StoreLinks $links,
		private readonly Configuration $config
	) {}

	/**
	 * Cards of a list of products (one query for all cover images).
	 *
	 * @param Product[] $products Products.
	 * @return array<int,array<string,mixed>>
	 */
	public function cards( array $products ): array {
		$covers = $this->products->covers( array_map( static fn( Product $p ): int => $p->id(), $products ) );

		return array_map( fn( Product $p ): array => $this->card( $p, $covers[ $p->id() ] ?? 0 ), $products );
	}

	/**
	 * One product card: id, name, url, image, prices, flags, availability and whether it can go straight into the cart.
	 *
	 * @param Product $product Product.
	 * @param int     $image   Media-library id of the cover, 0 for none.
	 * @return array<string,mixed>
	 */
	public function card( Product $product, int $image ): array {
		$id           = $product->id();
		$combination  = (int) $product->get( 'cache_default_attribute' );
		$availability = $this->availability_of( $product, $combination );

		return array(
			'id'               => $id,
			'name'             => StoreText::get( (string) $product->get( 'name' ) ),
			'url'              => $this->links->product( $id ),
			'image'            => $image,
			'is_new'           => self::is_new( (string) $product->get( 'date_add' ), (int) $this->config->get( 'BS_NB_DAYS_NEW_PRODUCT', '20' ), current_time( 'mysql' ) ),
			'on_sale'          => 1 === (int) $product->get( 'on_sale' ),
			'has_combinations' => $combination > 0,
			// BS_ATTRIBUTE_CATEGORY_DISPLAY: lists show a "Choose options" button for products with combinations.
			'options_button'   => $combination > 0 && '1' === $this->config->get( 'BS_ATTRIBUTE_CATEGORY_DISPLAY', '1' ),
			'minimal_quantity' => max( 1, (int) $product->get( 'minimal_quantity' ) ),
			'availability'     => $availability,
			'can_add'          => 0 === $combination && $availability['orderable'] && $this->shows_price( $product ) && 2 !== (int) $product->get( 'customizable' ),
		) + $this->price_block( $product, $combination );
	}

	/**
	 * Price, old price and reduction label of a product or combination; empty prices when prices are hidden.
	 *
	 * @param Product $product              Product.
	 * @param int     $id_product_attribute Combination, 0 for none.
	 * @param int     $quantity             Quantity (for quantity discounts).
	 * @return array{show_price:bool,price:float,price_formatted:string,old_price_formatted:string,reduction:string}
	 */
	public function price_block( Product $product, int $id_product_attribute, int $quantity = 1 ): array {
		if ( ! $this->shows_price( $product ) ) {
			return array(
				'show_price'          => false,
				'price'               => 0.0,
				'price_formatted'     => '',
				'old_price_formatted' => '',
				'reduction'           => '',
			);
		}
		$result = $this->prices->price( $product->id(), $id_product_attribute, $quantity );
		$price  = $result->price();
		$old    = PriceContext::DISPLAY_TAX_EXCL === $result->price_display_method ? $result->without_reduction_excl : $result->without_reduction_incl;
		$cut    = PriceContext::DISPLAY_TAX_EXCL === $result->price_display_method ? $result->reduction_excl : $result->reduction_incl;

		return array(
			'show_price'          => true,
			'price'               => $price,
			'price_formatted'     => $this->prices->format( $price ),
			'old_price_formatted' => $old > $price + 0.000001 ? $this->prices->format( $old ) : '',
			'reduction'           => self::reduction_label( $result->specific_price, $cut, fn( float $amount ): string => $this->prices->format( $amount ) ),
		);
	}

	/**
	 * Availability of a product or one of its combinations for one unit.
	 *
	 * @param Product $product              Product.
	 * @param int     $id_product_attribute Combination, 0 for the product.
	 * @return array{state:string,text:string,orderable:bool}
	 */
	public function availability_of( Product $product, int $id_product_attribute ): array {
		$id         = $product->id();
		$policy     = $this->stock->out_of_stock_policy( $id );
		$quantity   = $this->stock->quantity( $id, $id_product_attribute );
		$management = '1' === $this->config->get( 'BS_STOCK_MANAGEMENT', '1' );

		$state = self::availability(
			1 === (int) $product->get( 'available_for_order' ) && '1' !== $this->config->get( 'BS_CATALOG_MODE', '0' ),
			$quantity,
			$management,
			StockService::allows_backorders( $policy, '1' === $this->config->get( 'BS_ORDER_OUT_OF_STOCK', '0' ) ),
			(int) $this->config->get( 'BS_LAST_QTIES', '3' ),
			array(
				'now'       => StoreText::get( (string) $product->get( 'available_now' ) ),
				'later'     => StoreText::get( (string) $product->get( 'available_later' ) ),
				'in_stock'  => StoreText::get( (string) $this->config->get( 'BS_LABEL_IN_STOCK_PRODUCTS', 'In stock' ) ),
				'backorder' => StoreText::get( (string) $this->config->get( 'BS_LABEL_OOS_PRODUCTS_BOA', 'Available to order' ) ),
				'out'       => StoreText::get( (string) $this->config->get( 'BS_LABEL_OOS_PRODUCTS_BOD', 'Out of stock' ) ),
			)
		);

		return self::with_quantity( $state, $quantity, $management && '1' === $this->config->get( 'BS_DISPLAY_QTIES', '1' ) );
	}

	/**
	 * Whether prices of a product are shown (not in catalog mode, and the product shows its price).
	 *
	 * @param Product $product Product.
	 */
	public function shows_price( Product $product ): bool {
		return 1 === (int) $product->get( 'show_price' ) && '1' !== $this->config->get( 'BS_CATALOG_MODE', '0' );
	}

	/**
	 * Availability rule of the product page and lists, as in thirty bees.
	 *
	 * @param bool                 $for_sale   Product may be ordered at all (available_for_order, not catalog mode).
	 * @param int                  $quantity   Quantity in stock.
	 * @param bool                 $management Store tracks stock.
	 * @param bool                 $backorders Product may be ordered when out of stock.
	 * @param int                  $last_items "Last items" warning at this quantity or less.
	 * @param array<string,string> $texts      now / later (the product's own texts), in_stock / backorder / out (store labels).
	 * @return array{state:string,text:string,orderable:bool} state: in_stock | last_items | backorder | out_of_stock | unavailable.
	 */
	public static function availability( bool $for_sale, int $quantity, bool $management, bool $backorders, int $last_items, array $texts ): array {
		$pick = static fn( string $own, string $label ): string => '' !== $own ? $own : $label;
		if ( ! $for_sale ) {
			return array(
				'state'     => 'unavailable',
				'text'      => '',
				'orderable' => false,
			);
		}
		if ( ! $management || $quantity > 0 ) {
			return array(
				'state'     => $management && $quantity <= $last_items && ! $backorders ? 'last_items' : 'in_stock',
				'text'      => $pick( $texts['now'] ?? '', $texts['in_stock'] ?? '' ),
				'orderable' => true,
			);
		}

		return $backorders
			? array(
				'state'     => 'backorder',
				'text'      => $pick( $texts['later'] ?? '', $texts['backorder'] ?? '' ),
				'orderable' => true,
			)
			: array(
				'state'     => 'out_of_stock',
				'text'      => $texts['out'] ?? '',
				'orderable' => false,
			);
	}

	/**
	 * Adds the quantity in stock to the availability text (BS_DISPLAY_QTIES), for products that are in stock.
	 *
	 * @param array{state:string,text:string,orderable:bool} $availability From availability().
	 * @param int                                            $quantity     Quantity in stock.
	 * @param bool                                           $show         BS_DISPLAY_QTIES.
	 * @return array{state:string,text:string,orderable:bool}
	 */
	public static function with_quantity( array $availability, int $quantity, bool $show ): array {
		if ( ! $show || $quantity <= 0 || ! in_array( $availability['state'], array( 'in_stock', 'last_items' ), true ) ) {
			return $availability;
		}
		/* translators: %d: quantity in stock. */
		$availability['text'] = trim( $availability['text'] . ' ' . sprintf( _n( '(%d item)', '(%d items)', $quantity, 'bs-store' ), $quantity ) );

		return $availability;
	}

	/**
	 * Whether a product added at a date still counts as new.
	 *
	 * @param string $date_add Date added ("Y-m-d H:i:s"); a zero date never counts.
	 * @param int    $days     BS_NB_DAYS_NEW_PRODUCT.
	 * @param string $now      Now, same format.
	 */
	public static function is_new( string $date_add, int $days, string $now ): bool {
		$added = strtotime( $date_add );
		$at    = strtotime( $now );

		return $days > 0 && false !== $added && false !== $at && $added > 0 && ! str_starts_with( $date_add, '0000' ) && $added >= $at - $days * DAY_IN_SECONDS;
	}

	/**
	 * Badge of a running discount: "-20%" or "-5,00 €"; '' when there is none.
	 *
	 * @param array<string,mixed>|null $specific_price Specific price that applied.
	 * @param float                    $amount         Discount amount per unit as displayed.
	 * @param callable                 $format         fn( float ): string, formats an amount.
	 */
	public static function reduction_label( ?array $specific_price, float $amount, callable $format ): string {
		if ( null === $specific_price || (float) ( $specific_price['reduction'] ?? 0 ) <= 0 ) {
			return '';
		}
		if ( 'percentage' === ( $specific_price['reduction_type'] ?? '' ) ) {
			return '-' . rtrim( rtrim( number_format( (float) $specific_price['reduction'] * 100, 2, '.', '' ), '0' ), '.' ) . '%';
		}

		return $amount > 0 ? '-' . $format( $amount ) : '';
	}
}
