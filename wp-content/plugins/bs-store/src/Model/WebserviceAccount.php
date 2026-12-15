<?php
/**
 * Model of the bs_store_webservice_account table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A webservice key. Only its hash is stored (Service\WebserviceAuth::hash_key()).
 */
final class WebserviceAccount extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'webservice_account',
			'primary' => 'id_webservice_account',
			'fields'  => array(
				'key_hash'    => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
				),
				'description' => array( 'type' => self::TYPE_STRING ),
				'active'      => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
			),
		);
	}
}
