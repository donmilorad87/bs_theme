<?php
/**
 * What a WooCommerce import copies, in which order, and what it leaves out.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

use BlazingSun\Store\Service\Migration\SourceDatabase;

/**
 * A step is one of our tables, in the order of the thirty bees plan (so links to rows copied later are filled in at the
 * end, and Undo knows every table). WooReader turns WooCommerce data into rows of that table. Step options are those of
 * Migration\Plan; 'chunk' counts source items (products, orders) per request here.
 */
final class WooPlan {

	/** WordPress tables the import reads (WooCommerce keeps most of its data in them). */
	private const CORE = array( 'posts', 'postmeta', 'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'users', 'usermeta', 'options', 'comments', 'commentmeta', 'links' );

	/** WooCommerce tables the import reads. */
	private const READ = array(
		'wc_orders',
		'wc_order_addresses',
		'wc_order_operational_data',
		'wc_orders_meta',
		'woocommerce_order_items',
		'woocommerce_order_itemmeta',
		'woocommerce_tax_rates',
		'woocommerce_tax_rate_locations',
		'wc_tax_rate_classes',
		'woocommerce_shipping_zones',
		'woocommerce_shipping_zone_locations',
		'woocommerce_shipping_zone_methods',
		'woocommerce_attribute_taxonomies',
	);

	/**
	 * Steps in order: table => options.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function steps(): array {
		$name  = array( 'match' => array( 'name' ) );
		$small = array( 'chunk' => 50 );
		$tight = array( 'chunk' => 20 );

		return array(
			'zone'                          => $name,
			'country'                       => array( 'match' => array( 'iso_code' ) ),
			'currency'                      => array( 'match' => array( 'iso_code' ) ),
			'tax'                           => array( 'match' => array( 'name', 'rate' ) ),
			'tax_rules_group'               => $name,
			'tax_rule'                      => array(),
			'category'                      => array(
				'media' => array( 'id_image', 'woo', false ),
				'chunk' => 20,
			),
			'category_group'                => array(),
			'manufacturer'                  => $name + array( 'media' => array( 'id_image', 'woo', false ) ),
			'attribute_group'               => array(),
			'attribute'                     => array(),
			'feature'                       => array(),
			'feature_value'                 => array(),
			'tag'                           => $name,
			'product'                       => $small,
			'category_product'              => $small,
			'image'                         => array(
				'media' => array( 'id_attachment', 'woo', true ),
				'chunk' => 5,
			),
			'product_attribute'             => $tight,
			'product_attribute_combination' => $tight,
			'product_attribute_image'       => $small,
			'specific_price'                => $tight,
			'accessory'                     => $small,
			'product_download'              => array(
				'media' => array( 'id_attachment', 'woo', true ),
				'chunk' => 5,
			),
			'product_tag'                   => $small,
			'feature_product'               => $small,
			'stock_available'               => $tight,
			'carrier'                       => array(),
			'carrier_zone'                  => array(),
			'range_price'                   => array(),
			'delivery'                      => array(),
			'customer'                      => array( 'match' => array( 'email', 'is_guest' ) ),
			'customer_group'                => array(),
			'address'                       => $small,
			'cart_rule'                     => array(),
			'cart_rule_product_rule_group'  => array(),
			'cart_rule_product_rule'        => array(),
			'cart_rule_product_rule_value'  => array(),
			'cart'                          => $small,
			'cart_product'                  => $small,
			'orders'                        => $small,
			'order_detail'                  => $small,
			'order_detail_tax'              => $small,
			'order_history'                 => $small,
			'order_carrier'                 => $small,
			'order_payment'                 => $small,
			'order_cart_rule'               => $small,
			'order_slip'                    => $small,
			'order_slip_detail'             => $small,
			'message'                       => $small,
			'customer_thread'               => $small,
			'customer_message'              => $small,
			'configuration'                 => array( 'match' => array( 'name', 'id_shop_group', 'id_shop' ) ),
		);
	}

	/**
	 * Reads what the source site has: its tables, WooCommerce version, order storage and how many of each thing.
	 *
	 * @param SourceDatabase $source Source database.
	 * @return array<string,mixed>|string Layout, or why it is not a WooCommerce shop.
	 */
	public static function inspect( SourceDatabase $source ): array|string {
		$like   = $source->esc_like( $source->source_prefix ) . '%';
		$rows   = $source->rows( $source->prepare( 'SELECT TABLE_NAME AS t, TABLE_ROWS AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $like ) );
		$cut    = strlen( $source->source_prefix );
		$tables = array();
		foreach ( $rows as $row ) {
			$tables[ substr( (string) $row['t'], $cut ) ] = array( 'rows' => (int) $row['n'] );
		}
		$woo = new WooSource( $source );
		if ( ! isset( $tables['options'], $tables['posts'], $tables['woocommerce_attribute_taxonomies'] ) || '' === $woo->option( 'woocommerce_version' ) ) {
			return __( 'No WooCommerce shop was found in this database with this table prefix.', 'bs-store' );
		}
		$hpos = $woo->hpos();

		return array(
			'tables'  => $tables,
			'version' => $woo->option( 'woocommerce_version' ),
			'hpos'    => $hpos,
			'counts'  => array(
				__( 'Products', 'bs-store' )       => $woo->count_posts( 'product' ),
				__( 'Variations', 'bs-store' )     => $woo->count_posts( 'product_variation' ),
				__( 'Categories', 'bs-store' )     => $woo->count_terms( 'product_cat' ),
				__( 'Customers', 'bs-store' )      => $woo->count_customers(),
				__( 'Orders', 'bs-store' )         => $woo->count_orders( 'shop_order' ),
				__( 'Refunds', 'bs-store' )        => $woo->count_orders( 'shop_order_refund' ),
				__( 'Coupons', 'bs-store' )        => $woo->count_posts( 'shop_coupon' ),
				__( 'Shipping zones', 'bs-store' ) => count( $woo->zones() ),
				__( 'Tax rates', 'bs-store' )      => count( $woo->tax_rates() ),
			),
			'extra'   => array(
				'reviews'          => $woo->count_reviews(),
				'shipping_classes' => $woo->count_terms( 'product_shipping_class' ),
			),
		);
	}

	/**
	 * Source data that holds rows but is not copied, with the reason.
	 *
	 * @param array<string,mixed> $layout What inspect() found.
	 * @return array<string,string>
	 */
	public static function not_copied( array $layout ): array {
		$out = array();
		foreach ( $layout['tables'] ?? array() as $table => $info ) {
			if ( $info['rows'] > 0 && ! in_array( $table, self::CORE, true ) && ! in_array( $table, self::READ, true ) ) {
				$out[ $table ] = self::reason( $table );
			}
		}
		if ( ( $layout['extra']['reviews'] ?? 0 ) > 0 ) {
			/* translators: %d: number of reviews. */
			$out[ __( 'Product reviews', 'bs-store' ) ] = sprintf( __( '%d reviews: BS Store has no product reviews.', 'bs-store' ), $layout['extra']['reviews'] );
		}
		if ( ( $layout['extra']['shipping_classes'] ?? 0 ) > 0 ) {
			/* translators: %d: number of shipping classes. */
			$out[ __( 'Shipping classes', 'bs-store' ) ] = sprintf( __( '%d shipping classes: carriers here charge by order total or weight, not by class; set per-product carriers on the product page if needed.', 'bs-store' ), $layout['extra']['shipping_classes'] );
		}
		$out[ __( 'Product details', 'bs-store' ) ] = __( 'Low stock amount, "sold individually", purchase note, featured flag and the "Download" button text have no place and are not copied.', 'bs-store' );

		return $out;
	}

	/**
	 * Why a source table is not copied.
	 *
	 * @param string $table Table name without prefix.
	 */
	public static function reason( string $table ): string {
		$reasons = array(
			'wc_order_stats'                               => __( 'Report tables WooCommerce fills from the orders; the orders themselves are copied.', 'bs-store' ),
			'wc_order_product_lookup'                      => __( 'Report tables WooCommerce fills from the orders; the orders themselves are copied.', 'bs-store' ),
			'wc_order_tax_lookup'                          => __( 'Report tables WooCommerce fills from the orders; the orders themselves are copied.', 'bs-store' ),
			'wc_order_coupon_lookup'                       => __( 'Report tables WooCommerce fills from the orders; the orders themselves are copied.', 'bs-store' ),
			'wc_customer_lookup'                           => __( 'Report table; customers are read from the site’s users and orders.', 'bs-store' ),
			'wc_product_meta_lookup'                       => __( 'Lookup table WooCommerce builds from the products; the products themselves are copied.', 'bs-store' ),
			'wc_product_attributes_lookup'                 => __( 'Lookup table WooCommerce builds from the products; the products themselves are copied.', 'bs-store' ),
			'wc_category_lookup'                           => __( 'Lookup table WooCommerce builds from the products; the products themselves are copied.', 'bs-store' ),
			'woocommerce_downloadable_product_permissions' => __( 'Download rights of past orders: BS Store gives buyers their own download links.', 'bs-store' ),
			'wc_download_log'                              => __( 'Download history of the old shop.', 'bs-store' ),
			'wc_product_download_directories'              => __( 'Approved download folders of the old shop.', 'bs-store' ),
			'woocommerce_payment_tokens'                   => __( 'Saved cards belong to the payment provider and cannot be moved.', 'bs-store' ),
			'woocommerce_payment_tokenmeta'                => __( 'Saved cards belong to the payment provider and cannot be moved.', 'bs-store' ),
			'woocommerce_sessions'                         => __( 'Open carts of visitors.', 'bs-store' ),
			'woocommerce_api_keys'                         => __( 'API keys and webhooks: create new keys on the Webservice page.', 'bs-store' ),
			'wc_webhooks'                                  => __( 'API keys and webhooks: create new keys on the Webservice page.', 'bs-store' ),
			'wc_admin_notes'                               => __( 'Messages of the WooCommerce admin inbox.', 'bs-store' ),
			'wc_admin_note_actions'                        => __( 'Messages of the WooCommerce admin inbox.', 'bs-store' ),
			'woocommerce_log'                              => __( 'Log of the old shop.', 'bs-store' ),
			'wc_rate_limits'                               => __( 'Temporary data of the old shop.', 'bs-store' ),
			'wc_reserved_stock'                            => __( 'Temporary data of the old shop.', 'bs-store' ),
			'wc_stock_notifications'                       => __( 'Back-in-stock sign-ups: BS Store has its own alerts.', 'bs-store' ),
			'wc_stock_notificationmeta'                    => __( 'Back-in-stock sign-ups: BS Store has its own alerts.', 'bs-store' ),
		);
		if ( isset( $reasons[ $table ] ) ) {
			return $reasons[ $table ];
		}
		if ( str_starts_with( $table, 'actionscheduler_' ) ) {
			return __( 'Scheduled tasks of the old site.', 'bs-store' );
		}

		return str_starts_with( $table, 'wc_' ) || str_starts_with( $table, 'woocommerce_' )
			? __( 'BS Store has no place for this data.', 'bs-store' )
			: __( 'Not part of WooCommerce (WordPress content or another plugin).', 'bs-store' );
	}
}
