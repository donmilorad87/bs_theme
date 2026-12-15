<?php
/**
 * Localization menu: defaults, zones, countries, states, currencies, taxes and tax rules.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Model\Tax;
use BlazingSun\Store\Model\TaxRule;
use BlazingSun\Store\Model\TaxRulesGroup;
use BlazingSun\Store\Model\Zone;

/**
 * Localization section.
 */
final class Localization {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Localization', 'bs-store' ),
			'icon'     => 'dashicons-admin-site-alt3',
			'position' => 60,
			'screens'  => self::screens(),
		);
	}

	/**
	 * Screens of the section.
	 *
	 * @return array<int,CrudScreen|SettingsScreen>
	 */
	private static function screens(): array {
		$name   = array(
			'label' => __( 'Name', 'bs-store' ),
			'type'  => 'text',
		);
		$active = array(
			'label' => __( 'Enabled', 'bs-store' ),
			'type'  => 'switch',
		);
		$zone   = array(
			'label'   => __( 'Zone', 'bs-store' ),
			'type'    => 'select',
			'options' => array( Zone::class, 'name' ),
		);

		return array(
			new SettingsScreen(
				'bs-store-localization',
				__( 'Localization', 'bs-store' ),
				array(
					'BS_COUNTRY_DEFAULT'  => array(
						'label'   => __( 'Default country', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Country::class, 'name' ),
						'help'    => __( 'Used for taxes and shipping until the customer gives an address.', 'bs-store' ),
					),
					'BS_CURRENCY_DEFAULT' => array(
						'label'   => __( 'Default currency', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Currency::class, 'name' ),
						'help'    => __( 'Product prices are entered in this currency. Changing it does not convert existing prices.', 'bs-store' ),
					),
					'BS_TAX'              => array(
						'label' => __( 'Enable tax', 'bs-store' ),
						'type'  => 'switch',
						'help'  => __( 'Switch off to sell every product without tax.', 'bs-store' ),
					),
					'BS_WEIGHT_UNIT'      => array(
						'label' => __( 'Weight unit', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'For example kg.', 'bs-store' ),
					),
					'BS_DISTANCE_UNIT'    => array(
						'label' => __( 'Distance unit', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'For example km.', 'bs-store' ),
					),
					'BS_VOLUME_UNIT'      => array(
						'label' => __( 'Volume unit', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'For example L.', 'bs-store' ),
					),
					'BS_DIMENSION_UNIT'   => array(
						'label' => __( 'Dimension unit', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'For example cm.', 'bs-store' ),
					),
				)
			),
			new CrudScreen(
				'bs-store-zones',
				__( 'Zones', 'bs-store' ),
				Zone::class,
				array(
					'name'   => __( 'Zone', 'bs-store' ),
					'active' => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'   => $name,
					'active' => $active,
				)
			),
			new CrudScreen(
				'bs-store-countries',
				__( 'Countries', 'bs-store' ),
				Country::class,
				array(
					'name'        => __( 'Country', 'bs-store' ),
					'iso_code'    => __( 'ISO code', 'bs-store' ),
					'call_prefix' => __( 'Call prefix', 'bs-store' ),
					'id_zone'     => __( 'Zone', 'bs-store' ),
					'active'      => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'                       => $name,
					'iso_code'                   => array(
						'label' => __( 'ISO code', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Two or three letters, for example RS.', 'bs-store' ),
					),
					'call_prefix'                => array(
						'label' => __( 'Call prefix', 'bs-store' ),
						'type'  => 'number',
						'help'  => __( 'International dialling code without the plus sign, for example 381.', 'bs-store' ),
					),
					'id_currency'                => array(
						'label'   => __( 'Default currency', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Currency::class, 'name' ),
						'empty'   => __( 'Default store currency', 'bs-store' ),
					),
					'id_zone'                    => $zone,
					'need_zip_code'              => array(
						'label' => __( 'Does it need a postcode?', 'bs-store' ),
						'type'  => 'switch',
					),
					'zip_code_format'            => array(
						'label' => __( 'Postcode format', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'N for a digit, L for a letter, C for the country ISO code. Example for Serbia: NNNNN. Leave empty to accept anything.', 'bs-store' ),
					),
					'active'                     => $active,
					'contains_states'            => array(
						'label' => __( 'Contains states', 'bs-store' ),
						'type'  => 'switch',
					),
					'need_identification_number' => array(
						'label' => __( 'Ask for a tax identification number?', 'bs-store' ),
						'type'  => 'switch',
					),
					'display_tax_label'          => array(
						'label' => __( 'Show the tax label (e.g. "tax incl.")', 'bs-store' ),
						'type'  => 'switch',
					),
				)
			),
			new CrudScreen(
				'bs-store-states',
				__( 'States', 'bs-store' ),
				State::class,
				array(
					'name'       => __( 'Name', 'bs-store' ),
					'iso_code'   => __( 'ISO code', 'bs-store' ),
					'id_zone'    => __( 'Zone', 'bs-store' ),
					'id_country' => __( 'Country', 'bs-store' ),
					'active'     => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'       => $name,
					'iso_code'   => array(
						'label' => __( 'ISO code', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'One to four characters, for example NY.', 'bs-store' ),
					),
					'id_country' => array(
						'label'   => __( 'Country', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Country::class, 'name' ),
					),
					'id_zone'    => $zone,
					'active'     => $active,
				)
			),
			new CrudScreen(
				'bs-store-currencies',
				__( 'Currencies', 'bs-store' ),
				Currency::class,
				array(
					'name'            => __( 'Currency', 'bs-store' ),
					'iso_code'        => __( 'ISO code', 'bs-store' ),
					'iso_code_num'    => __( 'ISO code number', 'bs-store' ),
					'sign'            => __( 'Symbol', 'bs-store' ),
					'conversion_rate' => __( 'Exchange rate', 'bs-store' ),
					'active'          => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'            => $name,
					'iso_code'        => array(
						'label' => __( 'ISO code', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Three letters, for example RSD or EUR.', 'bs-store' ),
					),
					'iso_code_num'    => array(
						'label' => __( 'Numeric ISO code', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Three digits, for example 941 for RSD.', 'bs-store' ),
					),
					'sign'            => array(
						'label' => __( 'Symbol', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Shown next to prices, for example € or din.', 'bs-store' ),
					),
					'conversion_rate' => array(
						'label' => __( 'Exchange rate', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'How many units of this currency equal one unit of the default currency.', 'bs-store' ),
					),
					'format'          => array(
						'label'   => __( 'Currency format', 'bs-store' ),
						'type'    => 'select',
						'options' => array(
							1 => 'X0,000.00',
							2 => '0 000,00X',
							3 => 'X0.000,00',
							4 => '0,000.00X',
							5 => "X0'000.00",
						),
						'help'    => __( 'X is the symbol.', 'bs-store' ),
					),
					'decimals'        => array(
						'label' => __( 'Show decimals', 'bs-store' ),
						'type'  => 'switch',
					),
					'decimal_places'  => array(
						'label' => __( 'Decimal places', 'bs-store' ),
						'type'  => 'number',
					),
					'blank'           => array(
						'label' => __( 'Space between symbol and price', 'bs-store' ),
						'type'  => 'switch',
					),
					'active'          => $active,
				)
			),
			new CrudScreen(
				'bs-store-taxes',
				__( 'Taxes', 'bs-store' ),
				Tax::class,
				array(
					'name'   => __( 'Name', 'bs-store' ),
					'rate'   => __( 'Rate (%)', 'bs-store' ),
					'active' => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'   => array(
						'label' => __( 'Name', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Shown on invoices, for example PDV 20%.', 'bs-store' ),
					),
					'rate'   => array(
						'label'  => __( 'Rate', 'bs-store' ),
						'type'   => 'text',
						'help'   => __( 'For example 20 or 8.5.', 'bs-store' ),
						'suffix' => '%',
					),
					'active' => $active,
				)
			),
			new CrudScreen(
				'bs-store-tax-rules-groups',
				__( 'Tax Rules', 'bs-store' ),
				TaxRulesGroup::class,
				array(
					'name'   => __( 'Name', 'bs-store' ),
					'active' => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'   => $name,
					'active' => $active,
				)
			),
			new CrudScreen(
				'bs-store-tax-rule',
				__( 'Tax rules of this group', 'bs-store' ),
				TaxRule::class,
				array(
					'id_country'   => __( 'Country', 'bs-store' ),
					'id_state'     => __( 'State', 'bs-store' ),
					'zipcode_from' => __( 'Postcode from', 'bs-store' ),
					'zipcode_to'   => __( 'Postcode to', 'bs-store' ),
					'behavior'     => __( 'Behaviour', 'bs-store' ),
					'id_tax'       => __( 'Tax', 'bs-store' ),
					'description'  => __( 'Description', 'bs-store' ),
				),
				array(
					'id_country'   => array(
						'label'   => __( 'Country', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Country::class, 'name' ),
					),
					'id_state'     => array(
						'label'   => __( 'State', 'bs-store' ),
						'type'    => 'select',
						'options' => array( State::class, 'name' ),
						'empty'   => __( 'All states', 'bs-store' ),
					),
					'zipcode_from' => array(
						'label' => __( 'Postcode from', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Leave both postcode fields empty for the whole country. Fill in only "from" for a single postcode.', 'bs-store' ),
					),
					'zipcode_to'   => array(
						'label' => __( 'Postcode to', 'bs-store' ),
						'type'  => 'text',
					),
					'behavior'     => array(
						'label'   => __( 'Behaviour', 'bs-store' ),
						'type'    => 'select',
						'options' => array(
							0 => __( 'This tax only', 'bs-store' ),
							1 => __( 'Combine with other matching taxes', 'bs-store' ),
							2 => __( 'One after another', 'bs-store' ),
						),
						'help'    => __( 'What happens when more than one rule matches an address.', 'bs-store' ),
					),
					'id_tax'       => array(
						'label'   => __( 'Tax', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Tax::class, 'name' ),
					),
					'description'  => array(
						'label' => __( 'Description', 'bs-store' ),
						'type'  => 'text',
					),
				),
				'id_tax_rules_group',
				'bs-store-tax-rules-groups'
			),
		);
	}
}
