<?php
/**
 * WooCommerce values → BS Store values: pure functions, no database.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

/**
 * Dates come in and go out as GMT 'Y-m-d H:i:s' (the reader turns them into the site's time). Money is a float of the
 * shop currency. Every choice that changes how something behaves is reported in a 'problems' list in plain words.
 */
final class WooMap {

	/** "No limit" for a coupon's uses (thirty bees has no unlimited value). */
	public const UNLIMITED = 999999;

	/** Upper end of a carrier price range that has no end. */
	public const NO_LIMIT = 1000000000.0;

	/** Empty date of our tables. */
	public const NO_DATE = '0000-00-00 00:00:00';

	/** Weight units in kilograms, dimension units in centimetres. */
	private const UNITS = array(
		'kg'  => 1.0,
		'g'   => 0.001,
		'lbs' => 0.45359237,
		'lb'  => 0.45359237,
		'oz'  => 0.028349523125,
		'm'   => 100.0,
		'cm'  => 1.0,
		'mm'  => 0.1,
		'in'  => 2.54,
		'yd'  => 91.44,
	);

	/** Payment method of WooCommerce (start of its id) → our payment module. */
	private const MODULES = array(
		'bacs'                 => 'bankwire',
		'cod'                  => 'cashondelivery',
		'paypal'               => 'paypal',
		'ppcp'                 => 'paypal',
		'ppec'                 => 'paypal',
		'stripe'               => 'stripe',
		// WooPayments charges through Stripe.
		'woocommerce_payments' => 'stripe',
	);

	/** WooCommerce shop settings copied one to one: option => our setting. */
	private const SETTINGS = array(
		'woocommerce_store_address'         => 'BS_SHOP_ADDR1',
		'woocommerce_store_address_2'       => 'BS_SHOP_ADDR2',
		'woocommerce_store_city'            => 'BS_SHOP_CITY',
		'woocommerce_store_postcode'        => 'BS_SHOP_CODE',
		'woocommerce_email_from_address'    => 'BS_SHOP_EMAIL',
		'woocommerce_weight_unit'           => 'BS_WEIGHT_UNIT',
		'woocommerce_dimension_unit'        => 'BS_DIMENSION_UNIT',
		'woocommerce_calc_taxes'            => 'BS_TAX',
		'woocommerce_manage_stock'          => 'BS_STOCK_MANAGEMENT',
		'woocommerce_enable_guest_checkout' => 'BS_GUEST_CHECKOUT_ENABLED',
		'woocommerce_tax_round_at_subtotal' => 'BS_ROUND_TYPE',
	);

	/**
	 * What a WooCommerce product type becomes; null for a type of another plugin (left out).
	 *
	 * @param string $type         Product type.
	 * @param bool   $virtual      Virtual.
	 * @param bool   $downloadable Downloadable.
	 * @return array{orderable:bool,virtual:bool,note:string}|null
	 */
	public static function product_kind( string $type, bool $virtual, bool $downloadable ): ?array {
		return match ( $type ) {
			'simple', 'variable' => array(
				'orderable' => true,
				'virtual'   => $virtual || $downloadable,
				'note'      => '',
			),
			'grouped'            => array(
				'orderable' => false,
				'virtual'   => false,
				'note'      => __( 'Grouped product: copied as a product that cannot be ordered itself; its products are linked to it as accessories.', 'bs-store' ),
			),
			'external'           => array(
				'orderable' => false,
				'virtual'   => true,
				'note'      => __( 'External product: copied as a product that cannot be ordered here; its link is added to the short description.', 'bs-store' ),
			),
			default              => null,
		};
	}

	/**
	 * Stock quantity and what happens when it runs out (0 = refuse orders, 1 = accept them).
	 *
	 * @param string $manage     _manage_stock (yes / no).
	 * @param string $quantity   _stock.
	 * @param string $backorders _backorders (no / notify / yes).
	 * @param string $status     _stock_status (instock / outofstock / onbackorder).
	 * @return array{quantity:int,out_of_stock:int}
	 */
	public static function stock( string $manage, string $quantity, string $backorders, string $status ): array {
		if ( 'yes' !== $manage ) {
			// Stock not counted: WooCommerce goes by the stock status alone.
			return array(
				'quantity'     => 0,
				'out_of_stock' => 'outofstock' === $status ? 0 : 1,
			);
		}

		return array(
			'quantity'     => (int) round( (float) $quantity ),
			'out_of_stock' => 'no' === $backorders || '' === $backorders ? 0 : 1,
		);
	}

