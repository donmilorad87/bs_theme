<?php
/**
 * Model of the bs_store_mp_order table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * One seller's part of a store order.
 */
final class SellerOrder extends ObjectModel {

	public const NEW       = 'new';
	public const SHIPPED   = 'shipped';
	public const DELIVERED = 'delivered';
	public const CANCELLED = 'cancelled';

	/** Money columns. */
	public const MONEY = array( 'products_tax_excl', 'products_tax_incl', 'discount_tax_excl', 'discount_tax_incl', 'shipping_tax_incl', 'commission', 'earning', 'refunded_tax_incl' );

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$fields = array(
			'id_order'        => array(
				'type'     => self::TYPE_INT,
				'required' => true,
			),
			'id_seller'       => array(
				'type'     => self::TYPE_INT,
				'required' => true,
			),
			'id_currency'     => array( 'type' => self::TYPE_INT ),
			'status'          => array(
				'type'    => self::TYPE_STRING,
				'size'    => 16,
				'default' => self::NEW,
			),
			'tracking_number' => array(
				'type'     => self::TYPE_STRING,
				'size'     => 64,
				'validate' => 'catalog_name',
			),
			'date_shipped'    => array( 'type' => self::TYPE_DATE ),
			'date_settle'     => array( 'type' => self::TYPE_DATE ),
			'date_add'        => array( 'type' => self::TYPE_DATE ),
			'date_upd'        => array( 'type' => self::TYPE_DATE ),
		);
		foreach ( self::MONEY as $column ) {
			$fields[ $column ] = array( 'type' => self::TYPE_FLOAT );
		}

		return array(
			'table'   => 'mp_order',
			'primary' => 'id_mp_order',
			'fields'  => $fields,
		);
	}

	/**
	 * Parts of an order, one per seller.
	 *
	 * @param int $id_order Store order.
	 * @return self[]
	 */
	public static function for_order( int $id_order ): array {
		return self::paginate(
			array(
				'where'    => array( 'id_order' => $id_order ),
				'per_page' => 1000,
			)
		)['rows'];
	}

	/**
	 * One seller's part of an order, or null (also when the order has nothing of that seller).
	 *
	 * @param int $id_order  Store order.
	 * @param int $id_seller Seller.
	 */
	public static function of( int $id_order, int $id_seller ): ?self {
		foreach ( self::for_order( $id_order ) as $row ) {
			if ( (int) $row->get( 'id_seller' ) === $id_seller ) {
				return $row;
			}
		}

		return null;
	}
}
