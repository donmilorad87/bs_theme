<?php
/**
 * The restrictions of a cart rule kept in its link tables: groups, countries, carriers, shops, compatible rules and
 * product selection groups.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Association;
use wpdb;

/**
 * Conditions: array{groups:int[], countries:int[], carriers:int[] (carrier references), shops:int[], combinable:int[],
 * product_groups:array<int,array{quantity:int,rules:array<int,array{type:string,values:int[]}>}>}.
 */
final class CartRuleConditions {

	/** Link tables: key in the conditions => [table without prefix, column of the linked id]. */
	private const LINKS = array(
		'groups'    => array( 'cart_rule_group', 'id_group' ),
		'countries' => array( 'cart_rule_country', 'id_country' ),
		'carriers'  => array( 'cart_rule_carrier', 'id_carrier' ),
		'shops'     => array( 'cart_rule_shop', 'id_shop' ),
	);

	/** Most product groups, rules per group and values per rule that are kept. */
	public const MAX_ITEMS = 500;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Conditions of a rule.
	 *
	 * @param int $id_cart_rule Rule.
	 * @return array<string,mixed>
	 */
	public function load( int $id_cart_rule ): array {
		$conditions = array();
		foreach ( self::LINKS as $key => $link ) {
			$conditions[ $key ] = Association::ids( $link[0], 'id_cart_rule', $id_cart_rule, $link[1] );
		}
		$table = $this->table( 'cart_rule_combination' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$pairs = $this->db->get_col( $this->db->prepare( 'SELECT IF(id_cart_rule_1 = %d, id_cart_rule_2, id_cart_rule_1) FROM %i WHERE id_cart_rule_1 = %d OR id_cart_rule_2 = %d', $id_cart_rule, $table, $id_cart_rule, $id_cart_rule ) );

		return $conditions + array(
			'combinable'     => array_map( 'intval', is_array( $pairs ) ? $pairs : array() ),
			'product_groups' => $this->product_groups( $id_cart_rule ),
		);
	}

	/**
	 * Replaces the conditions of a rule.
	 *
	 * @param int                 $id_cart_rule Rule.
	 * @param array<string,mixed> $conditions   Conditions; missing keys are emptied.
	 */
	public function save( int $id_cart_rule, array $conditions ): bool {
		$done = $this->delete( $id_cart_rule, false );
		foreach ( self::LINKS as $key => $link ) {
			$done = Association::replace( $link[0], 'id_cart_rule', $id_cart_rule, $link[1], array_slice( (array) ( $conditions[ $key ] ?? array() ), 0, self::MAX_ITEMS ) ) && $done;
		}
		foreach ( array_unique( array_map( 'absint', (array) ( $conditions['combinable'] ?? array() ) ) ) as $other ) {
			if ( $other > 0 && $other !== $id_cart_rule ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				$done = false !== $this->db->insert(
					$this->table( 'cart_rule_combination' ),
					array(
						'id_cart_rule_1' => $id_cart_rule,
						'id_cart_rule_2' => $other,
					),
					array( '%d', '%d' )
				) && $done;
			}
		}
		foreach ( array_slice( (array) ( $conditions['product_groups'] ?? array() ), 0, self::MAX_ITEMS ) as $group ) {
			$done = $this->insert_group( $id_cart_rule, $group ) && $done;
		}

		return $this->logged( $done, 'Saving the conditions of cart rule ' . $id_cart_rule );
	}

	/**
	 * Deletes every condition of a rule.
	 *
	 * @param int  $id_cart_rule Rule.
	 * @param bool $from_carts   Also takes the rule out of every cart (when the rule itself is deleted).
	 */
	public function delete( int $id_cart_rule, bool $from_carts = true ): bool {
		$groups = $this->table( 'cart_rule_product_rule_group' );
		$rules  = $this->table( 'cart_rule_product_rule' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$done   = false !== $this->db->query( $this->db->prepare( 'DELETE v FROM %i v INNER JOIN %i r ON r.id_product_rule = v.id_product_rule INNER JOIN %i g ON g.id_product_rule_group = r.id_product_rule_group WHERE g.id_cart_rule = %d', $this->table( 'cart_rule_product_rule_value' ), $rules, $groups, $id_cart_rule ) );
		$done   = false !== $this->db->query( $this->db->prepare( 'DELETE r FROM %i r INNER JOIN %i g ON g.id_product_rule_group = r.id_product_rule_group WHERE g.id_cart_rule = %d', $rules, $groups, $id_cart_rule ) ) && $done;
		$done   = false !== $this->db->delete( $groups, array( 'id_cart_rule' => $id_cart_rule ), array( '%d' ) ) && $done;
		$done   = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE id_cart_rule_1 = %d OR id_cart_rule_2 = %d', $this->table( 'cart_rule_combination' ), $id_cart_rule, $id_cart_rule ) ) && $done;
		$tables = $from_carts ? array( 'cart_rule_group', 'cart_rule_country', 'cart_rule_carrier', 'cart_rule_shop', 'cart_cart_rule' ) : array();
		foreach ( $tables as $table ) {
			$done = false !== $this->db->delete( $this->table( $table ), array( 'id_cart_rule' => $id_cart_rule ), array( '%d' ) ) && $done;
		}
		// phpcs:enable

		return $this->logged( $done, 'Deleting the conditions of cart rule ' . $id_cart_rule );
	}

	/**
	 * Gives a rule the conditions of another one (the remainder voucher of a partly used one).
	 *
	 * @param int $from_rule Rule copied.
	 * @param int $to_rule   Rule receiving the conditions.
	 */
	public function copy( int $from_rule, int $to_rule ): bool {
		return $this->save( $to_rule, $this->load( $from_rule ) );
	}

	/**
	 * Product selection groups of a rule, with their rules and values.
	 *
	 * @param int $id_cart_rule Rule.
	 * @return array<int,array{quantity:int,rules:array<int,array{type:string,values:int[]}>}>
	 */
	private function product_groups( int $id_cart_rule ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows   = $this->db->get_results( $this->db->prepare( 'SELECT g.id_product_rule_group, g.quantity, r.id_product_rule, r.type, v.id_item FROM %i g LEFT JOIN %i r ON r.id_product_rule_group = g.id_product_rule_group LEFT JOIN %i v ON v.id_product_rule = r.id_product_rule WHERE g.id_cart_rule = %d ORDER BY g.id_product_rule_group, r.id_product_rule, v.id_item', $this->table( 'cart_rule_product_rule_group' ), $this->table( 'cart_rule_product_rule' ), $this->table( 'cart_rule_product_rule_value' ), $id_cart_rule ), ARRAY_A );
		$groups = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$group = (int) $row['id_product_rule_group'];
			$rule  = (int) $row['id_product_rule'];
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array(
					'quantity' => (int) $row['quantity'],
					'rules'    => array(),
				);
			}
			if ( $rule > 0 && ! isset( $groups[ $group ]['rules'][ $rule ] ) ) {
				$groups[ $group ]['rules'][ $rule ] = array(
					'type'   => (string) $row['type'],
					'values' => array(),
				);
			}
			if ( $rule > 0 && null !== $row['id_item'] ) {
				$groups[ $group ]['rules'][ $rule ]['values'][] = (int) $row['id_item'];
			}
		}
		foreach ( $groups as $id => $group ) {
			$groups[ $id ]['rules'] = array_values( $group['rules'] );
		}

		return array_values( $groups );
	}

