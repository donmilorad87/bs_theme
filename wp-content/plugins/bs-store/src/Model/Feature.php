<?php
/**
 * Model of the bs_store_feature table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Product feature (Material, Weight…), shown in a product's data sheet. Its values are FeatureValue rows.
 */
final class Feature extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'feature',
			'primary' => 'id_feature',
			'fields'  => array(
				'name'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'position' => array( 'type' => self::TYPE_INT ),
			),
		);
	}

	/**
	 * Deletes the feature with its values.
	 */
	public function delete(): bool {
		$id = $this->id();
		if ( ! parent::delete() ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->delete( FeatureValue::table(), array( 'id_feature' => $id ), array( '%d' ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Deleting the values of feature ' . $id . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
