<?php
/**
 * Model of the bs_store_carrier table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Carrier. Old orders point at the row they were placed with, so a carrier used by an order is never changed:
 * Service\CarrierEditor saves the edit as a new row with the same id_reference and soft-deletes the old one.
 */
final class Carrier extends ObjectModel {

	/** Billing by weight; anything else is billed by price (see Service\ShippingCalculator::METHOD_*). */
	private const METHOD_WEIGHT = 1;

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$bool = array( 'type' => self::TYPE_BOOL );
		$size = array(
			'type' => self::TYPE_INT,
			'size' => 10,
		);

		return array(
			'table'   => 'carrier',
			'primary' => 'id_carrier',
			'fields'  => array(
				'id_reference'       => array( 'type' => self::TYPE_INT ),
				'id_tax_rules_group' => array( 'type' => self::TYPE_INT ),
				'name'               => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'url'                => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'delay'              => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'active'             => $bool,
				'deleted'            => $bool,
				'shipping_handling'  => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'range_behavior'     => $bool,
				'is_free'            => $bool,
				'shipping_external'  => $bool,
				'need_range'         => $bool,
				'shipping_method'    => array(
					'type'    => self::TYPE_INT,
					'default' => self::METHOD_WEIGHT,
				),
				'max_width'          => $size,
				'max_height'         => $size,
				'max_depth'          => $size,
				'max_weight'         => array(
					'type'     => self::TYPE_FLOAT,
					'validate' => 'unsigned',
				),
				'grade'              => array(
					'type' => self::TYPE_INT,
					'size' => 1,
				),
				'position'           => array( 'type' => self::TYPE_INT ),
				'logo'               => array( 'type' => self::TYPE_INT ),
			),
		);
	}

	/**
	 * Column values with the primary key, for a copy of the row or for Service\ShippingCalculator.
	 *
	 * @return array<string,int|float|string>
	 */
	public function to_array(): array {
		$values = array( 'id_carrier' => $this->id() );
		foreach ( array_keys( self::definition()['fields'] ) as $field ) {
			$values[ $field ] = $this->get( $field );
		}

		return $values;
	}

	/**
	 * Whether an order was placed with this row. False while the orders table does not exist.
	 */
	public function is_used(): bool {
		global $wpdb;
		$orders = $wpdb->prefix . 'bs_store_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks for the table of another store section, fresh on purpose.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders ) ) ) !== $orders ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, fresh on purpose.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id_carrier = %d', $orders, $this->id() ) ) > 0;
	}

	/**
	 * Position for a new carrier: after the last one.
	 */
	public static function next_position(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM %i WHERE deleted = 0', self::table() ) );

		return null === $max ? 0 : (int) $max + 1;
	}

	/**
	 * Ranges of the billing method with their price per zone, lowest first.
	 *
	 * @return array<int,array{delimiter1:float,delimiter2:float,prices:array<int,float>}>
	 */
	public function ranges(): array {
		global $wpdb;
		$range  = $this->range_model();
		$column = $range::definition()['primary'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS id, delimiter1, delimiter2 FROM %i WHERE id_carrier = %d ORDER BY delimiter1', $column, $range::table(), $this->id() ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$prices = $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS id, id_zone, price FROM %i WHERE id_carrier = %d AND %i > 0', $column, Delivery::table(), $this->id(), $column ), ARRAY_A );

		$ranges = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$ranges[ (int) $row['id'] ] = array(
				'delimiter1' => (float) $row['delimiter1'],
				'delimiter2' => (float) $row['delimiter2'],
				'prices'     => array(),
			);
		}
		foreach ( is_array( $prices ) ? $prices : array() as $price ) {
			if ( isset( $ranges[ (int) $price['id'] ] ) ) {
				$ranges[ (int) $price['id'] ]['prices'][ (int) $price['id_zone'] ] = (float) $price['price'];
			}
		}

		return array_values( $ranges );
	}

	/**
	 * Replaces every range and price of the carrier; the ranges go into the table of its billing method.
	 *
	 * @param array<int,array{delimiter1:float,delimiter2:float,prices:array<int,float>}> $ranges New ranges.
	 */
	public function save_ranges( array $ranges ): bool {
		global $wpdb;
		$where = array( 'id_carrier' => $this->id() );
		$done  = true;
		foreach ( array( RangePrice::table(), RangeWeight::table(), Delivery::table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $wpdb->delete( $table, $where, array( '%d' ) ) && $done;
		}

		$range_model = $this->range_model();
		$column      = $range_model::definition()['primary'];
		foreach ( $ranges as $values ) {
			$range = new $range_model( $values + $where );
			$done  = $range->save() && $done;
			foreach ( $values['prices'] as $zone_id => $price ) {
				$delivery = new Delivery(
					$where + array(
						$column   => $range->id(),
						'id_zone' => $zone_id,
						'price'   => $price,
					)
				);
				$done     = $delivery->save() && $done;
			}
		}

		return $done;
	}

	/**
	 * Every active carrier in position order, in the shape Service\ShippingCalculator reads.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_shipping(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE deleted = 0 AND active = 1 ORDER BY position', self::table() ), ARRAY_A );
		$carriers = array();
		// shortcut: three queries per carrier; fine for the handful of carriers a shop has, cache it if a shop ever has dozens.
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$carrier    = new self( $row );
			$carriers[] = $carrier->to_array() + array(
				'zones'  => Association::ids( 'carrier_zone', 'id_carrier', $carrier->id(), 'id_zone' ),
				'groups' => Association::ids( 'carrier_group', 'id_carrier', $carrier->id(), 'id_group' ),
				'ranges' => $carrier->ranges(),
			);
		}

		return $carriers;
	}

	/**
	 * Range model of the billing method.
	 *
	 * @return class-string<RangePrice|RangeWeight>
	 */
	private function range_model(): string {
		return self::METHOD_WEIGHT === $this->get( 'shipping_method' ) ? RangeWeight::class : RangePrice::class;
	}
}
