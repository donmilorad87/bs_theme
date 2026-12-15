<?php
/**
 * Model of the bs_store_order_state table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Order status (payment accepted, shipped, …).
 */
final class OrderState extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$flag = array( 'type' => self::TYPE_BOOL );

		return array(
			'table'   => 'order_state',
			'primary' => 'id_order_state',
			'fields'  => array(
				'invoice'       => $flag,
				'send_email'    => $flag,
				'module_name'   => array(
					'type' => self::TYPE_STRING,
					'size' => 64,
				),
				'color'         => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'unremovable'   => $flag,
				'hidden'        => $flag,
				'logable'       => $flag,
				'delivery'      => $flag,
				'shipped'       => $flag,
				'paid'          => $flag,
				'pdf_invoice'   => $flag,
				'pdf_delivery'  => $flag,
				'deleted'       => $flag,
				'active'        => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'name'          => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'template'      => array(
					'type' => self::TYPE_STRING,
					'size' => 64,
				),
				'email_subject' => array(
					'type' => self::TYPE_STRING,
					'size' => 128,
				),
			),
		);
	}

	/**
	 * Deletes the status, unless the store relies on it (the BS_OS_* settings point at the unremovable ones).
	 */
	public function delete(): bool {
		if ( 1 === $this->get( 'unremovable' ) ) {
			return false;
		}

		return parent::delete();
	}
}