	/**
	 * Visibility from the product_visibility terms.
	 *
	 * @param string[] $terms Term slugs.
	 */
	public static function visibility( array $terms ): string {
		$catalog = ! in_array( 'exclude-from-catalog', $terms, true );
		$search  = ! in_array( 'exclude-from-search', $terms, true );

		return $catalog ? ( $search ? 'both' : 'catalog' ) : ( $search ? 'search' : 'none' );
	}

	/**
	 * Published products are active; drafts, pending and private ones are not.
	 *
	 * @param string $post_status Post status.
	 */
	public static function active( string $post_status ): int {
		return 'publish' === $post_status ? 1 : 0;
	}

	/**
	 * Tax rate (percent) WooCommerce charges for a tax class at an address: the first matching rate of each priority,
	 * compound rates on top. Postcode and city limits are not looked at.
	 *
	 * @param array<int,array<string,string>> $rates   Rates: country, state, rate, priority, compound, class, order.
	 * @param string                          $country Country code.
	 * @param string                          $state   State code.
	 * @param string                          $tax_class   Tax class slug ('' = standard).
	 */
	public static function base_rate( array $rates, string $country, string $state, string $tax_class ): float {
		usort( $rates, static fn( array $a, array $b ): int => array( (int) $a['priority'], (int) $a['order'] ) <=> array( (int) $b['priority'], (int) $b['order'] ) );
		$seen     = array();
		$simple   = 0.0;
		$compound = array();
		foreach ( $rates as $rate ) {
			$matches = $rate['class'] === $tax_class && in_array( $rate['country'], array( '', $country ), true ) && in_array( $rate['state'], array( '', $state ), true );
			if ( ! $matches || isset( $seen[ $rate['priority'] ] ) ) {
				continue;
			}
			$seen[ $rate['priority'] ] = true;
			if ( '1' === (string) $rate['compound'] ) {
				$compound[] = (float) $rate['rate'];
			} else {
				$simple += (float) $rate['rate'];
			}
		}
		$factor = 1 + $simple / 100;
		foreach ( $compound as $rate ) {
			$factor *= 1 + $rate / 100;
		}

		return ( $factor - 1 ) * 100;
	}

	/**
	 * Price without tax (our tables keep prices without tax).
	 *
	 * @param string $price Price as WooCommerce keeps it.
	 * @param float  $rate  Tax rate in percent.
	 * @param bool   $incl  WooCommerce prices are entered with tax.
	 */
	public static function net( string $price, float $rate, bool $incl ): float {
		$value = (float) $price;

		return round( $incl ? $value / ( 1 + $rate / 100 ) : $value, 6 );
	}

	/**
	 * A weight or size in another unit; an unknown unit leaves the value as it is.
	 *
	 * @param string $value Value.
	 * @param string $from  Unit of the value.
	 * @param string $to    Wanted unit.
	 */
	public static function convert( string $value, string $from, string $to ): float {
		$number = (float) str_replace( ',', '.', $value );
		if ( ! isset( self::UNITS[ $from ], self::UNITS[ $to ] ) || $from === $to ) {
			return $number;
		}

		return round( $number * self::UNITS[ $from ] / self::UNITS[ $to ], 6 );
	}

	/**
	 * GTIN / EAN / UPC: 12 digits are a UPC, up to 13 an EAN; longer ones do not fit.
	 *
	 * @param string $gtin Value of _global_unique_id.
	 * @return array{ean13:string,upc:string,problem:string}
	 */
	public static function gtin( string $gtin ): array {
		$digits = preg_replace( '/\D/', '', $gtin );
		$out    = array(
			'ean13'   => '',
			'upc'     => '',
			'problem' => '',
		);
		if ( '' === $digits ) {
			return $out;
		}
		if ( 12 === strlen( $digits ) ) {
			$out['upc'] = $digits;
		} elseif ( strlen( $digits ) <= 13 ) {
			$out['ean13'] = $digits;
		} else {
			/* translators: %s: GTIN number. */
			$out['problem'] = sprintf( __( 'GTIN %s is longer than 13 digits and has no place.', 'bs-store' ), $gtin );
		}

		return $out;
	}

