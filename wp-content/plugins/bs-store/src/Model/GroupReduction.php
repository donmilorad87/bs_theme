<?php
/**
 * Model of the bs_store_group_reduction table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Discount of a customer group on the products of one category. reduction is a percentage (thirty bees stores a fraction).
 */
final class GroupReduction extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'group_reduction',
			'primary' => 'id_group_reduction',
			'fields'  => array(
				'id_group'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_category' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'reduction'   => array(
					'type'     => self::TYPE_FLOAT,
					'required' => true,
					'validate' => 'unsigned',
				),
			),
		);
	}

	/**
	 * Checks every column; the discount is a percentage, so at most 100.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( (float) $this->get( 'reduction' ) > 100 ) {
			$errors['reduction'] = 'invalid';
		}

		return $errors;
	}
}
