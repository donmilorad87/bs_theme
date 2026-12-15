<?php
/**
 * Model of the bs_store_mp_payout table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * Money paid to a seller, recorded by hand.
 */
final class Payout extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'mp_payout',
			'primary' => 'id_payout',
			'fields'  => array(
				'id_seller'   => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_currency' => array( 'type' => self::TYPE_INT ),
				'amount'      => array(
					'type'     => self::TYPE_FLOAT,
					'required' => true,
				),
				'date_payout' => array(
					'type'     => self::TYPE_DATE,
					'required' => true,
				),
				'reference'   => array(
					'type'     => self::TYPE_STRING,
					'size'     => 64,
					'validate' => 'catalog_name',
				),
				'note'        => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'id_user'     => array( 'type' => self::TYPE_INT ),
				'date_add'    => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Column checks plus: a positive amount and a real date.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( (float) $this->get( 'amount' ) <= 0 ) {
			$errors['amount'] = 'invalid';
		}
		$date = (string) $this->get( 'date_payout' );
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			$errors['date_payout'] = 'invalid';
		}

		return $errors;
	}
}
