<?php
/**
 * Model of the bs_store_shop table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One shop of a multistore.
 */
final class Shop extends ObjectModel {

	/** The shop every install starts with; it answers when no shop URL matches, so it cannot be deleted. */
	public const DEFAULT_ID = 1;

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'shop',
			'primary' => 'id_shop',
			'fields'  => array(
				'id_shop_group' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'name'          => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'id_category'   => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'active'        => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'deleted'       => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}

	/**
	 * The default shop cannot be deleted.
	 */
	public function delete(): bool {
		if ( self::DEFAULT_ID === $this->id() ) {
			return false;
		}

		return parent::delete();
	}
}
