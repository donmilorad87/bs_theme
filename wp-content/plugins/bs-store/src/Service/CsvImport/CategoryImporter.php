<?php
/**
 * Imports categories.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\Category;

/**
 * A category is found by its id, else by its name under the same parent. The parent is an id, a name, or a path
 * of names ("Clothes/Shoes"); missing parents are created. Every save brings the tree up to date (Model\Category).
 */
final class CategoryImporter implements ImporterInterface {

	/**
	 * Columns.
	 *
	 * @return array<string,array{label:string,required:bool,example:string,aliases?:string[]}>
	 */
	public function columns(): array {
		return array(
			'id'          => array(
				'label'    => __( 'ID', 'bs-store' ),
				'required' => false,
				'example'  => '',
				'aliases'  => array( 'Category ID' ),
			),
			'active'      => array(
				'label'    => __( 'Active (0/1)', 'bs-store' ),
				'required' => false,
				'example'  => '1',
			),
			'name'        => array(
				'label'    => __( 'Name', 'bs-store' ),
				'required' => true,
				'example'  => 'Shoes',
			),
			'parent'      => array(
				'label'    => __( 'Parent category', 'bs-store' ),
				'required' => false,
				'example'  => 'Home/Clothes',
			),
			'description' => array(
				'label'    => __( 'Description', 'bs-store' ),
				'required' => false,
				'example'  => '<p>Shoes for every season.</p>',
			),
		) + Lookup::meta_columns() + array(
			'link_rewrite' => array(
				'label'    => __( 'Rewritten URL', 'bs-store' ),
				'required' => false,
				'example'  => 'shoes',
				'aliases'  => array( 'URL rewritten' ),
			),
			'image'        => array(
				'label'    => __( 'Image URL', 'bs-store' ),
				'required' => false,
				'example'  => 'https://example.com/shoes.jpg',
			),
		);
	}

	/**
	 * Names in a parent path, trimmed.
	 *
	 * @param string $cell Cell.
	 * @return string[]
	 */
	public static function path( string $cell ): array {
		return array_values( array_filter( array_map( 'trim', explode( '/', $cell ) ), static fn( string $name ): bool => '' !== $name ) );
	}

	/**
	 * Imports one row.
	 *
	 * @param array<string,string> $row     Cells.
	 * @param ImportOptions        $options Choices.
	 */
	public function import_row( array $row, ImportOptions $options ): RowResult {
		$parent = self::parent_id( $row['parent'] ?? '' );
		if ( is_string( $parent ) ) {
			return RowResult::skipped( array( $parent ) );
		}
		$id    = absint( $row['id'] ?? 0 );
		$found = $id > 0 ? Category::find( $id ) : null;
		$found = $found ?? self::child( $parent, $row['name'] ?? '' );
		$item  = $found ?? new Category( array( 'active' => 1 ) );
		if ( null === $found || '' !== ( $row['parent'] ?? '' ) ) {
			$item->set( 'id_parent', $parent );
		}
		foreach ( array_intersect_key( $row, array_flip( array( 'name', 'description', 'meta_title', 'meta_keywords', 'meta_description', 'link_rewrite' ) ) ) as $column => $value ) {
			$item->set( $column, $value );
		}
		if ( isset( $row['active'] ) && '' !== $row['active'] ) {
			$item->set( 'active', Lookup::boolean( $row['active'] ) );
		}
		if ( ! $item->save() ) {
			return RowResult::skipped( array( Lookup::message( $item->validate(), $row['name'] ?? '' ) ) );
		}
		if ( null === $found && $options->force_ids ) {
			$item = Lookup::force_id( $item, $id ) ?? $item;
		}
		if ( ! $item->ensure_groups() ) {
			return RowResult::skipped( array( Lookup::message( array( 'groups' => 'invalid' ), $row['name'] ?? '' ) ) );
		}
		$errors = Lookup::attach_image( $item, 'id_image', $row['image'] ?? '' );

		return null === $found ? RowResult::created( $errors ) : RowResult::updated( $errors );
	}

	/**
	 * Deletes every category except the root and the home category, with their product and customer-group links.
	 */
	public function delete_all(): bool {
		global $wpdb;
		$table = Category::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; one statement each instead of a model call per row.
		$done = false !== $wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l JOIN %i c ON c.id_category = l.id_category WHERE c.id_parent > 0 AND c.is_root_category = 0', $wpdb->prefix . 'bs_store_category_product', $table ) );
		$done = false !== $wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l JOIN %i c ON c.id_category = l.id_category WHERE c.id_parent > 0 AND c.is_root_category = 0', $wpdb->prefix . 'bs_store_category_group', $table ) ) && $done;
		$done = false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id_parent > 0 AND is_root_category = 0', $table ) ) && $done;
		$done = false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET id_category_default = 0', $wpdb->prefix . 'bs_store_product' ) ) && $done;
		// phpcs:enable

		return $done;
	}

	/**
	 * The home category (the shop's top category), else the root; 0 when the tree is empty.
	 */
	public static function home(): int {
		$home = Lookup::find_by( Category::class, 'is_root_category', '1' ) ?? Lookup::find_by( Category::class, 'id_parent', '0' );

		return null === $home ? 0 : $home->id();
	}

	/**
	 * The category a parent cell names, created along its path when missing.
	 *
	 * @param string $cell Id, name or path; '' for the home category.
	 * @return int|string Id, or why there is none.
	 */
	public static function parent_id( string $cell ): int|string {
		if ( ctype_digit( $cell ) ) {
			return null === Category::find( (int) $cell )
				/* translators: %s: category id from the file. */
				? sprintf( __( 'There is no category with the id %s.', 'bs-store' ), $cell )
				: (int) $cell;
		}
		$current = 0;
		foreach ( self::path( $cell ) as $depth => $name ) {
			$found = 0 === $depth ? Lookup::find_by( Category::class, 'name', $name ) : self::child( $current, $name );
			if ( null === $found ) {
				$found = new Category(
					array(
						'name'      => $name,
						'id_parent' => 0 === $current ? self::home() : $current,
						'active'    => 1,
					)
				);
				if ( ! $found->save() || ! $found->ensure_groups() ) {
					return Lookup::message( $found->validate(), $name );
				}
			}
			$current = $found->id();
		}

		return 0 === $current ? self::home() : $current;
	}

	/**
	 * A category with this name directly under a parent.
	 *
	 * @param int    $parent_id Parent id.
	 * @param string $name   Name.
	 */
	private static function child( int $parent_id, string $name ): ?Category {
		if ( '' === $name ) {
			return null;
		}
		$rows = Category::paginate(
			array(
				'where'    => array(
					'id_parent' => $parent_id,
					'name'      => $name,
				),
				'per_page' => 1,
			)
		)['rows'];

		return $rows[0] ?? null;
	}
}
