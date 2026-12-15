<?php
/**
 * Model of the bs_store_mp_product table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Model;

use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Which seller owns a store product, and its moderation status.
 */
final class SellerProduct extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'mp_product',
			'primary' => 'id_mp_product',
			'fields'  => array(
				'id_product'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_seller'     => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'status'        => array(
					'type'    => self::TYPE_STRING,
					'size'    => 16,
					'default' => SellerRules::APPROVED,
				),
				'seller_active' => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'exchange_open' => array( 'type' => self::TYPE_BOOL ),
				'status_reason' => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'date_add'      => array( 'type' => self::TYPE_DATE ),
				'date_upd'      => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Column checks plus a known moderation status.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! in_array( $this->get( 'status' ), SellerRules::MODERATION, true ) ) {
			$errors['status'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * The owner row of a store product, or null when the shop itself sells it.
	 *
	 * @param int $id_product Store product.
	 */
	public static function for_product( int $id_product ): ?self {
		return $id_product > 0 ? self::paginate(
			array(
				'where'    => array( 'id_product' => $id_product ),
				'per_page' => 1,
			)
		)['rows'][0] ?? null : null;
	}
}
