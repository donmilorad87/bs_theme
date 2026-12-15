<?php
/**
 * Model of the bs_store_state table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * State or province of a country.
 */
final class State extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'state',
			'primary' => 'id_state',
			'fields'  => array(
				'id_country'   => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_zone'      => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'name'         => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'iso_code'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 7,
					'validate' => 'state_iso',
				),
				'tax_behavior' => array( 'type' => self::TYPE_INT ),
				'active'       => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}
}
