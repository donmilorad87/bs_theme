<?php
/**
 * What a thirty bees / PrestaShop 1.6 import copies, in which order, and which columns point to which table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

/**
 * Our tables carry thirty bees' table and column names, so a step is a table name: its rows are copied column by
 * column into the table of the same name. Options of a step:
 * - match: columns that find a row we already have (countries by ISO code, groups by name, …) instead of adding one;
 * - order: columns the source rows are read in (parents before children);
 * - lang_rows: the source table holds one row per language (tags), only the chosen language is read;
 * - media: [column, kind, required] a file of the source shop copied into the media library;
 * - type_of: [source table, key] the type of the parent rule, needed to know what id_item points to;
 * - fold: more tables with one row per id and shop, folded in like the _shop table;
 * - chunk: rows per request (smaller for steps that download files).
 */
final class Plan {

	/** Rows read per request. */
	public const CHUNK = 200;

	/** Columns never copied. */
	public const DROP = array( 'id_lang', 'passwd', 'last_passwd_gen', 'reset_password_token', 'reset_password_validity', 'secure_key' );

	/** Shop columns: everything is imported into shop 1 and shop group 1 (0, "every shop", stays 0). */
	public const SHOP = array( 'id_shop', 'id_shop_default', 'id_shop_group' );

	/** References to things that are not copied (back-office users, visitor statistics, warehouses' employees). */
	public const ZERO = array( 'id_employee', 'id_guest', 'id_last_employee' );

	/** Rich text: cleaned like the product and category editors do. */
	public const HTML = array( 'description', 'description_short', 'short_description' );

	/** Plain text with line breaks. */
	public const MULTILINE = array( 'message', 'note', 'other', 'hours', 'comment' );

	/** Columns whose name does not say the table. */
	private const COLUMNS = array(
		'id_category_default'       => 'category',
		'id_default_group'          => 'group',
		'current_state'             => 'order_state',
		'product_id'                => 'product',
		'product_attribute_id'      => 'product_attribute',
		'cache_default_attribute'   => 'product_attribute',
		'id_product_attribute_item' => 'product_attribute',
		'id_address_delivery'       => 'address',
		'id_address_invoice'        => 'address',
		'id_order'                  => 'orders',
		'id_product_rule_group'     => 'cart_rule_product_rule_group',
		'id_product_rule'           => 'cart_rule_product_rule',
		'id_cart_rule_1'            => 'cart_rule',
		'id_cart_rule_2'            => 'cart_rule',
		'id_product_1'              => 'product',
		'id_product_2'              => 'product',
		'id_product_pack'           => 'product',
		'id_product_item'           => 'product',
		'id_carrier_reference'      => 'carrier',
	);

	/** Columns that point to another table only in one table. */
	private const TABLE_COLUMNS = array(
		'category.id_parent'   => 'category',
		'order_return.state'   => 'order_return_state',
		'carrier.id_reference' => 'carrier',
	);

	/** Source columns stored under another name: table.column => our column. */
	public const RENAME = array( 'customized_data.index' => 'id_customization_field' );

	/** Primary keys not named id_<table>. */
	private const KEYS = array(
		'orders'                       => 'id_order',
		'cart_rule_product_rule'       => 'id_product_rule',
		'cart_rule_product_rule_group' => 'id_product_rule_group',
	);

	/** What a rule value (id_item, value) points to, by the rule's type. */
	public const TYPES = array(
		'products'      => 'product',
		'categories'    => 'category',
		'attributes'    => 'attribute',
		'manufacturers' => 'manufacturer',
		'suppliers'     => 'supplier',
		'attribute'     => 'attribute',
		'feature'       => 'feature_value',
		'category'      => 'category',
		'manufacturer'  => 'manufacturer',
		'supplier'      => 'supplier',
	);

