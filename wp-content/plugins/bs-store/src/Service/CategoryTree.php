<?php
/**
 * Category tree arithmetic: depth, nested-set bounds and sibling order, worked out from id / parent / position alone.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure functions; Model\Category reads the rows and writes the result.
 * Rows are arrays with id_category, id_parent, position (and name for options()); values may be strings, as $wpdb returns them.
 */
final class CategoryTree {

	/**
	 * Depth, nested-set bounds and position of every category reachable from a top-level one (id_parent 0), in tree order.
	 * Siblings keep their order (position, then id) and are renumbered 0, 1, 2…; rows outside the tree (lost parent, loop) are left out.
	 *
	 * @param array<int,array<string,int|string>> $rows Category rows.
	 * @return array<int,array{level_depth:int,nleft:int,nright:int,position:int}> Id => values.
	 */
	public static function compute( array $rows ): array {
		$children = array();
		foreach ( $rows as $row ) {
			$children[ (int) $row['id_parent'] ][] = array( (int) $row['position'], (int) $row['id_category'] );
		}
		foreach ( $children as $parent => $list ) {
			sort( $list );
			$children[ $parent ] = array_column( $list, 1 );
		}

		$result  = array();
		$counter = 0;
		// Frames: id, depth, position, leaving. Each category is entered once and left once, so 2 × rows steps are enough.
		$stack = self::frames( $children[0] ?? array(), 0 );
		$limit = 2 * count( $rows );
		for ( $step = 0; $step < $limit && array() !== $stack; $step++ ) {
			list( $id, $depth, $position, $leaving ) = array_pop( $stack );
			if ( $leaving ) {
				$result[ $id ]['nright'] = ++$counter;
				continue;
			}
			$result[ $id ] = array(
				'level_depth' => $depth,
				'nleft'       => ++$counter,
				'nright'      => 0,
				'position'    => $position,
			);
			$stack[]       = array( $id, $depth, $position, true );
			array_push( $stack, ...self::frames( $children[ $id ] ?? array(), $depth + 1 ) );
		}

		return $result;
	}

	/**
	 * Whether $id is $ancestor or lies below it. Used to refuse moving a category under itself.
	 *
	 * @param array<int,int|string> $parents  Id => parent id of every category.
	 * @param int                   $ancestor Category being moved.
	 * @param int                   $id       Proposed parent.
	 */
	public static function is_descendant( array $parents, int $ancestor, int $id ): bool {
		$limit = count( $parents ) + 1;
		for ( $step = 0; $step < $limit && $id > 0; $step++ ) {
			if ( $id === $ancestor ) {
				return true;
			}
			$id = (int) ( $parents[ $id ] ?? 0 );
		}

		return false;
	}

	/**
	 * Id => name indented with one dash per level, in tree order, for a parent picker.
	 *
	 * @param array<int,array<string,int|string>> $rows Category rows with a name.
	 * @return array<int,string>
	 */
	public static function options( array $rows ): array {
		$names   = array_column( $rows, 'name', 'id_category' );
		$options = array();
		foreach ( self::compute( $rows ) as $id => $values ) {
			$options[ $id ] = str_repeat( '— ', $values['level_depth'] ) . $names[ $id ];
		}

		return $options;
	}

	/**
	 * Stack frames for a list of siblings, pushed so the first sibling is popped first.
	 *
	 * @param int[] $ids   Sibling ids in order.
	 * @param int   $depth Their depth.
	 * @return array<int,array{0:int,1:int,2:int,3:bool}>
	 */
	private static function frames( array $ids, int $depth ): array {
		$frames = array();
		foreach ( $ids as $position => $id ) {
			$frames[] = array( $id, $depth, $position, false );
		}

		return array_reverse( $frames );
	}
}
