<?php
/**
 * Model of bs_store_recovery_step: one reminder of the sequence of a kind (abandoned cart or abandoned checkout).
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Model;

use BlazingSun\Store\Model\ObjectModel;

/**
 * Edited on Abandoned carts → Reminder steps (the store's CrudScreen).
 */
final class RecoveryStep extends ObjectModel {

	/** Channel orders offered on the form: value => label. */
	public static function channel_options(): array {
		return array(
			'email'          => __( 'Email', 'bs-store-recovery' ),
			'push,email'     => __( 'Push, else email', 'bs-store-recovery' ),
			'sms,email'      => __( 'SMS, else email', 'bs-store-recovery' ),
			'push,sms,email' => __( 'Push, else SMS, else email', 'bs-store-recovery' ),
			'push,sms'       => __( 'Push, else SMS', 'bs-store-recovery' ),
			'sms'            => __( 'SMS only', 'bs-store-recovery' ),
			'push'           => __( 'Push only', 'bs-store-recovery' ),
		);
	}

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'recovery_step',
			'primary' => 'id_recovery_step',
			'fields'  => array(
				'kind'            => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 16,
					'default'  => 'cart',
				),
				'position'        => array(
					'type'     => self::TYPE_INT,
					'required' => true,
					'default'  => 1,
				),
				'active'          => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'delay_minutes'   => array(
					'type'    => self::TYPE_INT,
					'default' => 60,
				),
				'channels'        => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'default'  => 'email',
				),
				'voucher'         => array( 'type' => self::TYPE_BOOL ),
				'voucher_type'    => array(
					'type'    => self::TYPE_STRING,
					'size'    => 8,
					'default' => 'percent',
				),
				'voucher_value'   => array( 'type' => self::TYPE_FLOAT ),
				'voucher_days'    => array(
					'type'    => self::TYPE_INT,
					'default' => 7,
				),
				'voucher_minimum' => array( 'type' => self::TYPE_FLOAT ),
				'date_add'        => array( 'type' => self::TYPE_DATE ),
				'date_upd'        => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Steps of a kind as arrays, in order.
	 *
	 * @param string $kind cart or checkout.
	 * @return array<int,array<string,mixed>>
	 */
	public static function of_kind( string $kind ): array {
		$page = self::paginate(
			array(
				'where'    => array( 'kind' => $kind ),
				'orderby'  => 'position',
				'per_page' => 10,
			)
		);

		return array_map(
			static fn( self $step ): array => array(
				'id'              => $step->id(),
				'position'        => (int) $step->get( 'position' ),
				'active'          => (int) $step->get( 'active' ),
				'delay_minutes'   => (int) $step->get( 'delay_minutes' ),
				'channels'        => (string) $step->get( 'channels' ),
				'voucher'         => (int) $step->get( 'voucher' ),
				'voucher_type'    => (string) $step->get( 'voucher_type' ),
				'voucher_value'   => (float) $step->get( 'voucher_value' ),
				'voucher_days'    => (int) $step->get( 'voucher_days' ),
				'voucher_minimum' => (float) $step->get( 'voucher_minimum' ),
			),
			$page['rows']
		);
	}
}
