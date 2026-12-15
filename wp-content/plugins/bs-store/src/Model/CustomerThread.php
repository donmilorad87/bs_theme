<?php
/**
 * Model of the bs_store_customer_thread table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One conversation between a customer (or a visitor, by email) and a contact of the store.
 */
final class CustomerThread extends ObjectModel {

	public const STATUSES = array( 'open', 'closed', 'pending1', 'pending2' );

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'customer_thread',
			'primary' => 'id_customer_thread',
			'fields'  => array(
				'id_shop'     => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_contact'  => array( 'type' => self::TYPE_INT ),
				'id_customer' => array( 'type' => self::TYPE_INT ),
				'id_order'    => array( 'type' => self::TYPE_INT ),
				'id_product'  => array( 'type' => self::TYPE_INT ),
				'status'      => array(
					'type'    => self::TYPE_STRING,
					'default' => 'open',
				),
				'email'       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'email',
				),
				'token'       => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'date_add'    => array( 'type' => self::TYPE_DATE ),
				'date_upd'    => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Checks every column; the status must be one of STATUSES.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! in_array( $this->get( 'status' ), self::STATUSES, true ) ) {
			$errors['status'] = 'invalid';
		}

		return $errors;
	}
}
