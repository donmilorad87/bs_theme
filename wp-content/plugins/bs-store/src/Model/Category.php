<?php
/**
 * Model of the bs_store_category table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

use BlazingSun\Store\Service\CategoryTree;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\FriendlyUrl;

/**
 * Product category. level_depth, nleft, nright and position are kept by the tree (Service\CategoryTree) after every save
 * and delete; the form never sets them. Root (id_parent 0) and the shop's home category (is_root_category) cannot be deleted.
 */
final class Category extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$meta = array(
			'type'     => self::TYPE_STRING,
			'size'     => 255,
			'validate' => 'generic_name',
		);

		return array(
			'table'   => 'category',
			'primary' => 'id_category',
			'fields'  => array(
				'id_parent'        => array( 'type' => self::TYPE_INT ),
				'id_shop_default'  => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'level_depth'      => array( 'type' => self::TYPE_INT ),
				'nleft'            => array( 'type' => self::TYPE_INT ),
				'nright'           => array( 'type' => self::TYPE_INT ),
				'position'         => array( 'type' => self::TYPE_INT ),
				'active'           => array( 'type' => self::TYPE_BOOL ),
				'is_root_category' => array( 'type' => self::TYPE_BOOL ),
				'id_image'         => array( 'type' => self::TYPE_INT ),
				'name'             => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'catalog_name',
				),
				'description'      => array( 'type' => self::TYPE_HTML ),
				// Not required here: save() makes it from the name when it is left empty.
				'link_rewrite'     => array(
					'type'     => self::TYPE_STRING,
					'size'     => 128,
					'validate' => 'link_rewrite',
				),
				'meta_title'       => array( 'size' => 128 ) + $meta,
				'meta_keywords'    => $meta,
				'meta_description' => $meta,
				'date_add'         => array( 'type' => self::TYPE_DATE ),
				'date_upd'         => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Column checks, plus: only the root has no parent, and a category cannot be moved below itself.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors  = parent::validate();
		$parents = array_column( self::tree_rows(), 'id_parent', 'id_category' );
		$parent  = (int) $this->get( 'id_parent' );
		if ( 0 === $parent && ( 0 === $this->id() || 0 !== (int) ( $parents[ $this->id() ] ?? -1 ) ) ) {
			$errors['id_parent'] = 'required';
		} elseif ( $this->id() > 0 && 0 !== $parent && CategoryTree::is_descendant( $parents, $this->id(), $parent ) ) {
			$errors['id_parent'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Saves the category, then brings the whole tree up to date. A new or moved category goes after its new siblings.
	 */
	public function save(): bool {
		if ( '' === $this->get( 'link_rewrite' ) ) {
			// BS_ALLOW_ACCENTED_CHARS_URL on: a Cyrillic name keeps its letters (see FriendlyUrl).
			$this->set( 'link_rewrite', FriendlyUrl::from_name( (string) $this->get( 'name' ) ) );
		}
		$parents = array_column( self::tree_rows(), 'id_parent', 'id_category' );
		if ( 0 === $this->id() || (int) ( $parents[ $this->id() ] ?? -1 ) !== $this->get( 'id_parent' ) ) {
			// Higher than any renumbered position (0 … rows − 1); the rebuild turns it into the next free one.
			$this->set( 'position', count( $parents ) );
		}

		return parent::save() && self::rebuild_tree();
	}

	/**
	 * Customer groups a new category is shown to: visitors, guests and customers, as in thirty bees.
	 *
	 * @return array<int,int>
	 */
	public static function default_groups(): array {
		global $wpdb;
		$config = new Configuration( $wpdb );

		return array_values( array_filter( array_map( static fn( string $name ): int => (int) $config->get( $name ), array( 'BS_UNIDENTIFIED_GROUP', 'BS_GUEST_GROUP', 'BS_CUSTOMER_GROUP' ) ) ) );
	}

	/**
	 * Shows a category that has no customer group yet to the default groups (a category without any is hidden).
	 */
	public function ensure_groups(): bool {
		if ( 0 === $this->id() || array() !== Association::ids( 'category_group', 'id_category', $this->id(), 'id_group' ) ) {
			return true;
		}

		return Association::replace( 'category_group', 'id_category', $this->id(), 'id_group', self::default_groups() );
	}

	/**
	 * Deletes the category; its subcategories move up to its parent, its customer-group links go.
	 */
	public function delete(): bool {
		if ( 0 === $this->id() || 0 === $this->get( 'id_parent' ) || 1 === $this->get( 'is_root_category' ) ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( false === $wpdb->update( self::table(), array( 'id_parent' => $this->get( 'id_parent' ) ), array( 'id_parent' => $this->id() ), array( '%d' ), array( '%d' ) ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Moving the subcategories of category ' . $this->id() . ' failed: ' . $wpdb->last_error );
			return false;
		}

		return Association::replace( 'category_group', 'id_category', $this->id(), 'id_group', array() )
			&& parent::delete()
			&& self::rebuild_tree();
	}

	/**
	 * Id => name indented by level, in tree order: the choices of every parent / category picker.
	 *
	 * @param string $label_field Ignored; categories are always labelled by name.
	 * @return array<int,string>
	 */
	public static function options( string $label_field = 'name' ): array {
		unset( $label_field );

		return CategoryTree::options( self::tree_rows() );
	}

	/**
	 * The tree columns, name and switches of every category.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function tree_rows(): array {
		global $wpdb;
		// shortcut: the whole table in one query (a shop has hundreds of categories at most); page it if that stops being true.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the tree must be read fresh.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id_category, id_parent, position, level_depth, nleft, nright, name, link_rewrite, active, is_root_category FROM %i', self::table() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Writes depth, bounds and position of every category whose values changed.
	 */
	private static function rebuild_tree(): bool {
		global $wpdb;
		$rows = array_column( self::tree_rows(), null, 'id_category' );
		$done = true;
		foreach ( CategoryTree::compute( $rows ) as $id => $values ) {
			$stored = array_map( 'intval', array_intersect_key( $rows[ $id ], $values ) );
			if ( $stored == $values ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same keys in another order are equal.
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $wpdb->update( self::table(), $values, array( 'id_category' => $id ), array( '%d', '%d', '%d', '%d' ), array( '%d' ) ) && $done;
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Updating the category tree failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
