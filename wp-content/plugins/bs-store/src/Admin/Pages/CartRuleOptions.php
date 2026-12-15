<?php
/**
 * The choices offered by the cart rule editor.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\Shop;

/**
 * Read once per editor page.
 */
final class CartRuleOptions {

	/**
	 * Every list of the editor: id => label.
	 *
	 * @param int  $id_cart_rule Rule being edited (left out of the compatible rules).
	 * @param bool $multistore   Whether the shop list is shown.
	 * @return array{currencies:array<int,string>,groups:array<int,string>,countries:array<int,string>,carriers:array<int,string>,shops:array<int,string>,cart_rules:array<int,string>,product_types:array<string,array{label:string,options:array<int,string>}>}
	 */
	public static function all( int $id_cart_rule, bool $multistore ): array {
		$carriers = array();
		// Carriers are chosen by reference: an edited carrier gets a new id but keeps its reference.
		foreach ( Carrier::paginate(
			array(
				'per_page' => 500,
				'orderby'  => 'name',
			)
		)['rows'] as $carrier ) {
			$carriers[ (int) $carrier->get( 'id_reference' ) ] = (string) $carrier->get( 'name' );
		}
		$rules = CartRule::options( 'name' );
		unset( $rules[ $id_cart_rule ] );

		return array(
			'currencies'    => Currency::options( 'name' ),
			'groups'        => Group::options( 'name' ),
			'countries'     => Country::options( 'name' ),
			'carriers'      => $carriers,
			'shops'         => $multistore ? Shop::options( 'name' ) : array(),
			'cart_rules'    => $rules,
			'product_types' => self::product_types(),
		);
	}

	/**
	 * Kinds of product rules other than products (those use the product picker), with their choices.
	 *
	 * @return array<string,array{label:string,options:array<int,string>}>
	 */
	private static function product_types(): array {
		$choices = CatalogPriceRulesPage::condition_choices();

		return array(
			'categories'    => array(
				'label'   => __( 'Categories', 'bs-store' ),
				'options' => $choices['category']['options'],
			),
			'attributes'    => array(
				'label'   => __( 'Attributes', 'bs-store' ),
				'options' => $choices['attribute']['options'],
			),
			'manufacturers' => array(
				'label'   => __( 'Brands', 'bs-store' ),
				'options' => $choices['manufacturer']['options'],
			),
			'suppliers'     => array(
				'label'   => __( 'Suppliers', 'bs-store' ),
				'options' => $choices['supplier']['options'],
			),
		);
	}
}
