<?php
/**
 * Model of the bs_store_store table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Physical store (shop front) with address, map position and opening hours.
 */
final class Store extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$address = array(
			'type' => self::TYPE_STRING,
			'size' => 128,
		);

		return array(
			'table'   => 'store',
			'primary' => 'id_store',
			'fields'  => array(
				'id_country' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_state'   => array( 'type' => self::TYPE_INT ),
				'id_image'   => array( 'type' => self::TYPE_INT ),
				'name'       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'address1'   => array( 'required' => true ) + $address,
				'address2'   => $address,
				'city'       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
				),
				'postcode'   => array(
					'type'     => self::TYPE_STRING,
					'size'     => 12,
					'validate' => 'post_code',
				),
				'latitude'   => array( 'type' => self::TYPE_FLOAT ),
				'longitude'  => array( 'type' => self::TYPE_FLOAT ),
				// One line per day, Monday first. HTML type only to keep the line breaks.
				'hours'      => array(
					'type' => self::TYPE_HTML,
					'size' => 254,
				),
				'phone'      => array(
					'type' => self::TYPE_STRING,
					'size' => 16,
				),
				'fax'        => array(
					'type' => self::TYPE_STRING,
					'size' => 16,
				),
				'email'      => $address,
				'note'       => array( 'type' => self::TYPE_HTML ),
				'active'     => array( 'type' => self::TYPE_BOOL ),
				'date_add'   => array( 'type' => self::TYPE_DATE ),
				'date_upd'   => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Column checks, plus a real e-mail address and coordinates on the globe.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		$email  = (string) $this->get( 'email' );
		if ( '' !== $email && false === is_email( $email ) ) {
			$errors['email'] = 'invalid';
		}
		if ( abs( (float) $this->get( 'latitude' ) ) > 90 ) {
			$errors['latitude'] = 'invalid';
		}
		if ( abs( (float) $this->get( 'longitude' ) ) > 180 ) {
			$errors['longitude'] = 'invalid';
		}

		return $errors;
	}
}