	/**
	 * A sale price as a specific price (a reduction of the price, with its dates); null when there is no sale.
	 *
	 * @param string $regular Regular price.
	 * @param string $sale    Sale price.
	 * @param string $from    _sale_price_dates_from (timestamp, '' = always).
	 * @param string $to      _sale_price_dates_to (timestamp, '' = no end).
	 * @param bool   $incl    Prices are entered with tax.
	 * @return array{reduction:float,reduction_type:string,reduction_tax:int,from:string,to:string}|null
	 */
	public static function sale( string $regular, string $sale, string $from, string $to, bool $incl ): ?array {
		if ( '' === $sale || (float) $sale >= (float) $regular ) {
			return null;
		}

		return array(
			'reduction'      => round( (float) $regular - (float) $sale, 6 ),
			'reduction_type' => 'amount',
			'reduction_tax'  => $incl ? 1 : 0,
			'from'           => self::gmt( $from ),
			'to'             => self::gmt( $to ),
		);
	}

	/**
	 * A timestamp as a GMT date; the empty date for none.
	 *
	 * @param string $timestamp Unix timestamp.
	 */
	public static function gmt( string $timestamp ): string {
		return ctype_digit( $timestamp ) && (int) $timestamp > 0 ? gmdate( 'Y-m-d H:i:s', (int) $timestamp ) : self::NO_DATE;
	}

	/**
	 * Difference of a variation to its product (price or weight impact of a combination); an empty variation value
	 * (0) follows the product.
	 *
	 * @param float $variation Value of the variation.
	 * @param float $product   Value of the product.
	 */
	public static function impact( float $variation, float $product ): float {
		return 0.0 === $variation ? 0.0 : round( $variation - $product, 6 );
	}

	/**
	 * Our order state (its BS_OS_* setting) for a WooCommerce order status; null = not an order (unfinished checkout).
	 * Pending and on hold both wait for the payment, so they become the waiting state of the payment method.
	 *
	 * @param string $status         Status without "wc-".
	 * @param string $payment_method Payment method id.
	 * @param bool   $paid           The order has a payment date (for statuses of other plugins).
	 */
	public static function state( string $status, string $payment_method, bool $paid = false ): ?string {
		$waiting = match ( self::module( $payment_method ) ) {
			'cashondelivery' => 'BS_OS_COD_VALIDATION',
			'paypal'         => 'BS_OS_PAYPAL',
			default          => 'BS_OS_BANKWIRE',
		};

		return match ( $status ) {
			'pending', 'on-hold' => $waiting,
			'processing'         => 'BS_OS_PAYMENT',
			'completed'          => 'BS_OS_DELIVERED',
			'cancelled'          => 'BS_OS_CANCELED',
			'refunded'           => 'BS_OS_REFUND',
			'failed'             => 'BS_OS_ERROR',
			'checkout-draft', 'trash', 'auto-draft' => null,
			default              => $paid ? 'BS_OS_PAYMENT' : $waiting,
		};
	}

	/**
	 * Our payment module for a WooCommerce payment method (unknown ones keep their id).
	 *
	 * @param string $method Payment method id.
	 */
	public static function module( string $method ): string {
		foreach ( self::MODULES as $start => $module ) {
			if ( str_starts_with( $method, $start ) ) {
				return $module;
			}
		}

		return sanitize_key( $method );
	}