	/**
	 * Steps in order: table => options.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function steps(): array {
		$name  = array( 'match' => array( 'name' ) );
		$link  = array();
		$steps = array(
			// Reference data: our shop starts with the same lists, so they are matched rather than added.
			'zone'                                => $name,
			'country'                             => array( 'match' => array( 'iso_code' ) ),
			'state'                               => array( 'match' => array( 'id_country', 'iso_code' ) ),
			'currency'                            => array( 'match' => array( 'iso_code' ) ),
			'tax'                                 => array( 'match' => array( 'name', 'rate' ) ),
			'tax_rules_group'                     => $name,
			'tax_rule'                            => $link,
			'group'                               => $name,
			'gender'                              => $name,
			'order_state'                         => $name,
			'order_return_state'                  => $name,
			'contact'                             => $name,
			'store'                               => array( 'media' => array( 'id_image', 'store', false ) ),
			'stock_mvt_reason'                    => $name,
			'supply_order_state'                  => $name,
			'warehouse'                           => $link,
			// Catalogue.
			'category'                            => array(
				'order' => array( 'level_depth', 'id_category' ),
				'media' => array( 'id_image', 'category', false ),
				'chunk' => 50,
			),
			'category_group'                      => $link,
			'manufacturer'                        => $name + array( 'media' => array( 'id_image', 'manufacturer', false ) ),
			'supplier'                            => $name + array( 'media' => array( 'id_image', 'supplier', false ) ),
			'attribute_group'                     => $link,
			'attribute'                           => $link,
			'feature'                             => $link,
			'feature_value'                       => $link,
			'tag'                                 => $name + array( 'lang_rows' => true ),
			'attachment'                          => array(
				'media' => array( 'file', 'download', true ),
				'chunk' => 20,
			),
			'product'                             => $link,
			'category_product'                    => $link,
			'image'                               => array(
				'media' => array( 'id_attachment', 'product', true ),
				'chunk' => 20,
			),
			'product_attribute'                   => $link,
			'product_attribute_combination'       => $link,
			'product_attribute_image'             => $link,
			'specific_price_rule'                 => $link,
			'specific_price_rule_condition_group' => $link,
			'specific_price_rule_condition'       => $link,
			'specific_price'                      => $link,
			'specific_price_priority'             => $link,
			'product_supplier'                    => $link,
			'accessory'                           => $link,
			'pack'                                => $link,
			'customization_field'                 => $link,
			'product_download'                    => array(
				'media' => array( 'id_attachment', 'download', true ),
				'chunk' => 20,
			),
			'product_tag'                         => array( 'lang_rows' => true ),
			'product_attachment'                  => $link,
			'feature_product'                     => $link,
			'group_reduction'                     => $link,
			'stock_available'                     => $link,
			'warehouse_product_location'          => $link,
			'stock'                               => $link,
			// Shipping.
			'carrier'                             => array(
				'media' => array( 'logo', 'carrier', false ),
				'fold'  => array( 'carrier_tax_rules_group_shop' ),
			),
			'carrier_group'                       => $link,
			'carrier_zone'                        => $link,
			'range_price'                         => $link,
			'range_weight'                        => $link,
			'delivery'                            => $link,
			'warehouse_carrier'                   => $link,
			'product_carrier'                     => $link,
			// Customers: each becomes a WordPress user.
			'customer'                            => array( 'match' => array( 'email' ) ),
			'customer_group'                      => $link,
			'address'                             => $link,
			// Discounts.
			'cart_rule'                           => $link,
			'cart_rule_carrier'                   => $link,
			'cart_rule_combination'               => $link,
			'cart_rule_country'                   => $link,
			'cart_rule_group'                     => $link,
			'cart_rule_shop'                      => $link,
			'cart_rule_product_rule_group'        => $link,
			'cart_rule_product_rule'              => $link,
			'cart_rule_product_rule_value'        => array( 'type_of' => array( 'cart_rule_product_rule', 'id_product_rule' ) ),
			// Carts and orders.
			'cart'                                => $link,
			'cart_product'                        => $link,
			'cart_cart_rule'                      => $link,
			'customization'                       => $link,
			'customized_data'                     => $link,
			'orders'                              => $link,
			'order_detail'                        => $link,
			'order_detail_tax'                    => $link,
			'order_history'                       => $link,
			'order_carrier'                       => $link,
			'order_invoice'                       => $link,
			'order_payment'                       => $link,
			'order_invoice_payment'               => $link,
			'order_invoice_tax'                   => $link,
			'order_cart_rule'                     => $link,
			'order_slip'                          => $link,
			'order_slip_detail'                   => $link,
			'order_return'                        => $link,
			'order_return_detail'                 => $link,
			'order_message'                       => $link,
			'message'                             => $link,
			'customer_thread'                     => $link,
			'customer_message'                    => $link,
			'stock_mvt'                           => $link,
			'supply_order'                        => $link,
			'supply_order_detail'                 => $link,
			'supply_order_history'                => $link,
			'supply_order_receipt_history'        => $link,
			// Settings last: some of them point to rows copied above.
			'configuration'                       => array( 'match' => array( 'name', 'id_shop_group', 'id_shop' ) ),
		);

		return $steps;
	}

	/**
	 * Position of a table in the steps, -1 when it is not copied.
	 *
	 * @param string $table Table name without prefix.
	 */
	public static function index( string $table ): int {
		$found = array_search( $table, array_keys( self::steps() ), true );

		return false === $found ? -1 : (int) $found;
	}

