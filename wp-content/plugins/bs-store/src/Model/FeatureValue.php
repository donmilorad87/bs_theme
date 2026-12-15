<?php
/**
 * Model of the bs_store_feature_value table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One value of a feature (Cotton, Wool…). A custom value was typed on one product and is offered nowhere else.
 */
final class FeatureValue extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'feature_value',
			'primary' => 'id_feature_value',
			'fields'  => array(
				'id_feature' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'value'      => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'custom'     => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}
}
