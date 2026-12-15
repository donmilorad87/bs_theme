<?php
/**
 * Model of the bs_store_shop_group table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Group of shops that can share customers, orders and stock.
 */
final class ShopGroup extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'shop_group',
			'primary' => 'id_shop_group',
			'fields'  => array(
				'name'           => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'share_customer' => array( 'type' => self::TYPE_BOOL ),
				'share_order'    => array( 'type' => self::TYPE_BOOL ),
				'share_stock'    => array( 'type' => self::TYPE_BOOL ),
				'active'         => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'deleted'        => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}

	/**
	 * Shared orders need shared customers: an order belongs to a customer the other shop must know.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( 1 === $this->get( 'share_order' ) && 1 !== $this->get( 'share_customer' ) ) {
			$errors['share_order'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * A group that still has shops cannot be deleted.
	 */
	public function delete(): bool {
		$shops = Shop::paginate(
			array(
				'where'    => array( 'id_shop_group' => $this->id() ),
				'per_page' => 1,
			)
		);
		if ( $shops['total'] > 0 ) {
			return false;
		}

		return parent::delete();
	}
}
