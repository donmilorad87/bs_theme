<?php
/**
 * Model of the bs_store_country table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Country.
 */
final class Country extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'country',
			'primary' => 'id_country',
			'fields'  => array(
				'id_zone'                    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_currency'                => array( 'type' => self::TYPE_INT ),
				'iso_code'                   => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 3,
					'validate' => 'iso_code',
				),
				'call_prefix'                => array( 'type' => self::TYPE_INT ),
				'active'                     => array( 'type' => self::TYPE_BOOL ),
				'contains_states'            => array( 'type' => self::TYPE_BOOL ),
				'need_identification_number' => array( 'type' => self::TYPE_BOOL ),
				'need_zip_code'              => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'zip_code_format'            => array(
					'type'     => self::TYPE_STRING,
					'size'     => 12,
					'validate' => 'zip_format',
				),
				'display_tax_label'          => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'name'                       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
			),
		);
	}
}
