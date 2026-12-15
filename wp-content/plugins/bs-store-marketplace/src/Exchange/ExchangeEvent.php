<?php
/**
 * Model of the bs_store_mp_exchange_event table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\ObjectModel;

/**
 * One step in the history of an exchange: who, what, the offer at that moment, an optional message.
 */
final class ExchangeEvent extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'mp_exchange_event',
			'primary' => 'id_exchange_event',
			'fields'  => array(
				'id_exchange' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'actor'       => array(
					'type' => self::TYPE_STRING,
					'size' => 8,
				),
				'id_user'     => array( 'type' => self::TYPE_INT ),
				'action'      => array(
					'type'     => self::TYPE_STRING,
					'size'     => 16,
					'required' => true,
				),
				'payer'       => array(
					'type'    => self::TYPE_STRING,
					'size'    => 8,
					'default' => ExchangeRules::PAYER_NONE,
				),
				'amount'      => array( 'type' => self::TYPE_FLOAT ),
				'message'     => array(
					'type' => self::TYPE_STRING,
					'size' => 2000,
				),
				'date_add'    => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * History of an exchange, oldest first.
	 *
	 * @param int $id_exchange Exchange.
	 * @return self[]
	 */
	public static function of( int $id_exchange ): array {
		return self::paginate(
			array(
				'where'    => array( 'id_exchange' => $id_exchange ),
				'orderby'  => 'id_exchange_event',
				'per_page' => 500,
			)
		)['rows'];
	}
}