	/**
	 * A coupon (its post meta) as a cart rule: the row (without id, code, name, dates from), the product rules
	 * (product ids, category ids), the e-mail addresses it is limited to, and what cannot be carried over.
	 *
	 * @param array<string,string> $meta Coupon meta.
	 * @param bool                 $incl Prices are entered with tax.
	 * @return array{row:array<string,mixed>,rules:array<string,int[]>,emails:string[],problems:string[]}
	 */
	public static function cart_rule( array $meta, bool $incl ): array {
		$type     = (string) ( $meta['discount_type'] ?? 'fixed_cart' );
		$amount   = (string) ( $meta['coupon_amount'] ?? '0' );
		$rules    = array_filter(
			array(
				'products'   => self::ids( (string) ( $meta['product_ids'] ?? '' ) ),
				'categories' => self::ids( (string) ( $meta['product_categories'] ?? '' ) ),
			)
		);
		$limit    = (int) ( $meta['usage_limit'] ?? 0 );
		$per_user = (int) ( $meta['usage_limit_per_user'] ?? 0 );
		$row      = array(
			'quantity'              => $limit > 0 ? max( 0, $limit - (int) ( $meta['usage_count'] ?? 0 ) ) : self::UNLIMITED,
			'quantity_per_user'     => $per_user > 0 ? $per_user : self::UNLIMITED,
			'date_to'               => '' !== (string) ( $meta['date_expires'] ?? '' ) ? self::gmt( (string) $meta['date_expires'] ) : '2099-12-31 23:59:59',
			'minimum_amount'        => (string) ( $meta['minimum_amount'] ?? '' ),
			'minimum_amount_tax'    => $incl ? 1 : 0,
			'free_shipping'         => 'yes' === ( $meta['free_shipping'] ?? 'no' ) ? 1 : 0,
			'cart_rule_restriction' => 'yes' === ( $meta['individual_use'] ?? 'no' ) ? 1 : 0,
			'product_restriction'   => array() === $rules ? 0 : 1,
			'reduction_percent'     => 'percent' === $type ? $amount : '0',
			'reduction_amount'      => 'percent' === $type ? '0' : $amount,
			'reduction_tax'         => $incl ? 1 : 0,
			'reduction_product'     => array() === $rules ? 0 : -2,
			'partial_use'           => 0,
			'priority'              => 1,
			'highlight'             => 0,
			'active'                => 1,
		);
		if ( 'fixed_cart' === $type ) {
			$row['reduction_product'] = 0;
		}
		if ( '' === $row['minimum_amount'] ) {
			$row['minimum_amount'] = '0';
		}

		return array(
			'row'      => $row,
			'rules'    => $rules,
			'emails'   => array_values( array_filter( array_map( 'strval', self::unserialize( (string) ( $meta['customer_email'] ?? '' ) ) ) ) ),
			'problems' => self::coupon_problems( $type, $meta ),
		);
	}

	/**
	 * What of a coupon cannot be carried over.
	 *
	 * @param string               $type Discount type.
	 * @param array<string,string> $meta Coupon meta.
	 * @return string[]
	 */
	private static function coupon_problems( string $type, array $meta ): array {
		$problems = array();
		if ( 'fixed_product' === $type ) {
			$problems[] = __( 'Fixed discount per product: BS Store takes the amount off once per order, not once per item.', 'bs-store' );
		}
		if ( array() !== self::ids( (string) ( $meta['exclude_product_ids'] ?? '' ) ) || array() !== self::ids( (string) ( $meta['exclude_product_categories'] ?? '' ) ) ) {
			$problems[] = __( 'Excluded products and categories have no place in a cart rule and were left out.', 'bs-store' );
		}
		if ( 'yes' === ( $meta['exclude_sale_items'] ?? 'no' ) ) {
			$problems[] = __( '"Exclude sale items" has no place in a cart rule and was left out.', 'bs-store' );
		}
		if ( '' !== (string) ( $meta['maximum_amount'] ?? '' ) ) {
			$problems[] = __( 'Maximum spend has no place in a cart rule and was left out.', 'bs-store' );
		}
		if ( (int) ( $meta['limit_usage_to_x_items'] ?? 0 ) > 0 ) {
			$problems[] = __( '"Limit usage to X items" has no place in a cart rule and was left out.', 'bs-store' );
		}

		return $problems;
	}

	/**
	 * Ids from a comma list or a PHP serialized list.
	 *
	 * @param string $value Value.
	 * @return int[]
	 */
	public static function ids( string $value ): array {
		$list = is_serialized( $value ) ? self::unserialize( $value ) : explode( ',', $value );

		return array_values( array_filter( array_map( 'intval', $list ) ) );
	}

