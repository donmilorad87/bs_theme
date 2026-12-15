<?php
/**
 * Combinations generator: every mix of the chosen attribute values, one value per group (thirty bees "Product combinations generator").
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure: no database. Unlike thirty bees, which deletes every combination first, existing combinations are kept and skipped.
 */
final class CombinationGenerator {

	/** Most combinations one run creates; more would make one request too slow. */
	public const MAX_PER_RUN = 200;

	/**
	 * Identity of a set of attribute values: the same values in any order give the same key.
	 *
	 * @param int[] $attribute_ids Attribute value ids.
	 */
	public static function key( array $attribute_ids ): string {
		$ids = array_unique( array_map( 'intval', $attribute_ids ) );
		sort( $ids );

		return implode( '-', $ids );
	}

	/**
	 * The new combinations: the cartesian product of the groups' values, without the ones that exist, at most $limit.
	 *
	 * @param array<int,int[]> $groups   Attribute group => chosen value ids; empty groups are left out.
	 * @param array<int,int[]> $existing Combination id => its value ids.
	 * @param int              $limit    Most sets returned.
	 * @return array{sets:array<int,int[]>,truncated:bool} Sets in order (first group slowest); truncated when more were possible.
	 */
	public static function generate( array $groups, array $existing, int $limit = self::MAX_PER_RUN ): array {
		$lists = array();
		foreach ( $groups as $values ) {
			$values = array_values( array_unique( array_filter( array_map( 'intval', $values ) ) ) );
			if ( array() !== $values ) {
				$lists[] = $values;
			}
		}
		$result = array(
			'sets'      => array(),
			'truncated' => false,
		);
		if ( array() === $lists || $limit < 1 ) {
			return $result;
		}
		$taken = array_flip( array_map( array( self::class, 'key' ), $existing ) );
		$total = (int) array_product( array_map( 'count', $lists ) );
		// Every existing combination is skipped at most once, so this many steps find $limit new ones plus one to tell truncation.
		$steps = min( $total, $limit + count( $taken ) + 1 );
		for ( $index = 0; $index < $steps; $index++ ) {
			$set = self::nth( $lists, $index );
			if ( isset( $taken[ self::key( $set ) ] ) ) {
				continue;
			}
			if ( count( $result['sets'] ) === $limit ) {
				$result['truncated'] = true;
				break;
			}
			$result['sets'][] = $set;
		}

		return $result;
	}

	/**
	 * The set at a position of the cartesian product (mixed-radix counting, last list fastest).
	 *
	 * @param array<int,int[]> $lists Value lists, none empty.
	 * @param int              $index Position.
	 * @return int[]
	 */
	private static function nth( array $lists, int $index ): array {
		$set = array();
		for ( $i = count( $lists ) - 1; $i >= 0; $i-- ) {
			$size      = count( $lists[ $i ] );
			$set[ $i ] = $lists[ $i ][ $index % $size ];
			$index     = intdiv( $index, $size );
		}
		ksort( $set );

		return array_values( $set );
	}
}
