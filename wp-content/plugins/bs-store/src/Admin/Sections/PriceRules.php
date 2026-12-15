<?php
/**
 * Price Rules menu: cart rules (vouchers) and catalog price rules.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CartRulesPage;
use BlazingSun\Store\Admin\Pages\CatalogPriceRulesPage;
use BlazingSun\Store\Admin\SettingsScreen;

/**
 * Price Rules section.
 */
final class PriceRules {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Price Rules', 'bs-store' ),
			'icon'     => 'dashicons-tag',
			'position' => 40,
			'screens'  => array(
				new CustomScreen( CartRulesPage::SLUG, __( 'Cart Rules', 'bs-store' ), CartRulesPage::class ),
				new CustomScreen( CatalogPriceRulesPage::SLUG, __( 'Catalog Price Rules', 'bs-store' ), CatalogPriceRulesPage::class ),
			),
		);
	}
}
