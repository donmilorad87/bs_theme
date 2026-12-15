<?php
/**
 * Model of the bs_store_tag table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Search tag; linked to products in bs_store_product_tag.
 */
final class Tag extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'tag',
			'primary' => 'id_tag',
			'fields'  => array(
				'name' => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 32,
					'validate' => 'generic_name',
				),
			),
		);
	}

	/**
	 * Deletes the tag and its product links.
	 */
	public function delete(): bool {
		$id = $this->id();

		return parent::delete() && Association::replace( 'product_tag', 'id_tag', $id, 'id_product', array() );
	}
}