	/**
	 * A PHP serialized array of WooCommerce (no objects are ever made); an empty array for anything else.
	 *
	 * @param string $value Serialized value.
	 * @return array<mixed>
	 */
	public static function unserialize( string $value ): array {
		if ( ! is_serialized( $value ) ) {
			return array();
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- WooCommerce keeps these lists serialized; allowed_classes false never builds an object.
		$data = unserialize( trim( $value ), array( 'allowed_classes' => false ) );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * A shipping method as a carrier: the row, its price ranges [from, to, price], whether shipping is taxed, and
	 * what cannot be carried over. Row null: left out.
	 *
	 * @param string               $method   Method id (flat_rate, free_shipping, local_pickup, …).
	 * @param array<string,string> $settings The method's settings.
	 * @return array{row:array<string,mixed>|null,ranges:array<int,array{0:float,1:float,2:float}>,taxed:bool,problems:string[]}
	 */
	public static function carrier( string $method, array $settings ): array {
		$title = (string) ( $settings['title'] ?? $method );
		$row   = array(
			'name'              => '' === $title ? $method : $title,
			'is_free'           => 0,
			'shipping_method'   => 2,
			'range_behavior'    => 0,
			'need_range'        => 1,
			'shipping_handling' => 0,
			'active'            => 1,
			'deleted'           => 0,
			'delay'             => '',
		);
		$out   = array(
			'row'      => $row,
			'ranges'   => array(),
			'taxed'    => 'none' !== ( $settings['tax_status'] ?? 'taxable' ),
			'problems' => array(),
		);
		if ( 'free_shipping' === $method ) {
			return self::free_carrier( $out, $settings );
		}
		if ( ! in_array( $method, array( 'flat_rate', 'local_pickup' ), true ) ) {
			$out['row'] = null;
			/* translators: %s: shipping method id. */
			$out['problems'][] = sprintf( __( 'Shipping method "%s" belongs to another plugin and was left out.', 'bs-store' ), $method );
			return $out;
		}
		$cost = trim( str_replace( ',', '.', (string) ( $settings['cost'] ?? '0' ) ) );
		preg_match( '/^\d*\.?\d+/', $cost, $number );
		if ( ! is_numeric( $cost ) ) {
			/* translators: 1: carrier name, 2: cost formula. */
			$out['problems'][] = sprintf( __( '%1$s: the cost formula "%2$s" cannot be copied; only its fixed part is used.', 'bs-store' ), $row['name'], (string) ( $settings['cost'] ?? '' ) );
		}
		$price = (float) ( $number[0] ?? 0 );
		if ( 'local_pickup' === $method && 0.0 === $price ) {
			$out['row']['is_free'] = 1;
			return $out;
		}
		$out['ranges'][] = array( 0.0, self::NO_LIMIT, $price );

		return $out;
	}

	/**
	 * Free shipping: free for everyone, or from an amount (a price range that starts there, off below it).
	 *
	 * @param array{row:array<string,mixed>|null,ranges:array<int,array{0:float,1:float,2:float}>,taxed:bool,problems:string[]} $out      Carrier so far.
	 * @param array<string,string>                                                                                             $settings Settings.
	 * @return array{row:array<string,mixed>|null,ranges:array<int,array{0:float,1:float,2:float}>,taxed:bool,problems:string[]}
	 */
	private static function free_carrier( array $out, array $settings ): array {
		$requires = (string) ( $settings['requires'] ?? '' );
		if ( 'coupon' === $requires ) {
			$out['row'] = null;
			/* translators: %s: carrier name. */
			$out['problems'][] = sprintf( __( '%s: free only with a coupon; the coupons that give free shipping carry it.', 'bs-store' ), (string) ( $settings['title'] ?? '' ) );
			return $out;
		}
		if ( in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) && (float) ( $settings['min_amount'] ?? 0 ) > 0 ) {
			$out['row']['range_behavior'] = 1;
			$out['ranges'][]              = array( (float) $settings['min_amount'], self::NO_LIMIT, 0.0 );
			if ( 'min_amount' !== $requires ) {
				/* translators: %s: carrier name. */
				$out['problems'][] = sprintf( __( '%s: free from the minimum amount; the "or with a coupon" part is carried by the coupons.', 'bs-store' ), (string) ( $settings['title'] ?? '' ) );
			}
			return $out;
		}
		$out['row']['is_free'] = 1;

		return $out;
	}

	/**
	 * Postcode limits of a tax rate as rule ranges [from, to]; one empty range for "every postcode".
	 *
	 * @param string[] $postcodes Postcodes of the rate.
	 * @return array{ranges:array<int,array{0:string,1:string}>,problems:string[]}
	 */
	public static function postcodes( array $postcodes ): array {
		if ( array() === $postcodes ) {
			return array(
				'ranges'   => array( array( '', '' ) ),
				'problems' => array(),
			);
		}
		$ranges   = array();
		$problems = array();
		foreach ( $postcodes as $postcode ) {
			$parts = explode( '...', (string) $postcode );
			if ( str_contains( (string) $postcode, '*' ) || count( $parts ) > 2 ) {
				/* translators: %s: postcode pattern. */
				$problems[] = sprintf( __( 'Postcode pattern %s cannot be copied (only single postcodes and ranges).', 'bs-store' ), $postcode );
				continue;
			}
			$ranges[] = array( trim( $parts[0] ), trim( $parts[1] ?? $parts[0] ) );
		}

		return array(
			'ranges'   => $ranges,
			'problems' => $problems,
		);
	}

	/**
	 * Tax rule behaviour: a compound rate is charged on top (2), others are added (1).
	 *
	 * @param string $compound tax_rate_compound.
	 */
	public static function behavior( string $compound ): int {
		return '1' === $compound ? 2 : 1;
	}

	/**
	 * Order totals in our columns.
	 *
	 * @param array<string,mixed>                      $order Normalized order (WooOrderData).
	 * @param array<int,array{subtotal:float,subtotal_tax:float}> $lines Product lines.
	 * @param array<int,array{total:float,tax:float}>  $fees  Fee lines.
	 * @param bool                                     $paid  The payment was received.
	 * @return array<string,float>
	 */
	public static function totals( array $order, array $lines, array $fees, bool $paid ): array {
		$products = array_sum( array_column( $lines, 'subtotal' ) );
		$tax      = array_sum( array_column( $lines, 'subtotal_tax' ) );
		$fee      = 0.0;
		$discount = 0.0;
		foreach ( $fees as $line ) {
			$gross = (float) $line['total'] + (float) $line['tax'];
			// A negative fee is a discount.
			if ( $gross < 0 ) {
				$discount -= $gross;
			} else {
				$fee += $gross;
			}
		}
		$total = (float) $order['total'];

		return array(
			'total_products'           => round( $products, 6 ),
			'total_products_wt'        => round( $products + $tax, 6 ),
			'total_discounts'          => round( $order['discount_total'] + $order['discount_tax'] + $discount, 6 ),
			'total_discounts_tax_incl' => round( $order['discount_total'] + $order['discount_tax'] + $discount, 6 ),
			'total_discounts_tax_excl' => round( $order['discount_total'] + $discount, 6 ),
			'total_shipping'           => round( $order['shipping_total'] + $order['shipping_tax'], 6 ),
			'total_shipping_tax_incl'  => round( $order['shipping_total'] + $order['shipping_tax'], 6 ),
			'total_shipping_tax_excl'  => round( $order['shipping_total'], 6 ),
			'carrier_tax_rate'         => $order['shipping_total'] > 0 ? round( $order['shipping_tax'] / $order['shipping_total'] * 100, 3 ) : 0.0,
			'total_paid'               => round( $total, 6 ),
			'total_paid_tax_incl'      => round( $total, 6 ),
			'total_paid_tax_excl'      => round( $total - (float) $order['tax'], 6 ),
			'total_paid_real'          => $paid ? round( $total, 6 ) : 0.0,
			'payment_fee'              => round( $fee, 6 ),
		);
	}

	/**
	 * Shop settings: our values for the WooCommerce options we have a setting for, the rest with the reason.
	 *
	 * @param array<string,string> $options WooCommerce option => value.
	 * @param string[]             $ours    Our setting names.
	 * @return array{values:array<string,string>,skipped:array<string,string>}
	 */
	public static function settings( array $options, array $ours ): array {
		$values  = array();
		$skipped = array();
		foreach ( $options as $name => $value ) {
			$target = self::SETTINGS[ $name ] ?? '';
			if ( '' === $target || ! in_array( $target, $ours, true ) ) {
				$skipped[ $name ] = __( 'BS Store has no such setting.', 'bs-store' );
				continue;
			}
			$values[ $target ] = match ( $name ) {
				'woocommerce_weight_unit'           => 'lbs' === $value ? 'lb' : $value,
				'woocommerce_calc_taxes', 'woocommerce_manage_stock', 'woocommerce_enable_guest_checkout' => 'yes' === $value ? '1' : '0',
				'woocommerce_tax_round_at_subtotal' => 'yes' === $value ? '3' : '2',
				default                             => $value,
			};
		}

		return array(
			'values'  => $values,
			'skipped' => $skipped,
		);
	}
}