	/**
	 * Writes one product selection group; a group without a rule with values is skipped.
	 *
	 * @param int                 $id_cart_rule Rule.
	 * @param array<string,mixed> $group        Group.
	 */
	private function insert_group( int $id_cart_rule, array $group ): bool {
		$rules = array_filter(
			array_slice( (array) ( $group['rules'] ?? array() ), 0, self::MAX_ITEMS ),
			static fn( $rule ): bool => is_array( $rule ) && in_array( $rule['type'] ?? '', CartRuleValidator::TYPES, true ) && array() !== array_filter( array_map( 'absint', (array) ( $rule['values'] ?? array() ) ) )
		);
		if ( array() === $rules ) {
			return true;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		if ( false === $this->db->insert(
			$this->table( 'cart_rule_product_rule_group' ),
			array(
				'id_cart_rule' => $id_cart_rule,
				'quantity'     => max( 1, (int) ( $group['quantity'] ?? 1 ) ),
			),
			array( '%d', '%d' )
		) ) {
			return false;
		}
		$id_group = (int) $this->db->insert_id;
		$done     = true;
		foreach ( $rules as $rule ) {
			if ( false === $this->db->insert(
				$this->table( 'cart_rule_product_rule' ),
				array(
					'id_product_rule_group' => $id_group,
					'type'                  => $rule['type'],
				),
				array( '%d', '%s' )
			) ) {
				$done = false;
				continue;
			}
			$id_rule = (int) $this->db->insert_id;
			foreach ( array_slice( array_unique( array_filter( array_map( 'absint', (array) $rule['values'] ) ) ), 0, self::MAX_ITEMS ) as $value ) {
				$done = false !== $this->db->insert(
					$this->table( 'cart_rule_product_rule_value' ),
					array(
						'id_product_rule' => $id_rule,
						'id_item'         => $value,
					),
					array( '%d', '%d' )
				) && $done;
			}
		}
		// phpcs:enable

		return $done;
	}

	/**
	 * Logs a failed write.
	 *
	 * @param bool   $done Whether it worked.
	 * @param string $what What was written.
	 */
	private function logged( bool $done, string $what ): bool {
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] ' . $what . ' failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Table without prefix.
	 */
	private function table( string $name ): string {
		return $this->db->prefix . 'bs_store_' . $name;
	}
}
