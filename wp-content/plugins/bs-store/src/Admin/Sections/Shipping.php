<?php
/**
 * Shipping menu: carriers and shipping preferences.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CarrierPage;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Carrier;

/**
 * Shipping section.
 */
final class Shipping {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Shipping', 'bs-store' ),
			'icon'     => 'dashicons-car',
			'position' => 50,
			'screens'  => array(
				new CustomScreen( CarrierPage::SLUG, __( 'Carriers', 'bs-store' ), CarrierPage::class ),
				self::preferences(),
			),
		);
	}

	/**
	 * Shipping preferences.
	 */
	private static function preferences(): SettingsScreen {
		return new SettingsScreen(
			'bs-store-shipping',
			__( 'Preferences', 'bs-store' ),
			array(
				'BS_SHIPPING_HANDLING'     => array(
					'label' => __( 'Handling charges', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Added to the shipping cost of every carrier that has "Add handling costs" switched on. Without tax.', 'bs-store' ),
				),
				'BS_SHIPPING_FREE_PRICE'   => array(
					'label' => __( 'Free shipping from this order total', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Orders of at least this amount ship for free. 0 switches it off.', 'bs-store' ),
				),
				'BS_SHIPPING_FREE_WEIGHT'  => array(
					'label' => __( 'Free shipping from this weight', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Orders of at least this weight ship for free. 0 switches it off.', 'bs-store' ),
				),
				'BS_CARRIER_DEFAULT'       => array(
					'label'   => __( 'Default carrier', 'bs-store' ),
					'type'    => 'select',
					'options' => array( Carrier::class, 'name' ),
					'help'    => __( 'Chosen for the customer until they pick another one.', 'bs-store' ),
				),
				'BS_CARRIER_DEFAULT_SORT'  => array(
					'label'   => __( 'Sort carriers by', 'bs-store' ),
					'type'    => 'select',
					'options' => array(
						0 => __( 'Price', 'bs-store' ),
						1 => __( 'Position', 'bs-store' ),
					),
					'help'    => __( 'Order of the carriers the customer chooses from at checkout.', 'bs-store' ),
				),
				'BS_CARRIER_DEFAULT_ORDER' => array(
					'label'   => __( 'Order', 'bs-store' ),
					'type'    => 'select',
					'options' => array(
						0 => __( 'Lowest first', 'bs-store' ),
						1 => __( 'Highest first', 'bs-store' ),
					),
				),
			)
		);
	}
}
