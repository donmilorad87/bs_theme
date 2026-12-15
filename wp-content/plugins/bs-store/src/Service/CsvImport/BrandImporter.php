<?php
/**
 * What manufacturers and suppliers import the same way: name, switch, texts, search-engine fields and a logo.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\ObjectModel;

/**
 * A row is found by its id, else by its name; otherwise it is new.
 */
abstract class BrandImporter implements ImporterInterface {

	/**
	 * Model class.
	 *
	 * @return class-string<ObjectModel>
	 */
	abstract protected function model(): string;

	/**
	 * Product column holding the id of this kind of row.
	 */
	abstract protected function product_column(): string;

	/**
	 * Columns.
	 *
	 * @return array<string,array{label:string,required:bool,example:string,aliases?:string[]}>
	 */
	public function columns(): array {
		$model   = $this->model();
		$fields  = $model::definition()['fields'];
		$columns = array(
			'id'                => array(
				'label'    => __( 'ID', 'bs-store' ),
				'required' => false,
				'example'  => '',
				'aliases'  => array( 'Manufacturer ID', 'Supplier ID' ),
			),
			'active'            => array(
				'label'    => __( 'Active (0/1)', 'bs-store' ),
				'required' => false,
				'example'  => '1',
			),
			'name'              => array(
				'label'    => __( 'Name', 'bs-store' ),
				'required' => true,
				'example'  => 'Apple',
			),
			'description'       => array(
				'label'    => __( 'Description', 'bs-store' ),
				'required' => false,
				'example'  => '<p>Maker of phones and computers.</p>',
			),
			'short_description' => array(
				'label'    => __( 'Short description', 'bs-store' ),
				'required' => false,
				'example'  => '',
			),
		);

		return array_intersect_key( $columns, $fields + array( 'id' => 1 ) ) + Lookup::meta_columns() + array(
			'image' => array(
				'label'    => __( 'Image URL', 'bs-store' ),
				'required' => false,
				'example'  => 'https://example.com/logo.jpg',
			),
		);
	}

	/**
	 * Imports one row.
	 *
	 * @param array<string,string> $row     Cells.
	 * @param ImportOptions        $options Choices.
	 */
	public function import_row( array $row, ImportOptions $options ): RowResult {
		$model = $this->model();
		$id    = absint( $row['id'] ?? 0 );
		$found = $id > 0 ? $model::find( $id ) : null;
		$found = $found ?? Lookup::find_by( $model, 'name', $row['name'] ?? '' );
		$item  = $found ?? new $model( array( 'active' => 1 ) );
		$known = $model::definition()['fields'];
		foreach ( array_intersect_key( $row, $known, array_flip( array( 'name', 'description', 'short_description', 'meta_title', 'meta_keywords', 'meta_description' ) ) ) as $column => $value ) {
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
		$errors = Lookup::attach_image( $item, 'id_image', $row['image'] ?? '' );

		return null === $found ? RowResult::created( $errors ) : RowResult::updated( $errors );
	}

	/**
	 * Deletes every row and clears it from the products.
	 */
	public function delete_all(): bool {
		global $wpdb;
		$model = $this->model();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; one statement each instead of a model call per row.
		$done = false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $model::table() ) );
		$done = false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = 0', $wpdb->prefix . 'bs_store_product', $this->product_column() ) ) && $done;
		// phpcs:enable

		return $done;
	}
}
