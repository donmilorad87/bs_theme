<?php
/**
 * Model of the bs_store_warehouse table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_warehouse. While it holds stock (or waits for a supply order) it cannot be deleted,
 * and its valuation method and currency cannot change, as in thirty bees.
 */
final class Warehouse extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'warehouse',
			'primary' => 'id_warehouse',
			'fields'  => array(
				'id_currency'     => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_address'      => array( 'type' => self::TYPE_INT ),
				'id_employee'     => array( 'type' => self::TYPE_INT ),
				'reference'       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 32,
				),
				'name'            => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 45,
				),
				'management_type' => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
					'default'  => 'WA',
				),
				'deleted'         => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}

	/**
	 * Checks every column; a warehouse holding stock keeps its valuation method and currency.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! in_array( $this->get( 'management_type' ), array( 'WA', 'FIFO', 'LIFO' ), true ) ) {
			$errors['management_type'] = 'invalid';
		}
		if ( $this->id() > 0 && $this->holds_stock() ) {
			$stored = self::find( $this->id() );
			foreach ( array( 'management_type', 'id_currency' ) as $field ) {
				if ( null !== $stored && $stored->get( $field ) !== $this->get( $field ) ) {
					$errors[ $field ] = 'invalid';
				}
			}
		}

		return $errors;
	}

	/**
	 * Flags the warehouse as deleted, unless it still holds stock or waits for a supply order.
	 */
	public function delete(): bool {
		return ! $this->holds_stock() && parent::delete();
	}

	/**
	 * Whether any stock is in the warehouse or a supply order to it is still open.
	 */
	public function holds_stock(): bool {
		global $wpdb;
		$p = $wpdb->prefix . 'bs_store_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables, fresh on purpose.
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT (SELECT COALESCE(SUM(physical_quantity), 0) FROM %i WHERE id_warehouse = %d) + (SELECT COUNT(*) FROM %i o JOIN %i s ON s.id_supply_order_state = o.id_supply_order_state WHERE o.id_warehouse = %d AND s.enclosed = 0)', $p . 'stock', $this->id(), $p . 'supply_order', $p . 'supply_order_state', $this->id() ) );

		return (int) $count > 0;
	}
}
