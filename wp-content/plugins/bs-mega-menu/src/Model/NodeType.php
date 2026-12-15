<?php
/**
 * The three kinds of menu item and how they may nest.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Model;

/**
 * Category (top level) > group (sub-heading) > link. A category may also hold links directly.
 */
final class NodeType {

	public const CATEGORY = 'category';
	public const GROUP    = 'group';
	public const LINK     = 'link';

	/**
	 * Parent type ('' = top level) => child types it accepts.
	 * Mirrored in assets/js/admin/classes/TreeStore.js.
	 */
	private const CHILDREN = array(
		''             => array( self::CATEGORY ),
		self::CATEGORY => array( self::GROUP, self::LINK ),
		self::GROUP    => array( self::LINK ),
		self::LINK     => array(),
	);

	/**
	 * Whether the string is one of the three types.
	 *
	 * @param string $node_type Type to check.
	 */
	public static function is_valid( string $node_type ): bool {
		return '' !== $node_type && isset( self::CHILDREN[ $node_type ] );
	}

	/**
	 * Whether a child of one type may sit under a parent of another.
	 *
	 * @param string|null $parent_type Parent type, null for the top level.
	 * @param string      $child_type  Child type.
	 */
	public static function can_nest( ?string $parent_type, string $child_type ): bool {
		return in_array( $child_type, self::CHILDREN[ $parent_type ?? '' ] ?? array(), true );
	}
}
