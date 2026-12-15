<?php
/**
 * Turns a row of the source shop into a row of our table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

/**
 * Pure functions: fold the _lang and _shop rows in, keep the columns our table has, clean the values,
 * and rewrite every reference to another table through the id map.
 */
final class RowMapper {

	/**
	 * The main row with the chosen language's texts and shop 1's values (which win over the main row's).
	 *
	 * @param array<string,mixed>      $main Main row.
	 * @param array<string,mixed>|null $lang Row of the _lang table, if any.
	 * @param array<string,mixed>|null $shop Row of the _shop table, if any.
	 * @return array<string,mixed>
	 */
	public static function fold( array $main, ?array $lang, ?array $shop ): array {
		foreach ( array( $lang, $shop ) as $extra ) {
			if ( null !== $extra ) {
				unset( $extra['id_lang'], $extra['id_shop'] );
				$main = array_merge( $main, $extra );
			}
		}

		return $main;
	}

	/**
	 * Only our table's columns, cleaned the way our forms clean them; a shop or shop group is shop 1 / group 1 (0 stays 0).
	 *
	 * @param string              $table   Table name without prefix.
	 * @param array<string,mixed> $row     Folded and rewritten source row.
	 * @param string[]            $columns Columns of our table.
	 * @return array{row:array<string,mixed>,problems:string[]}
	 */
	public static function shape( string $table, array $row, array $columns ): array {
		$out      = array();
		$problems = array();
		foreach ( array_diff( array_intersect( array_keys( $row ), $columns ), Plan::DROP ) as $column ) {
			$value = $row[ $column ];
			if ( in_array( $column, Plan::SHOP, true ) && 'configuration' !== $table ) {
				$value = (int) $value > 0 ? 1 : 0;
			} elseif ( is_string( $value ) && is_serialized( $value ) ) {
				/* translators: %s: column name. */
				$problems[] = sprintf( __( 'Column %s held PHP serialized data, which is never read; it was left empty.', 'bs-store' ), $column );
				$value      = '';
			} elseif ( is_string( $value ) ) {
				$value = self::clean( $column, $value );
			}
			$out[ $column ] = $value;
		}
		// The old shop's secure keys are never copied (they guard confirmation, tracking and invoice links): each imported
		// order, cart and customer gets a fresh one. Without it the column default "-1" would open them to anyone.
		if ( in_array( $table, array( 'orders', 'cart', 'customer' ), true ) && in_array( 'secure_key', $columns, true ) ) {
			$out['secure_key'] = bin2hex( random_bytes( 16 ) );
		}
		// thirty bees shows the shop's name for a carrier named "0" (its "pick up in store" convention).
		if ( 'carrier' === $table && '0' === (string) ( $out['name'] ?? '' ) ) {
			$out['name'] = (string) get_bloginfo( 'name' );
		}

		return array(
			'row'      => $out,
			'problems' => $problems,
		);
	}

	/**
	 * Rewrites references: a copied row's new id; 0 (and a problem) for a row that was not copied; a reference to a
	 * row copied later is deferred (written once everything is copied). A link row whose own key cannot be resolved is skipped.
	 *
	 * @param string              $table Table name without prefix.
	 * @param array<string,mixed> $row   Folded source row.
	 * @param IdMap               $map   Old id → new id.
	 * @param bool                $dry   Dry run: nothing was copied, so nothing is resolved.
	 * @return array{row:array<string,mixed>,deferred:array<string,array{0:string,1:string}>,problems:string[],skip:bool}
	 */
	public static function rewrite( string $table, array $row, IdMap $map, bool $dry = false ): array {
		$row    = self::rename( $table, $row );
		$type   = isset( $row['_type'] ) ? (string) $row['_type'] : (string) ( $row['type'] ?? '' );
		$result = array(
			'row'      => $row,
			'deferred' => array(),
			'problems' => array(),
			'skip'     => false,
		);
		unset( $result['row']['_type'] );
		foreach ( $result['row'] as $column => $value ) {
			$entity = self::entity_of( $table, (string) $column, $type );
			if ( in_array( $column, Plan::ZERO, true ) ) {
				$result['row'][ $column ] = 0;
			} elseif ( null !== $entity && ! $dry && (int) $value > 0 ) {
				$result = self::resolve( $result, $table, (string) $column, $entity, (string) $value, $map );
			}
		}

		return $result;
	}

	/**
	 * Resolves one reference.
	 *
	 * @param array{row:array<string,mixed>,deferred:array<string,array{0:string,1:string}>,problems:string[],skip:bool} $result Rewrite so far.
	 * @param string                                                                                                       $table  Table.
	 * @param string                                                                                                       $column Column.
	 * @param string                                                                                                       $entity Table pointed to.
	 * @param string                                                                                                       $old    Source id.
	 * @param IdMap                                                                                                        $map    Id map.
	 * @return array{row:array<string,mixed>,deferred:array<string,array{0:string,1:string}>,problems:string[],skip:bool}
	 */
	private static function resolve( array $result, string $table, string $column, string $entity, string $old, IdMap $map ): array {
		$new = $map->get( $entity, $old );
		if ( null !== $new ) {
			$result['row'][ $column ] = $new;
		} elseif ( Plan::index( $entity ) >= Plan::index( $table ) ) {
			$result['deferred'][ $column ] = array( $entity, $old );
			$result['row'][ $column ]      = 0;
		} else {
			$result['row'][ $column ] = 0;
			// A row with its own id keeps going with the column emptied; a link row without one of its ends is dropped.
			$result['skip'] = $result['skip'] || ! array_key_exists( Plan::pk_of( $table ), $result['row'] );
			/* translators: 1: column, 2: id, 3: table. */
			$result['problems'][] = sprintf( __( '%1$s %2$s points to a %3$s row that was not copied.', 'bs-store' ), $column, $old, $entity );
		}

		return $result;
	}

	/**
	 * The table a column points to; rule values (id_item, value) by the rule's type.
	 *
	 * @param string $table  Table.
	 * @param string $column Column.
	 * @param string $type   Rule type of the row, '' if none.
	 */
	private static function entity_of( string $table, string $column, string $type ): ?string {
		if ( ( 'cart_rule_product_rule_value' === $table && 'id_item' === $column ) || ( 'specific_price_rule_condition' === $table && 'value' === $column ) ) {
			return Plan::TYPES[ $type ] ?? null;
		}

		return Plan::references( $table, $column );
	}

	/**
	 * Source columns stored under another name.
	 *
	 * @param string              $table Table.
	 * @param array<string,mixed> $row   Row.
	 * @return array<string,mixed>
	 */
	private static function rename( string $table, array $row ): array {
		foreach ( Plan::RENAME as $from => $to ) {
			[ $from_table, $from_column ] = explode( '.', $from );
			if ( $from_table === $table && array_key_exists( $from_column, $row ) ) {
				$row[ $to ] = $row[ $from_column ];
				unset( $row[ $from_column ] );
			}
		}

		return $row;
	}

	/**
	 * A text value cleaned for its column.
	 *
	 * @param string $column Column.
	 * @param string $value  Value.
	 */
	private static function clean( string $column, string $value ): string {
		if ( in_array( $column, Plan::HTML, true ) ) {
			return wp_kses_post( $value );
		}

		return in_array( $column, Plan::MULTILINE, true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}
}
