<?php
/**
 * Model of the bs_store_address table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

use BlazingSun\Store\Service\AddressValidator;

/**
 * Postal address of a customer (or of a manufacturer, supplier or warehouse).
 */
final class Address extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$text = static fn( int $size, bool $required = false, string $validate = 'generic_name' ): array => array(
			'type'     => self::TYPE_STRING,
			'required' => $required,
			'size'     => $size,
			'validate' => $validate,
		);

		return array(
			'table'   => 'address',
			'primary' => 'id_address',
			'fields'  => array(
				'id_country'      => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_state'        => array( 'type' => self::TYPE_INT ),
				'id_customer'     => array( 'type' => self::TYPE_INT ),
				'id_manufacturer' => array( 'type' => self::TYPE_INT ),
				'id_supplier'     => array( 'type' => self::TYPE_INT ),
				'id_warehouse'    => array( 'type' => self::TYPE_INT ),
				'alias'           => $text( 32, true ),
				'company'         => $text( 64 ),
				'lastname'        => $text( 32, true ),
				'firstname'       => $text( 32, true ),
				'address1'        => $text( 128, true ),
				'address2'        => $text( 128 ),
				'postcode'        => $text( 12, false, 'post_code' ),
				'city'            => $text( 64, true ),
				'other'           => $text( 300 ),
				'phone'           => $text( 32 ),
				'phone_mobile'    => $text( 32 ),
				'vat_number'      => $text( 32 ),
				'dni'             => $text( 16 ),
				'active'          => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'deleted'         => array( 'type' => self::TYPE_BOOL ),
				'date_add'        => array( 'type' => self::TYPE_DATE ),
				'date_upd'        => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Checks every column, then the rules of the address's country (postcode format, state, identification number).
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$state_id = (int) $this->get( 'id_state' );

		return parent::validate() + AddressValidator::validate(
			$this,
			Country::find( (int) $this->get( 'id_country' ) ),
			$state_id > 0 ? State::find( $state_id ) : null
		);
	}
}