	/**
	 * Primary key column of a table with a single key.
	 *
	 * @param string $table Table name without prefix.
	 */
	public static function pk_of( string $table ): string {
		return self::KEYS[ $table ] ?? 'id_' . $table;
	}

	/**
	 * The table a column of a table points to, null when it is not a reference to a copied table.
	 *
	 * @param string $table  Table name without prefix.
	 * @param string $column Column.
	 */
	public static function references( string $table, string $column ): ?string {
		if ( self::pk_of( $table ) === $column ) {
			return null;
		}
		$entity = self::TABLE_COLUMNS[ $table . '.' . $column ] ?? self::COLUMNS[ $column ] ?? null;
		if ( null === $entity && str_starts_with( $column, 'id_' ) ) {
			$entity = substr( $column, 3 );
		}

		return null !== $entity && self::index( $entity ) >= 0 ? $entity : null;
	}

	/**
	 * Why a source table that holds rows is not copied.
	 *
	 * @param string $table Source table name without prefix.
	 */
	public static function not_copied_reason( string $table ): string {
		$reasons = array(
			'cms'               => __( 'Content pages: make them as WordPress pages.', 'bs-store' ),
			'bees_blog'         => __( 'Blog posts: write them as WordPress posts.', 'bs-store' ),
			'employee'          => __( 'Back-office users: give people WordPress accounts instead.', 'bs-store' ),
			'profile'           => __( 'Back-office users: give people WordPress accounts instead.', 'bs-store' ),
			'access'            => __( 'Back-office users: give people WordPress accounts instead.', 'bs-store' ),
			'tab'               => __( 'Back-office menu of the old shop.', 'bs-store' ),
			'quick_access'      => __( 'Back-office menu of the old shop.', 'bs-store' ),
			'lang'              => __( 'Languages: the store keeps one language; the theme translates.', 'bs-store' ),
			'shop'              => __( 'Shops: everything goes into this shop.', 'bs-store' ),
			'module'            => __( 'Modules of the old shop and their settings; payment methods are set up on the Payment page.', 'bs-store' ),
			'hook'              => __( 'Modules of the old shop and their settings; payment methods are set up on the Payment page.', 'bs-store' ),
			'layered'           => __( 'Modules of the old shop and their settings; payment methods are set up on the Payment page.', 'bs-store' ),
			'homeslider'        => __( 'Theme blocks of the old shop: build them with the theme’s blocks.', 'bs-store' ),
			'themeconfigurator' => __( 'Theme blocks of the old shop: build them with the theme’s blocks.', 'bs-store' ),
			'tbhtmlblock'       => __( 'Theme blocks of the old shop: build them with the theme’s blocks.', 'bs-store' ),
			'info'              => __( 'Theme blocks of the old shop: build them with the theme’s blocks.', 'bs-store' ),
			'theme'             => __( 'Theme blocks of the old shop: build them with the theme’s blocks.', 'bs-store' ),
			'image_'            => __( 'Image sizes: WordPress makes its own sizes.', 'bs-store' ),
			'meta'              => __( 'Page titles and addresses of the old shop: the theme’s SEO settings replace them.', 'bs-store' ),
			'webservice'        => __( 'Webservice keys: create new keys on the Webservice page.', 'bs-store' ),
			'search'            => __( 'Search index: rebuilt from the copied catalogue.', 'bs-store' ),
			'alias'             => __( 'Search index: rebuilt from the copied catalogue.', 'bs-store' ),
			'product_sale'      => __( 'Sales counts: worked out again from the copied orders.', 'bs-store' ),
			'configuration_kpi' => __( 'Dashboard figures of the old shop.', 'bs-store' ),
			'log'               => __( 'Log of the old shop.', 'bs-store' ),
			'address_format'    => __( 'Address layouts per country: BS Store uses its own.', 'bs-store' ),
			'risk'              => __( 'Order risk levels of the old shop.', 'bs-store' ),
			'scheduled_task'    => __( 'Scheduled tasks of the old shop.', 'bs-store' ),
			'smarty'            => __( 'Page cache of the old shop.', 'bs-store' ),
			'timezone'          => __( 'Built-in list of the old shop.', 'bs-store' ),
		);
		foreach ( array( 'connections', 'guest', 'page', 'operating_system', 'web_browser', 'referrer', 'statssearch', 'tracking_consent' ) as $stats ) {
			$reasons[ $stats ] = __( 'Visitor statistics are not copied.', 'bs-store' );
		}
		foreach ( $reasons as $start => $reason ) {
			if ( str_starts_with( $table, $start ) ) {
				return $reason;
			}
		}

		return __( 'BS Store has no place for this data.', 'bs-store' );
	}
}
