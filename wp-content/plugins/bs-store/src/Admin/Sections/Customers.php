<?php
/**
 * Customers menu: customers, addresses, groups (with category discounts), titles, contacts and customer service.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CartsPage;
use BlazingSun\Store\Admin\Pages\CustomerThreadsPage;
use BlazingSun\Store\Admin\Pages\CustomerViewPage;
use BlazingSun\Store\Admin\Pages\OutstandingPage;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Contact;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Gender;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\GroupReduction;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Service\AdminKpis;

/**
 * Customers section.
 */
final class Customers {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Customers', 'bs-store' ),
			'icon'     => 'dashicons-groups',
			'position' => 30,
			'screens'  => array(
				self::customers(),
				self::addresses(),
				...self::groups(),
				self::titles(),
				self::contacts(),
				new CustomScreen( CustomerThreadsPage::SLUG, __( 'Customer Service', 'bs-store' ), CustomerThreadsPage::class ),
				new CustomScreen( CartsPage::SLUG, __( 'Shopping Carts', 'bs-store' ), CartsPage::class ),
				new CustomScreen( OutstandingPage::SLUG, __( 'Outstanding', 'bs-store' ), OutstandingPage::class ),
				new CustomScreen( CustomerViewPage::SLUG, __( 'Customer', 'bs-store' ), CustomerViewPage::class, true ),
			),
		);
	}

	/**
	 * Plain text field.
	 *
	 * @param string $label Label.
	 * @param string $help  Help text.
	 * @return array<string,string>
	 */
	private static function text( string $label, string $help = '' ): array {
		return array(
			'label' => $label,
			'type'  => 'text',
		) + ( '' !== $help ? array( 'help' => $help ) : array() );
	}

	/**
	 * Yes/no field.
	 *
	 * @param string $label Label.
	 * @return array<string,string>
	 */
	private static function toggle( string $label ): array {
		return array(
			'label' => $label,
			'type'  => 'switch',
		);
	}

	/**
	 * Customers list and form.
	 */
	private static function customers(): CrudScreen {
		$group = array(
			'label'   => __( 'Default group', 'bs-store' ),
			'type'    => 'select',
			'options' => array( Group::class, 'name' ),
			'help'    => __( 'Decides the discount and how prices are shown. Tick it under Groups as well.', 'bs-store' ),
		);

		return new CrudScreen(
			'bs-store-customers',
			__( 'Customers', 'bs-store' ),
			Customer::class,
			array(
				'firstname'        => __( 'First name', 'bs-store' ),
				'lastname'         => __( 'Last name', 'bs-store' ),
				'id_gender'        => __( 'Title', 'bs-store' ),
				'email'            => __( 'Email', 'bs-store' ),
				'id_default_group' => __( 'Group', 'bs-store' ),
				'active'           => __( 'Enabled', 'bs-store' ),
				'newsletter'       => __( 'Newsletter', 'bs-store' ),
				'date_add'         => __( 'Registered', 'bs-store' ),
			),
			array(
				'id_gender'                => array(
					'label'   => __( 'Title', 'bs-store' ),
					'type'    => 'select',
					'options' => array( Gender::class, 'name' ),
					'empty'   => __( 'None', 'bs-store' ),
				),
				'firstname'                => self::text( __( 'First name', 'bs-store' ) ),
				'lastname'                 => self::text( __( 'Last name', 'bs-store' ) ),
				'email'                    => self::text( __( 'Email', 'bs-store' ), __( 'For a new customer without a WordPress account, an account is created with this email and the customer gets an email to set a password. Changing it also changes the WordPress account.', 'bs-store' ) ),
				'birthday'                 => array(
					'label' => __( 'Birthday', 'bs-store' ),
					'type'  => 'date',
				),
				'company'                  => self::text( __( 'Company', 'bs-store' ) ),
				'siret'                    => self::text( __( 'Company registration number', 'bs-store' ) ),
				'ape'                      => self::text( __( 'Business activity code', 'bs-store' ) ),
				'website'                  => self::text( __( 'Website', 'bs-store' ) ),
				'groups'                   => array(
					'label'       => __( 'Groups', 'bs-store' ),
					'type'        => 'multiselect',
					'options'     => array( Group::class, 'name' ),
					'association' => array( 'customer_group', 'id_customer', 'id_group' ),
				),
				'id_default_group'         => $group,
				'newsletter'               => self::toggle( __( 'Subscribed to the newsletter', 'bs-store' ) ),
				'optin'                    => self::toggle( __( 'Accepts offers from partners', 'bs-store' ) ),
				'active'                   => self::toggle( __( 'Enabled', 'bs-store' ) ),
				'outstanding_allow_amount' => self::text( __( 'Allowed unpaid amount', 'bs-store' ), __( 'How much this customer may owe at once when paying later. 0 for none.', 'bs-store' ) ),
				'max_payment_days'         => array(
					'label' => __( 'Days to pay', 'bs-store' ),
					'type'  => 'number',
				),
				'show_public_prices'       => self::toggle( __( 'Show the normal prices too', 'bs-store' ) ),
				'note'                     => array(
					'label' => __( 'Private note', 'bs-store' ),
					'type'  => 'textarea',
					'help'  => __( 'Only shop staff see this.', 'bs-store' ),
				),
			),
			kpis: static fn(): array => AdminKpis::for_site()->customers()
		);
	}

	/**
	 * Addresses list and form; the country's rules are checked by AddressValidator through Address::validate().
	 */
	private static function addresses(): CrudScreen {
		return new CrudScreen(
			'bs-store-addresses',
			__( 'Addresses', 'bs-store' ),
			Address::class,
			array(
				'firstname'  => __( 'First name', 'bs-store' ),
				'lastname'   => __( 'Last name', 'bs-store' ),
				'address1'   => __( 'Address', 'bs-store' ),
				'postcode'   => __( 'Postcode', 'bs-store' ),
				'city'       => __( 'City', 'bs-store' ),
				'id_country' => __( 'Country', 'bs-store' ),
			),
			array(
				'id_customer'  => array(
					'label'   => __( 'Customer', 'bs-store' ),
					'type'    => 'select',
					'options' => array( Customer::class, 'email' ),
					'empty'   => __( 'None', 'bs-store' ),
				),
				'alias'        => self::text( __( 'Address name', 'bs-store' ), __( 'For example Home or Office, so the customer can tell addresses apart.', 'bs-store' ) ),
				'firstname'    => self::text( __( 'First name', 'bs-store' ) ),
				'lastname'     => self::text( __( 'Last name', 'bs-store' ) ),
				'company'      => self::text( __( 'Company', 'bs-store' ) ),
				'vat_number'   => self::text( __( 'VAT number', 'bs-store' ) ),
				'address1'     => self::text( __( 'Address', 'bs-store' ) ),
				'address2'     => self::text( __( 'Address (line 2)', 'bs-store' ) ),
				'postcode'     => self::text( __( 'Postcode', 'bs-store' ), __( 'Checked against the format set for the country.', 'bs-store' ) ),
				'city'         => self::text( __( 'City', 'bs-store' ) ),
				'id_country'   => array(
					'label'   => __( 'Country', 'bs-store' ),
					'type'    => 'select',
					'options' => array( Country::class, 'name' ),
				),
				'id_state'     => array(
					'label'   => __( 'State', 'bs-store' ),
					'type'    => 'select',
					'options' => array( State::class, 'name' ),
					'empty'   => __( 'None', 'bs-store' ),
					'help'    => __( 'Required for countries that have states; it must be a state of the chosen country.', 'bs-store' ),
				),
				'phone'        => self::text( __( 'Phone', 'bs-store' ) ),
				'phone_mobile' => self::text( __( 'Mobile phone', 'bs-store' ) ),
				'dni'          => self::text( __( 'Identification number', 'bs-store' ), __( 'Required for countries that ask for one.', 'bs-store' ) ),
				'other'        => self::text( __( 'Other information', 'bs-store' ) ),
				'active'       => self::toggle( __( 'Enabled', 'bs-store' ) ),
			)
		);
	}

	/**
	 * Groups, their category discounts and the default groups.
	 *
	 * @return array<int,CrudScreen|SettingsScreen>
	 */
	private static function groups(): array {
		$group = static fn( string $label, string $help ): array => array(
			'label'   => $label,
			'type'    => 'select',
			'options' => array( Group::class, 'name' ),
			'help'    => $help,
		);

		return array(
			new CrudScreen(
				'bs-store-groups',
				__( 'Groups', 'bs-store' ),
				Group::class,
				array(
					'name'        => __( 'Name', 'bs-store' ),
					'reduction'   => __( 'Discount (%)', 'bs-store' ),
					'show_prices' => __( 'Show prices', 'bs-store' ),
					'date_add'    => __( 'Created', 'bs-store' ),
				),
				array(
					'name'                 => self::text( __( 'Name', 'bs-store' ) ),
					'reduction'            => self::text( __( 'Discount (%)', 'bs-store' ), __( 'Taken off every price for members of this group, for example 10.', 'bs-store' ) ),
					'price_display_method' => array(
						'label'   => __( 'Prices shown', 'bs-store' ),
						'type'    => 'select',
						'options' => array(
							Group::PRICE_TAX_INCL => __( 'With tax', 'bs-store' ),
							Group::PRICE_TAX_EXCL => __( 'Without tax', 'bs-store' ),
						),
					),
					'show_prices'          => self::toggle( __( 'Show prices', 'bs-store' ) ),
				)
			),
			new CrudScreen(
				'bs-store-group-reductions',
				__( 'Discounts by category', 'bs-store' ),
				GroupReduction::class,
				array(
					'id_category' => __( 'Category', 'bs-store' ),
					'reduction'   => __( 'Discount (%)', 'bs-store' ),
				),
				array(
					'id_category' => array(
						'label'   => __( 'Category', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Category::class, 'name' ),
					),
					'reduction'   => self::text( __( 'Discount (%)', 'bs-store' ), __( 'Used for products of this category instead of the group discount.', 'bs-store' ) ),
				),
				'id_group',
				'bs-store-groups'
			),
			new SettingsScreen(
				'bs-store-group-settings',
				__( 'Default groups', 'bs-store' ),
				array(
					'BS_UNIDENTIFIED_GROUP' => $group( __( 'Visitors', 'bs-store' ), __( 'Group of people who are not logged in.', 'bs-store' ) ),
					'BS_GUEST_GROUP'        => $group( __( 'Guests', 'bs-store' ), __( 'Group of people who order without an account.', 'bs-store' ) ),
					'BS_CUSTOMER_GROUP'     => $group( __( 'Customers', 'bs-store' ), __( 'Group new customers are put in.', 'bs-store' ) ),
				)
			),
		);
	}

	/**
	 * Titles (Mr., Mrs.).
	 */
	private static function titles(): CrudScreen {
		return new CrudScreen(
			'bs-store-genders',
			__( 'Titles', 'bs-store' ),
			Gender::class,
			array(
				'name' => __( 'Title', 'bs-store' ),
				'type' => __( 'Gender', 'bs-store' ),
			),
			array(
				'name' => self::text( __( 'Title', 'bs-store' ), __( 'For example Mr. or Ms.', 'bs-store' ) ),
				'type' => array(
					'label'   => __( 'Gender', 'bs-store' ),
					'type'    => 'select',
					'options' => array(
						0 => __( 'Male', 'bs-store' ),
						1 => __( 'Female', 'bs-store' ),
						2 => __( 'Neutral', 'bs-store' ),
					),
				),
			)
		);
	}

	/**
	 * Contacts customers can write to.
	 */
	private static function contacts(): CrudScreen {
		return new CrudScreen(
			'bs-store-customer-contacts',
			__( 'Contacts', 'bs-store' ),
			Contact::class,
			array(
				'name'             => __( 'Name', 'bs-store' ),
				'email'            => __( 'Email', 'bs-store' ),
				'customer_service' => __( 'Customer service', 'bs-store' ),
			),
			array(
				'name'             => self::text( __( 'Name', 'bs-store' ), __( 'Shown to customers in the contact form, for example Customer service.', 'bs-store' ) ),
				'email'            => self::text( __( 'Email', 'bs-store' ), __( 'Customers\' answers to your replies go to this address.', 'bs-store' ) ),
				'customer_service' => self::toggle( __( 'Keep messages in Customer Service', 'bs-store' ) ),
				'description'      => array(
					'label' => __( 'Description', 'bs-store' ),
					'type'  => 'textarea',
				),
			)
		);
	}
}
