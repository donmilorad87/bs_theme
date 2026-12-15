<?php
/**
 * Model of the bs_store_mp_exchange table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\ObjectModel;

/**
 * One exchange of two sellers' products; the rules are in ExchangeRules.
 */
final class Exchange extends ObjectModel {

	/** Money columns. */
	public const MONEY = array( 'amount', 'commission', 'earning' );

	/** Date columns; an unset one reads as '' or the zero date (Balance::is_date tells). */
	public const DATES = array( 'date_shipped_a', 'date_shipped_b', 'date_received_a', 'date_received_b', 'date_paid', 'date_expires' );

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$fields = array();
		foreach ( array( 'id_seller_a', 'id_product_a', 'id_seller_b', 'id_product_b' ) as $column ) {
			$fields[ $column ] = array(
				'type'     => self::TYPE_INT,
				'required' => true,
			);
		}
		foreach ( array( 'id_product_attribute_a', 'id_product_attribute_b', 'id_currency', 'id_address_a', 'id_address_b', 'id_cart', 'id_order', 'reserved' ) as $column ) {
			$fields[ $column ] = array( 'type' => self::TYPE_INT );
		}
		foreach ( array_merge( self::MONEY, array( 'rate' ) ) as $column ) {
			$fields[ $column ] = array( 'type' => self::TYPE_FLOAT );
		}
		$fields['payer']   = array(
			'type'    => self::TYPE_STRING,
			'size'    => 8,
			'default' => ExchangeRules::PAYER_NONE,
		);
		$fields['last_by'] = array(
			'type'    => self::TYPE_STRING,
			'size'    => 1,
			'default' => ExchangeRules::A,
		);
		$fields['state']   = array(
			'type'    => self::TYPE_STRING,
			'size'    => 16,
			'default' => ExchangeRules::PROPOSED,
		);
		foreach ( array( 'tracking_a', 'tracking_b' ) as $column ) {
			$fields[ $column ] = array(
				'type'     => self::TYPE_STRING,
				'size'     => 64,
				'validate' => 'catalog_name',
			);
		}
		foreach ( array_merge( self::DATES, array( 'date_add', 'date_upd' ) ) as $column ) {
			$fields[ $column ] = array( 'type' => self::TYPE_DATE );
		}

		return array(
			'table'   => 'mp_exchange',
			'primary' => 'id_exchange',
			'fields'  => $fields,
		);
	}

	/**
	 * Column checks plus a known state, payer and side.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! in_array( $this->get( 'state' ), ExchangeRules::STATES, true ) ) {
			$errors['state'] = 'invalid';
		}
		if ( ! in_array( $this->get( 'payer' ), ExchangeRules::PAYERS, true ) ) {
			$errors['payer'] = 'invalid';
		}
		if ( ! in_array( $this->get( 'last_by' ), array( ExchangeRules::A, ExchangeRules::B ), true ) ) {
			$errors['last_by'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * A column of one side: column( 'id_product', 'a' ) reads id_product_a.
	 *
	 * @param string $column Column without the side suffix.
	 * @param string $side   a | b.
	 * @return int|float|string
	 */
	public function of( string $column, string $side ) {
		return $this->get( $column . '_' . ( ExchangeRules::B === $side ? 'b' : 'a' ) );
	}

	/**
	 * The exchange paid through a store cart, or null.
	 *
	 * @param int $id_cart Cart.
	 */
	public static function for_cart( int $id_cart ): ?self {
		return $id_cart > 0 ? self::paginate(
			array(
				'where'    => array( 'id_cart' => $id_cart ),
				'per_page' => 1,
			)
		)['rows'][0] ?? null : null;
	}
}
