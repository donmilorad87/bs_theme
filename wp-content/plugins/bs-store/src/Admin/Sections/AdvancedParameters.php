<?php
/**
 * Advanced Parameters menu: configuration information, logs, settings, multistore and the webservice.
 *
 * Left out of thirty bees' Advanced Parameters: Performance and E-mail (the theme has its own),
 * DB Backup and SQL Manager (not safe on shared hosting).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CsvImportPage;
use BlazingSun\Store\Admin\Pages\InformationPage;
use BlazingSun\Store\Admin\Pages\LogsPage;
use BlazingSun\Store\Admin\Pages\ShopImportPage;
use BlazingSun\Store\Admin\Pages\WooImportPage;
use BlazingSun\Store\Admin\Pages\WebservicePage;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Log;
use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\ShopGroup;
use BlazingSun\Store\Model\ShopUrl;
use BlazingSun\Store\Service\Api\ApiPolicy;

/**
 * Advanced Parameters section.
 */
final class AdvancedParameters {

	/** Screens that only matter with multistore on; InformationPage warns on them while it is off. */
	public const MULTISTORE_SLUGS = array( 'bs-store-shop-groups', 'bs-store-shops', 'bs-store-shop-urls' );

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Advanced Parameters', 'bs-store' ),
			'icon'     => 'dashicons-admin-tools',
			'position' => 80,
			'screens'  => array(
				new CustomScreen( 'bs-store-information', __( 'Configuration Information', 'bs-store' ), InformationPage::class ),
				new CustomScreen( 'bs-store-logs', __( 'Logs', 'bs-store' ), LogsPage::class ),
				new CustomScreen( CsvImportPage::SLUG, __( 'CSV Import', 'bs-store' ), CsvImportPage::class ),
				new CustomScreen( ShopImportPage::SLUG, __( 'Import from thirty bees', 'bs-store' ), ShopImportPage::class ),
				new CustomScreen( WooImportPage::SLUG, __( 'Import from WooCommerce', 'bs-store' ), WooImportPage::class ),
				self::settings(),
				...self::multistore(),
				new CustomScreen( 'bs-store-webservice', __( 'Webservice', 'bs-store' ), WebservicePage::class ),
				self::store_api(),
			),
		);
	}

	/**
	 * Store API: the public API for a separate shop front (website or mobile app), see docs/API.md.
	 */
	private static function store_api(): SettingsScreen {
		return new SettingsScreen(
			'bs-store-api',
			__( 'Store API', 'bs-store' ),
			array(
				'BS_API_HEADLESS'        => array(
					'label' => __( 'Store API for apps', 'bs-store' ),
					'type'  => 'switch',
					'help'  => __( 'Lets a mobile app or a separate website show the catalogue and take orders: customers sign in with a token from the theme and carry their cart in a header. Off, the store works only through this site.', 'bs-store' ),
				),
				'BS_API_ALLOWED_ORIGINS' => array(
					'label' => __( 'Websites allowed to call the API', 'bs-store' ),
					'type'  => 'textarea',
					'help'  => __( 'One address per line, e.g. https://app.example.com (no path). Browsers on other websites are refused. Leave empty if only this site and mobile apps use the API.', 'bs-store' ),
					'check' => array( ApiPolicy::class, 'origins_valid' ),
				),
				'BS_API_RETURN_URLS'     => array(
					'label' => __( 'Return addresses after payment', 'bs-store' ),
					'type'  => 'textarea',
					'help'  => __( 'One address beginning per line, e.g. myshop://checkout or https://app.example.com/return/. After paying on the payment provider\'s page, customers of an app go back only to an address that starts with one of these.', 'bs-store' ),
					'check' => array( ApiPolicy::class, 'return_prefixes_valid' ),
				),
			)
		);
	}

	/**
	 * Settings of the section.
	 */
	private static function settings(): SettingsScreen {
		return new SettingsScreen(
			'bs-store-advanced-settings',
			__( 'Advanced Settings', 'bs-store' ),
			array(
				'BS_LOGS_BY_EMAIL'            => array(
					'label'   => __( 'E-mail log entries to the site admin', 'bs-store' ),
					'type'    => 'select',
					'options' => array(
						1 => __( 'Everything', 'bs-store' ),
						2 => __( 'Warnings and worse', 'bs-store' ),
						3 => __( 'Errors and worse', 'bs-store' ),
						4 => __( 'Major issues (crashes) only', 'bs-store' ),
						5 => __( 'Never', 'bs-store' ),
					),
					'help'    => __( 'Every entry is kept under Logs; from this level up it is also sent to the admin e-mail address of the site.', 'bs-store' ),
				),
				'BS_MULTISHOP_FEATURE_ACTIVE' => array(
					'label' => __( 'Multistore', 'bs-store' ),
					'type'  => 'switch',
					'help'  => __( 'Run several shops from this site, each on its own address. Leave off for a single shop.', 'bs-store' ),
				),
				'BS_WEBSERVICE'               => array(
					'label' => __( 'Webservice', 'bs-store' ),
					'type'  => 'switch',
					'help'  => __( 'Lets other programs, such as an ERP, read and change store data with a key from the Webservice page.', 'bs-store' ),
				),
			)
		);
	}

	/**
	 * Shop groups, shops, and the addresses of each shop (listed on the shop's form).
	 *
	 * @return CrudScreen[]
	 */
	private static function multistore(): array {
		$name   = array(
			'label' => __( 'Name', 'bs-store' ),
			'type'  => 'text',
		);
		$active = array(
			'label' => __( 'Enabled', 'bs-store' ),
			'type'  => 'switch',
		);

		return array(
			new CrudScreen(
				self::MULTISTORE_SLUGS[0],
				__( 'Multistore', 'bs-store' ),
				ShopGroup::class,
				array(
					'name'           => __( 'Shop group', 'bs-store' ),
					'share_customer' => __( 'Shares customers', 'bs-store' ),
					'share_order'    => __( 'Shares orders', 'bs-store' ),
					'share_stock'    => __( 'Shares stock', 'bs-store' ),
					'active'         => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'           => $name,
					'share_customer' => array(
						'label' => __( 'Share customers', 'bs-store' ),
						'type'  => 'switch',
						'help'  => __( 'A customer account works in every shop of the group.', 'bs-store' ),
					),
					'share_order'    => array(
						'label' => __( 'Share orders', 'bs-store' ),
						'type'  => 'switch',
						'help'  => __( 'Customers see their orders from every shop of the group. Needs shared customers.', 'bs-store' ),
					),
					'share_stock'    => array(
						'label' => __( 'Share stock', 'bs-store' ),
						'type'  => 'switch',
						'help'  => __( 'The shops of the group sell from the same stock quantities.', 'bs-store' ),
					),
					'active'         => $active,
				)
			),
			new CrudScreen(
				self::MULTISTORE_SLUGS[1],
				__( 'Shops', 'bs-store' ),
				Shop::class,
				array(
					'name'          => __( 'Shop', 'bs-store' ),
					'id_shop_group' => __( 'Shop group', 'bs-store' ),
					'active'        => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'          => $name,
					'id_shop_group' => array(
						'label'   => __( 'Shop group', 'bs-store' ),
						'type'    => 'select',
						'options' => array( ShopGroup::class, 'name' ),
						'help'    => __( 'Shops of one group can share customers, orders and stock.', 'bs-store' ),
					),
					'active'        => $active,
				)
			),
			self::urls(),
		);
	}

	/**
	 * Addresses of a shop.
	 */
	private static function urls(): CrudScreen {
		return new CrudScreen(
			self::MULTISTORE_SLUGS[2],
			__( 'Addresses of this shop', 'bs-store' ),
			ShopUrl::class,
			array(
				'domain'      => __( 'Domain', 'bs-store' ),
				'virtual_uri' => __( 'Folder', 'bs-store' ),
				'main'        => __( 'Main address', 'bs-store' ),
				'active'      => __( 'Enabled', 'bs-store' ),
			),
			array(
				'domain'       => array(
					'label' => __( 'Domain', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Without http:// or a slash, for example shop.example.com.', 'bs-store' ),
				),
				'domain_ssl'   => array(
					'label' => __( 'Secure domain', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Domain used over https, if it is a different one. Usually the same as above.', 'bs-store' ),
				),
				'physical_uri' => array(
					'label' => __( 'WordPress folder', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'The folder WordPress is installed in, for example / or /blog/.', 'bs-store' ),
				),
				'virtual_uri'  => array(
					'label' => __( 'Shop folder', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Optional folder that leads to this shop, for example en/ for example.com/en/. Leave empty when the shop has its own domain.', 'bs-store' ),
				),
				'main'         => array(
					'label' => __( 'Main address', 'bs-store' ),
					'type'  => 'switch',
					'help'  => __( 'The address a shop is known by. Marking this one clears the mark on the shop’s other addresses.', 'bs-store' ),
				),
				'active'       => array(
					'label' => __( 'Enabled', 'bs-store' ),
					'type'  => 'switch',
				),
			),
			'id_shop',
			self::MULTISTORE_SLUGS[1]
		);
	}
}
