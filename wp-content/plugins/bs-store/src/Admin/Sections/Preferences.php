<?php
/**
 * Preferences menu: the store-wide settings, one screen per thirty bees Preferences tab, plus the physical stores.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CmsPage;
use BlazingSun\Store\Admin\Pages\CustomCodePage;
use BlazingSun\Store\Admin\Pages\DuplicateUrlsPage;
use BlazingSun\Store\Admin\Pages\GeolocationPage;
use BlazingSun\Store\Admin\Pages\ImagesPage;
use BlazingSun\Store\Admin\Pages\MaxMindPage;
use BlazingSun\Store\Admin\Pages\SearchSettings;
use BlazingSun\Store\Admin\Pages\StorePagesPage;
use BlazingSun\Store\Admin\Pages\ThemesPage;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Contact;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Model\Store;
use BlazingSun\Store\Model\TaxRulesGroup;
use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\RouteRules;

/**
 * Preferences section. Defaults of every setting are in data/seeds/070_preferences.sql and 071_preferences_parity.sql.
 */
final class Preferences {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Preferences', 'bs-store' ),
			'icon'     => 'dashicons-admin-settings',
			'position' => 70,
			'screens'  => array(
				new SettingsScreen( 'bs-store-preferences', __( 'General', 'bs-store' ), self::general() ),
				new SettingsScreen( 'bs-store-order-preferences', __( 'Orders', 'bs-store' ), self::orders() ),
				new SettingsScreen( 'bs-store-product-preferences', __( 'Products', 'bs-store' ), self::products() + self::stock() ),
				new SettingsScreen( 'bs-store-customer-preferences', __( 'Customers', 'bs-store' ), self::customers() ),
				new SettingsScreen( 'bs-store-customer-service', __( 'Customer Service', 'bs-store' ), self::customer_service() ),
				new CustomScreen( ThemesPage::SLUG, __( 'Themes', 'bs-store' ), ThemesPage::class ),
				new SettingsScreen( 'bs-store-seo-urls', __( 'SEO & URLs', 'bs-store' ), self::urls() ),
				new CustomScreen( DuplicateUrlsPage::SLUG, __( 'Duplicate URLs', 'bs-store' ), DuplicateUrlsPage::class ),
				new CustomScreen( CmsPage::SLUG, __( 'CMS', 'bs-store' ), CmsPage::class ),
				new SettingsScreen( ImagesPage::SETTINGS_SLUG, __( 'Images', 'bs-store' ), ImagesPage::fields() ),
				ImagesPage::types_screen(),
				new CustomScreen( ImagesPage::SLUG, __( 'Regenerate and check images', 'bs-store' ), ImagesPage::class ),
				new SettingsScreen( 'bs-store-contacts', __( 'Store Contacts', 'bs-store' ), self::contacts() ),
				self::stores(),
				new CustomScreen( StorePagesPage::SLUG, __( 'Store Pages', 'bs-store' ), StorePagesPage::class ),
				new SettingsScreen( SearchSettings::SLUG, __( 'Search', 'bs-store' ), SearchSettings::fields() ),
				SearchSettings::aliases_screen(),
				new SettingsScreen( 'bs-store-maintenance', __( 'Maintenance', 'bs-store' ), self::maintenance() ),
				new CustomScreen( GeolocationPage::SLUG, __( 'Geolocation', 'bs-store' ), GeolocationPage::class ),
				new CustomScreen( MaxMindPage::SLUG, __( 'MaxMind Geolocation', 'bs-store' ), MaxMindPage::class ),
				new CustomScreen( CustomCodePage::SLUG, __( 'Custom Code', 'bs-store' ), CustomCodePage::class ),
			),
		);
	}

	/**
	 * Field spec.
	 *
	 * @param string              $type  Field type.
	 * @param string              $label Label.
	 * @param string              $help  Help text under the field.
	 * @param array<string,mixed> $extra More keys (options, empty, check).
	 * @return array<string,mixed>
	 */
	private static function field( string $type, string $label, string $help = '', array $extra = array() ): array {
		return array(
			'type'  => $type,
			'label' => $label,
			'help'  => $help,
		) + $extra;
	}

	/**
	 * General settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function general(): array {
		return array(
			'BS_PRICE_ROUND_MODE'     => self::field(
				'select',
				__( 'Rounding mode', 'bs-store' ),
				__( 'How a price is rounded when it has more decimals than the currency shows. "Half up" is what most shops use.', 'bs-store' ),
				array(
					'section' => __( 'Prices', 'bs-store' ),
					'options' => array(
						0 => __( 'Always up', 'bs-store' ),
						1 => __( 'Always down', 'bs-store' ),
						2 => __( 'Half up (1.5 becomes 2)', 'bs-store' ),
						3 => __( 'Half down (1.5 becomes 1)', 'bs-store' ),
						4 => __( 'Half to the nearest even number', 'bs-store' ),
						5 => __( 'Half to the nearest odd number', 'bs-store' ),
					),
				)
			),
			'BS_ROUND_TYPE'           => self::field(
				'select',
				__( 'What is rounded', 'bs-store' ),
				__( 'Rounding each item can make the order total differ by a cent from rounding only the total.', 'bs-store' ),
				array(
					'options' => array(
						1 => __( 'Each item', 'bs-store' ),
						2 => __( 'Each line (price times quantity)', 'bs-store' ),
						3 => __( 'Only the total', 'bs-store' ),
					),
				)
			),
			'BS_DISPLAY_SUPPLIERS'    => self::field( 'switch', __( 'Show suppliers and brands', 'bs-store' ), __( 'Lets customers browse the products of one supplier or brand. Off, those pages are not found and leave the sitemap.', 'bs-store' ), array( 'section' => __( 'Shop', 'bs-store' ) ) ),
			'BS_DISPLAY_BEST_SELLERS' => self::field( 'switch', __( 'Show the best sellers page', 'bs-store' ), __( 'Products sold most often, at /shop/best-sales/.', 'bs-store' ) ),
			'BS_ALLOW_HTML_IFRAME'    => self::field( 'switch', __( 'Allow embedded frames in descriptions', 'bs-store' ), __( 'Needed to embed videos (for example YouTube) in product, category or brand descriptions. Checked when a description is saved. Leave off unless you need it.', 'bs-store' ) ),
			'BS_GOOGLE_MAPS_API_KEY'  => self::field( 'text', __( 'Google Maps API key', 'bs-store' ), __( 'Shows your stores on a map on the Our stores page. Leave empty for a list without a map.', 'bs-store' ) ),
			'BS_DISPLAY_PDF_INLINE'   => self::field( 'switch', __( 'Open PDF documents in the browser', 'bs-store' ), __( 'Invoices, delivery slips and credit slips open in a browser tab. Off, they are downloaded as files.', 'bs-store' ), array( 'section' => __( 'Documents', 'bs-store' ) ) ),
		);
	}

	/**
	 * Order settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function orders(): array {
		return array(
			'BS_ORDER_PROCESS_TYPE'            => self::field(
				'select',
				__( 'Checkout', 'bs-store' ),
				'',
				array(
					'options' => array(
						0 => __( 'Step by step', 'bs-store' ),
						1 => __( 'One page', 'bs-store' ),
					),
					'section' => __( 'General', 'bs-store' ),
				)
			),
			'BS_GUEST_CHECKOUT_ENABLED'        => self::field( 'switch', __( 'Allow ordering without an account', 'bs-store' ) ),
			'BS_DISALLOW_HISTORY_REORDERING'   => self::field( 'switch', __( 'Hide the "Order again" button', 'bs-store' ), __( 'Some countries do not allow reordering in one click from the order history.', 'bs-store' ) ),
			'BS_PURCHASE_MINIMUM'              => self::field( 'text', __( 'Minimum order total', 'bs-store' ), __( 'In the default currency, before shipping and taxes. 0 for no minimum.', 'bs-store' ), self::money_units() ),
			'BS_SHIP_WHEN_AVAILABLE'           => self::field( 'switch', __( 'Offer to send what is in stock first', 'bs-store' ), __( 'At checkout the customer can ask for the products in stock at once and the rest when it arrives. The choice is shown on the order page.', 'bs-store' ) ),
			'BS_CONDITIONS'                    => self::field( 'switch', __( 'Customers must accept the terms of service', 'bs-store' ) ),
			'BS_CONDITIONS_CMS_ID'             => self::field(
				'select',
				__( 'Terms of service page', 'bs-store' ),
				'',
				array(
					'options' => self::pages(),
					'empty'   => __( 'Choose a page', 'bs-store' ),
				)
			),
			'BS_MAIL_EMAIL_MESSAGE'            => self::field(
				'select',
				__( 'Send order messages to', 'bs-store' ),
				__( 'Who receives what customers write about an order (Customers → Contacts). Replies come from Customer Service.', 'bs-store' ),
				array(
					'options' => array( Contact::class, 'name' ),
					'empty'   => __( 'The shop email', 'bs-store' ),
				)
			),
			'BS_GIFT_WRAPPING'                 => self::field( 'switch', __( 'Offer gift wrapping', 'bs-store' ), '', array( 'section' => __( 'Gift options', 'bs-store' ) ) ),
			'BS_GIFT_WRAPPING_PRICE'           => self::field( 'text', __( 'Gift wrapping price', 'bs-store' ), __( 'Without tax, in the default currency.', 'bs-store' ), self::money_units() ),
			'BS_GIFT_WRAPPING_TAX_RULES_GROUP' => self::field(
				'select',
				__( 'Gift wrapping tax', 'bs-store' ),
				'',
				array(
					'options' => array( TaxRulesGroup::class, 'name' ),
					'empty'   => __( 'No tax', 'bs-store' ),
				)
			),
			'BS_RECYCLABLE_PACK'               => self::field( 'switch', __( 'Offer recycled packaging', 'bs-store' ) ),
		);
	}

	/**
	 * Units of an amount field: the default currency's sign before it (looked up only when the form is shown), "tax excl." after.
	 *
	 * @return array{prefix:\Closure,suffix:string}
	 */
	private static function money_units(): array {
		return array(
			'prefix' => static function (): string {
				global $wpdb;
				$currency = Currency::find( (int) ( new Configuration( $wpdb ) )->get( 'BS_CURRENCY_DEFAULT', '1' ) );

				return null === $currency ? '' : (string) $currency->get( 'sign' );
			},
			'suffix' => __( 'tax excl.', 'bs-store' ),
		);
	}

	/**
	 * Published WordPress pages, for the terms of service.
	 *
	 * @return array<int,string>
	 */
	private static function pages(): array {
		$pages   = get_pages();
		$options = array();
		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			$options[ (int) $page->ID ] = (string) $page->post_title;
		}

		return $options;
	}

	/**
	 * Product settings: catalogue, lists and product page.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function products(): array {
		return array(
			'BS_CATALOG_MODE'                => self::field( 'switch', __( 'Catalogue only', 'bs-store' ), __( 'Products are shown without prices and cannot be ordered.', 'bs-store' ), array( 'section' => __( 'General', 'bs-store' ) ) ),
			'BS_NB_DAYS_NEW_PRODUCT'         => self::field( 'number', __( 'Days a product counts as new', 'bs-store' ), '', array( 'suffix' => __( 'days', 'bs-store' ) ) ),
			'BS_PRODUCT_SHORT_DESC_LIMIT'    => self::field( 'number', __( 'Maximum length of the summary', 'bs-store' ), '', array( 'suffix' => __( 'characters', 'bs-store' ) ) ),
			'BS_FORCE_FRIENDLY_PRODUCT'      => self::field( 'switch', __( 'Friendly URL follows the product name', 'bs-store' ), __( 'Every save makes the address again from the name, so a renamed product gets a new address. Off, the address stays as it is.', 'bs-store' ) ),
			'BS_QTY_DISCOUNT_ON_COMBINATION' => self::field(
				'select',
				__( 'Quantity discounts count', 'bs-store' ),
				__( 'Example: 2 red and 3 blue shirts are 5 of the product, or 2 and 3 of each variant.', 'bs-store' ),
				array(
					'options' => array(
						0 => __( 'All variants of a product together', 'bs-store' ),
						1 => __( 'Each variant on its own', 'bs-store' ),
					),
				)
			),
			'BS_PRODUCTS_PER_PAGE'           => self::field( 'number', __( 'Products per page', 'bs-store' ), '', array( 'section' => __( 'Product lists', 'bs-store' ) ) ),
			'BS_PRODUCTS_ORDER_BY'           => self::field(
				'select',
				__( 'Sort products by', 'bs-store' ),
				'',
				array(
					'options' => array(
						0 => __( 'Name', 'bs-store' ),
						1 => __( 'Price', 'bs-store' ),
						2 => __( 'Date added', 'bs-store' ),
						3 => __( 'Date changed', 'bs-store' ),
						4 => __( 'Position in the category', 'bs-store' ),
						5 => __( 'Brand', 'bs-store' ),
						6 => __( 'Quantity in stock', 'bs-store' ),
						7 => __( 'Reference', 'bs-store' ),
					),
				)
			),
			'BS_PRODUCTS_ORDER_WAY'          => self::field(
				'select',
				__( 'Sort direction', 'bs-store' ),
				'',
				array(
					'options' => array(
						0 => __( 'Ascending (A to Z, low to high)', 'bs-store' ),
						1 => __( 'Descending (Z to A, high to low)', 'bs-store' ),
					),
				)
			),
			'BS_CART_REDIRECT'               => self::field(
				'select',
				__( 'After "Add to cart"', 'bs-store' ),
				'',
				array(
					'options' => array(
						0 => __( 'Stay on the page', 'bs-store' ),
						1 => __( 'Go to the cart', 'bs-store' ),
					),
				)
			),
			'BS_ATTRIBUTE_CATEGORY_DISPLAY'  => self::field( 'switch', __( 'Show "Choose options" in lists for products with variants', 'bs-store' ), __( 'A product with variants cannot go into the cart from a list; this button opens its page.', 'bs-store' ) ),
			'BS_DISPLAY_QTIES'               => self::field( 'switch', __( 'Show the quantity in stock', 'bs-store' ), __( 'For example "In stock (5 items)".', 'bs-store' ), array( 'section' => __( 'Product page', 'bs-store' ) ) ),
			'BS_LAST_QTIES'                  => self::field( 'number', __( 'Warn when stock is at or below', 'bs-store' ), __( 'Shows "Last items in stock". 0 for no warning.', 'bs-store' ) ),
			'BS_DISP_UNAVAILABLE_ATTR'       => self::field( 'switch', __( 'Show variants that are out of stock', 'bs-store' ) ),
			'BS_DISPLAY_DISCOUNT_PRICE'      => self::field( 'switch', __( 'Show the discounted price in quantity discounts', 'bs-store' ), __( 'Shows the new price instead of the discount (for example -5%).', 'bs-store' ) ),
			'BS_SHOW_CONDITION'              => self::field( 'switch', __( 'Show the product condition (new, used, refurbished)', 'bs-store' ) ),
		);
	}

	/**
	 * Stock settings, on the Products screen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function stock(): array {
		return array(
			'BS_STOCK_MANAGEMENT'              => self::field( 'switch', __( 'Track stock', 'bs-store' ), __( 'Stock goes down with every order.', 'bs-store' ), array( 'section' => __( 'Stock', 'bs-store' ) ) ),
			'BS_ORDER_OUT_OF_STOCK'            => self::field( 'switch', __( 'Allow ordering products that are out of stock', 'bs-store' ), __( 'Each product can override this.', 'bs-store' ) ),
			'BS_ADVANCED_STOCK_MANAGEMENT'     => self::field( 'switch', __( 'Use warehouses', 'bs-store' ), __( 'Stock per warehouse, supply orders and stock movements.', 'bs-store' ) ),
			'BS_FORCE_ASM_NEW_PRODUCT'         => self::field( 'switch', __( 'New products use warehouses', 'bs-store' ) ),
			'BS_DEFAULT_WAREHOUSE_NEW_PRODUCT' => self::field(
				'select',
				__( 'Warehouse of new products', 'bs-store' ),
				__( 'A new product that uses warehouses is placed in this one.', 'bs-store' ),
				array(
					'options' => array( Warehouse::class, 'name' ),
					'empty'   => __( 'None', 'bs-store' ),
				)
			),
			'BS_PACK_STOCK_TYPE'               => self::field(
				'select',
				__( 'Selling a pack lowers the stock of', 'bs-store' ),
				'',
				array(
					'options' => array(
						0 => __( 'The pack only', 'bs-store' ),
						1 => __( 'The products in the pack only', 'bs-store' ),
						2 => __( 'Both', 'bs-store' ),
					),
				)
			),
			'BS_LABEL_IN_STOCK_PRODUCTS'       => self::field( 'text', __( 'Text for products in stock', 'bs-store' ) ),
			'BS_LABEL_OOS_PRODUCTS_BOA'        => self::field( 'text', __( 'Text for products out of stock that can be ordered', 'bs-store' ) ),
			'BS_LABEL_OOS_PRODUCTS_BOD'        => self::field( 'text', __( 'Text for products out of stock that cannot be ordered', 'bs-store' ) ),
		);
	}

	/**
	 * Customer settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function customers(): array {
		return array(
			'BS_ONE_PHONE_AT_LEAST'      => self::field( 'switch', __( 'A phone number is required', 'bs-store' ), __( 'In every address.', 'bs-store' ) ),
			'BS_CART_FOLLOWING'          => self::field( 'switch', __( 'Bring back the last cart after logging in', 'bs-store' ), __( 'A customer who signs in on another device finds the cart left there. Off, each browser keeps its own cart.', 'bs-store' ) ),
			'BS_B2B_ENABLE'              => self::field( 'switch', __( 'Business customers (B2B)', 'bs-store' ), __( 'Adds company, tax number and website to customer accounts.', 'bs-store' ) ),
			'BS_CUSTOMER_NWSL'           => self::field( 'switch', __( 'Offer the newsletter', 'bs-store' ), __( 'Shows "Send me the newsletter" in the account details and the guest checkout.', 'bs-store' ) ),
			'BS_CUSTOMER_OPTIN'          => self::field( 'switch', __( 'Offer partner offers', 'bs-store' ), __( 'Shows "Send me offers from the shop\'s partners" in the account details.', 'bs-store' ) ),
			'BS_CUSTOMER_FULL_FIRSTNAME' => self::field( 'switch', __( 'Full first name in order and cart lists', 'bs-store' ), __( 'Off, lists show the initial only, for example J. Doe.', 'bs-store' ) ),
		);
	}

	/**
	 * Customer service settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function customer_service(): array {
		return array(
			'BS_CUSTOMER_SERVICE_SIGNATURE' => self::field( 'textarea', __( 'Reply template', 'bs-store' ), __( 'Pre-filled in the reply box of every conversation (Customers → Customer Service), for example a greeting and your signature.', 'bs-store' ) ),
		);
	}

	/**
	 * Store base slug and the URL patterns of store pages.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function urls(): array {
		$help   = __( 'Keywords in braces are replaced by the page values: {id}, {rewrite} (the friendly URL), {categories:/} (the category path followed by a slash). It must contain {id} or {rewrite}. Letters, digits, / - _ and . are allowed around them.', 'bs-store' );
		$fields = array(
			'BS_STORE_BASE_SLUG'          => self::field(
				'text',
				__( 'Store address', 'bs-store' ),
				__( 'First part of every store URL, for example shop gives /shop/... Lower-case letters, digits and hyphens.', 'bs-store' ),
				array(
					'section' => __( 'Addresses', 'bs-store' ),
					'check'   => array( RouteRules::class, 'is_valid_slug' ),
				)
			),
			'BS_ALLOW_ACCENTED_CHARS_URL' => self::field( 'switch', __( 'Keep letters of every alphabet in addresses', 'bs-store' ), __( 'On, a name like "Čokolada" or "Чоколада" keeps its letters in the friendly URL. Off, accents are dropped (čokolada → cokolada). Applies to friendly URLs made from now on.', 'bs-store' ) ),
			'BS_CANONICAL_REDIRECT'       => self::field(
				'select',
				__( 'Send old or wrong addresses to the right one', 'bs-store' ),
				__( 'When a page is opened through another address (for example after a product moved to another category).', 'bs-store' ),
				array(
					'options' => array(
						0 => __( 'No (the same page may then be found at several addresses)', 'bs-store' ),
						1 => __( 'Yes, temporary redirect 302 (while you set up the shop)', 'bs-store' ),
						2 => __( 'Yes, permanent redirect 301 (once the shop is live)', 'bs-store' ),
					),
				)
			),
			'BS_EMIT_SEO_FIELDS'          => self::field( 'switch', __( 'Tell search engines the main address and the languages', 'bs-store' ), __( 'Adds the canonical address and the links to the same page in other languages (hreflang) to every store page.', 'bs-store' ) ),
		);
		$labels = array(
			'product'      => __( 'Product pages', 'bs-store' ),
			'category'     => __( 'Category pages', 'bs-store' ),
			'manufacturer' => __( 'Brand pages', 'bs-store' ),
			'supplier'     => __( 'Supplier pages', 'bs-store' ),
		);
		foreach ( $labels as $route => $label ) {
			$fields[ 'BS_ROUTE_' . $route . '_rule' ] = self::field(
				'text',
				$label,
				$help,
				array( 'check' => static fn( string $rule ): bool => RouteRules::is_valid( $route, $rule ) ) + ( 'product' === $route ? array( 'section' => __( 'Address patterns', 'bs-store' ) ) : array() )
			);
		}

		return $fields;
	}

	/**
	 * Shop contact details (printed on invoices and emails) and the Our stores page (/shop/stores/).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function contacts(): array {
		return array(
			'BS_SHOP_NAME'              => self::field( 'text', __( 'Shop name', 'bs-store' ), '', array( 'section' => __( 'Contact details', 'bs-store' ) ) ),
			'BS_SHOP_EMAIL'             => self::field( 'text', __( 'Shop email', 'bs-store' ), __( 'Shown to customers and used as sender of store emails.', 'bs-store' ) ),
			'BS_SHOP_DETAILS'           => self::field( 'textarea', __( 'Registration details', 'bs-store' ), __( 'Company registration and tax numbers, printed on invoices.', 'bs-store' ) ),
			'BS_SHOP_ADDR1'             => self::field( 'text', __( 'Address', 'bs-store' ) ),
			'BS_SHOP_ADDR2'             => self::field( 'text', __( 'Address (line 2)', 'bs-store' ) ),
			'BS_SHOP_CODE'              => self::field( 'text', __( 'Postcode', 'bs-store' ) ),
			'BS_SHOP_CITY'              => self::field( 'text', __( 'City', 'bs-store' ) ),
			'BS_SHOP_COUNTRY_ID'        => self::field(
				'select',
				__( 'Country', 'bs-store' ),
				'',
				array(
					'options' => array( Country::class, 'name' ),
					'empty'   => __( 'Choose a country', 'bs-store' ),
				)
			),
			'BS_SHOP_STATE_ID'          => self::field(
				'select',
				__( 'State', 'bs-store' ),
				'',
				array(
					'options' => array( State::class, 'name' ),
					'empty'   => __( 'None', 'bs-store' ),
				)
			),
			'BS_SHOP_PHONE'             => self::field( 'text', __( 'Phone', 'bs-store' ) ),
			'BS_SHOP_FAX'               => self::field( 'text', __( 'Fax', 'bs-store' ) ),
			'BS_STORES_DISPLAY_FOOTER'  => self::field( 'switch', __( 'Link to our stores in the footer', 'bs-store' ), __( 'Added to the theme\'s footer menu (Appearance → Menus, footer copyright menu) while at least one store is enabled.', 'bs-store' ), array( 'section' => __( 'Our stores page', 'bs-store' ) ) ),
			'BS_STORES_DISPLAY_SITEMAP' => self::field( 'switch', __( 'List our stores in the sitemap', 'bs-store' ) ),
			'BS_STORES_SIMPLIFIED'      => self::field( 'switch', __( 'Show the store list without a map', 'bs-store' ), __( 'The map also needs a Google Maps API key (Preferences → General).', 'bs-store' ) ),
			'BS_STORES_CENTER_LAT'      => self::field( 'text', __( 'Map centre latitude', 'bs-store' ), __( 'Where the store map opens, for example 45.2671.', 'bs-store' ) ),
			'BS_STORES_CENTER_LONG'     => self::field( 'text', __( 'Map centre longitude', 'bs-store' ), __( 'For example 19.8335.', 'bs-store' ) ),
		);
	}

	/**
	 * Physical stores.
	 */
	private static function stores(): CrudScreen {
		return new CrudScreen(
			'bs-store-stores',
			__( 'Stores', 'bs-store' ),
			Store::class,
			array(
				'name'       => __( 'Store', 'bs-store' ),
				'address1'   => __( 'Address', 'bs-store' ),
				'city'       => __( 'City', 'bs-store' ),
				'postcode'   => __( 'Postcode', 'bs-store' ),
				'id_country' => __( 'Country', 'bs-store' ),
				'phone'      => __( 'Phone', 'bs-store' ),
				'active'     => __( 'Enabled', 'bs-store' ),
			),
			array(
				'name'       => self::field( 'text', __( 'Name', 'bs-store' ) ),
				'address1'   => self::field( 'text', __( 'Address', 'bs-store' ) ),
				'address2'   => self::field( 'text', __( 'Address (line 2)', 'bs-store' ) ),
				'postcode'   => self::field( 'text', __( 'Postcode', 'bs-store' ) ),
				'city'       => self::field( 'text', __( 'City', 'bs-store' ) ),
				'id_country' => self::field( 'select', __( 'Country', 'bs-store' ), '', array( 'options' => array( Country::class, 'name' ) ) ),
				'id_state'   => self::field(
					'select',
					__( 'State', 'bs-store' ),
					'',
					array(
						'options' => array( State::class, 'name' ),
						'empty'   => __( 'None', 'bs-store' ),
					)
				),
				'latitude'   => self::field( 'text', __( 'Latitude', 'bs-store' ), __( 'Position on the map, for example 45.2671. Right-click the place in Google Maps to copy it.', 'bs-store' ) ),
				'longitude'  => self::field( 'text', __( 'Longitude', 'bs-store' ), __( 'For example 19.8335.', 'bs-store' ) ),
				'phone'      => self::field( 'text', __( 'Phone', 'bs-store' ) ),
				'fax'        => self::field( 'text', __( 'Fax', 'bs-store' ) ),
				'email'      => self::field( 'text', __( 'Email', 'bs-store' ) ),
				'hours'      => self::field( 'textarea', __( 'Opening hours', 'bs-store' ), __( 'One line per day, Monday first, for example 09:00 - 19:00. Leave a line empty for a closed day.', 'bs-store' ) ),
				'id_image'   => self::field( 'media', __( 'Picture', 'bs-store' ) ),
				'note'       => self::field( 'html', __( 'Note', 'bs-store' ) ),
				'active'     => self::field( 'switch', __( 'Enabled', 'bs-store' ) ),
			)
		);
	}

	/**
	 * Maintenance settings; the storefront enforces them.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function maintenance(): array {
		return array(
			'BS_SHOP_ENABLE'    => self::field( 'switch', __( 'Shop is open', 'bs-store' ), __( 'When off, visitors see a maintenance page instead of the store.', 'bs-store' ) ),
			'BS_MAINTENANCE_IP' => self::field( 'text', __( 'IP addresses that still see the store', 'bs-store' ), __( 'Separate them with commas. Logged-in administrators always see it.', 'bs-store' ) ),
		);
	}
}
