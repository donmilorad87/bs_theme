<?php
/**
 * Marketplace menu of the store: sellers, their products, commissions, payouts, exchanges, categories and settings.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Service\CategoryTree;
use BlazingSun\StoreMarketplace\Admin\Pages\EarningsPage;
use BlazingSun\StoreMarketplace\Admin\Pages\PayoutsPage;
use BlazingSun\StoreMarketplace\Admin\Pages\ProductsPage;
use BlazingSun\StoreMarketplace\Admin\Pages\SellersPage;
use BlazingSun\StoreMarketplace\Exchange\ExchangesPage;
use BlazingSun\StoreMarketplace\Model\SellerCategory;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Added to the store's menu bar through the bs_store_section_classes filter; the store's controller serves the screens.
 */
final class Marketplace {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Marketplace', 'bs-store-marketplace' ),
			'icon'     => 'dashicons-store',
			'position' => 35,
			'screens'  => array(
				new CustomScreen( SellersPage::SLUG, __( 'Sellers', 'bs-store-marketplace' ), SellersPage::class ),
				new CustomScreen( ProductsPage::SLUG, __( 'Seller products', 'bs-store-marketplace' ), ProductsPage::class ),
				new CustomScreen( EarningsPage::SLUG, __( 'Commissions', 'bs-store-marketplace' ), EarningsPage::class ),
				new CustomScreen( PayoutsPage::SLUG, __( 'Payouts', 'bs-store-marketplace' ), PayoutsPage::class ),
				new CustomScreen( ExchangesPage::SLUG, __( 'Exchanges', 'bs-store-marketplace' ), ExchangesPage::class ),
				self::categories(),
				self::settings(),
				self::exchange_settings(),
			),
		);
	}

	/**
	 * Categories open to sellers, each with an optional commission.
	 */
	private static function categories(): CrudScreen {
		return new CrudScreen(
			'bs-store-mp-categories',
			__( 'Seller categories', 'bs-store-marketplace' ),
			SellerCategory::class,
			array(
				'id_category' => __( 'Category', 'bs-store-marketplace' ),
				'open'        => __( 'Open to sellers', 'bs-store-marketplace' ),
				'commission'  => __( 'Commission (%)', 'bs-store-marketplace' ),
			),
			array(
				'id_category' => array(
					'label'   => __( 'Category', 'bs-store-marketplace' ),
					'type'    => 'select',
					'options' => static fn(): array => CategoryTree::options( Category::tree_rows() ),
					'help'    => __( 'Sellers can put products only in the categories listed here and switched on.', 'bs-store-marketplace' ),
				),
				'open'        => array(
					'label' => __( 'Open to sellers', 'bs-store-marketplace' ),
					'type'  => 'switch',
				),
				'commission'  => array(
					'label' => __( 'Commission (%)', 'bs-store-marketplace' ),
					'type'  => 'text',
					'help'  => __( 'Percentage the site keeps of sales in this category, for example 12.5. Leave empty to use the default commission. A seller\'s own commission wins over this one.', 'bs-store-marketplace' ),
				),
			)
		);
	}

	/**
	 * Marketplace settings.
	 */
	private static function settings(): SettingsScreen {
		$whole = static fn( int $max ): callable => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value <= $max;

		return new SettingsScreen(
			'bs-store-mp-settings',
			__( 'Marketplace settings', 'bs-store-marketplace' ),
			array(
				'BS_MP_AUTO_APPROVE'  => array(
					'label' => __( 'Open new shops at once', 'bs-store-marketplace' ),
					'type'  => 'switch',
					'help'  => __( 'Off: you approve every new seller under Marketplace → Sellers. On: a shop opens as soon as a customer applies.', 'bs-store-marketplace' ),
				),
				'BS_MP_MODERATION'    => array(
					'label' => __( 'Check new products', 'bs-store-marketplace' ),
					'type'  => 'switch',
					'help'  => __( 'On: a seller\'s new product is shown only after you approve it under Marketplace → Seller products. Off: it is shown as soon as the seller switches it on.', 'bs-store-marketplace' ),
				),
				'BS_MP_COMMISSION'    => array(
					'label' => __( 'Default commission (%)', 'bs-store-marketplace' ),
					'type'  => 'text',
					'help'  => __( 'Percentage the site keeps of each sale, counted on the products without tax after discounts. Shipping is not counted.', 'bs-store-marketplace' ),
					'check' => static fn( string $value ): bool => null !== SellerRules::rate( $value ),
				),
				'BS_MP_SETTLE_STATE'  => array(
					'label'   => __( 'Earnings can be paid out at status', 'bs-store-marketplace' ),
					'type'    => 'select',
					'options' => array( OrderState::class, 'name' ),
					'help'    => __( 'When an order reaches this status (usually Delivered), the sellers\' earnings of that order count down the waiting days below.', 'bs-store-marketplace' ),
				),
				'BS_MP_SETTLE_DAYS'   => array(
					'label' => __( 'Waiting days before payout', 'bs-store-marketplace' ),
					'type'  => 'number',
					'help'  => __( 'Days after that status before the money becomes available to pay out, for returns and complaints.', 'bs-store-marketplace' ),
					'check' => $whole( 365 ),
				),
				'BS_MP_MAX_PRODUCTS'  => array(
					'label' => __( 'Most products per seller', 'bs-store-marketplace' ),
					'type'  => 'number',
					'check' => $whole( 100000 ),
				),
				'BS_MP_PRODUCT_TYPES' => array(
					'label'   => __( 'Sellers may sell', 'bs-store-marketplace' ),
					'type'    => 'select',
					'options' => array(
						'both'     => __( 'Products that are shipped and virtual products', 'bs-store-marketplace' ),
						'standard' => __( 'Only products that are shipped', 'bs-store-marketplace' ),
						'virtual'  => __( 'Only virtual products (services, nothing shipped)', 'bs-store-marketplace' ),
					),
				),
				'BS_MP_IMAGE_MAX_KB'  => array(
					'label' => __( 'Largest image upload (KB)', 'bs-store-marketplace' ),
					'type'  => 'number',
					'help'  => __( 'Applies to product images, shop logos and banners that sellers upload.', 'bs-store-marketplace' ),
					'check' => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value >= 50 && (int) $value <= 20480,
				),
			)
		);
	}

	/**
	 * Exchange settings (BS Exchange: sellers swap products, the difference is paid through the store).
	 */
	private static function exchange_settings(): SettingsScreen {
		return new SettingsScreen(
			'bs-store-mp-exchange-settings',
			__( 'Exchange settings', 'bs-store-marketplace' ),
			array(
				'BS_MP_EXCHANGE'            => array(
					'label' => __( 'Exchanges between sellers', 'bs-store-marketplace' ),
					'type'  => 'switch',
					'help'  => __( 'On: sellers may tick "Open to exchange" on their products and offer one of their products for another seller\'s. Off: no new offers; exchanges already accepted can be finished.', 'bs-store-marketplace' ),
				),
				'BS_MP_EXCHANGE_DAYS'       => array(
					'label' => __( 'Days to answer or settle', 'bs-store-marketplace' ),
					'type'  => 'number',
					'help'  => __( 'An offer not answered within these days ends. So does an accepted exchange whose addresses or payment are not done in time (the held products go back on sale). An order waiting for a bank wire stops the clock.', 'bs-store-marketplace' ),
					'check' => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value >= 1 && (int) $value <= 365,
				),
				'BS_MP_EXCHANGE_COMMISSION' => array(
					'label' => __( 'Commission on the difference (%)', 'bs-store-marketplace' ),
					'type'  => 'text',
					'help'  => __( 'Percentage the site keeps of the difference one seller pays the other. Leave empty to use the default commission.', 'bs-store-marketplace' ),
					'check' => static fn( string $value ): bool => '' === trim( $value ) || null !== SellerRules::rate( $value ),
				),
				'BS_MP_EXCHANGE_SHIPPING'   => array(
					'label'   => __( 'Shipping of exchanged items', 'bs-store-marketplace' ),
					'type'    => 'select',
					'options' => array(
						'sender'   => __( 'Each seller pays for sending their own item', 'bs-store-marketplace' ),
						'receiver' => __( 'Each seller pays for the item they receive (they settle it between themselves)', 'bs-store-marketplace' ),
					),
					'help'    => __( 'Shown on the exchange checkout. Sellers send the items themselves; no shipping is charged through the shop.', 'bs-store-marketplace' ),
				),
			)
		);
	}
}
