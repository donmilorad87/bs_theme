<?php
/**
 * Model of the bs_store_customization table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_customization: what a customer entered for a customizable product in a cart. The values
 * are in bs_store_customized_data (type 0 = file as a media attachment id, 1 = text, per id_customization_field).
 */
final class Customization extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'customization',
			'primary' => 'id_customization',
			'fields'  => array(
				'id_product_attribute' => array( 'type' => self::TYPE_INT ),
				'id_address_delivery'  => array( 'type' => self::TYPE_INT ),
				'id_cart'              => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product'           => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'quantity'             => array( 'type' => self::TYPE_INT ),
				'quantity_refunded'    => array( 'type' => self::TYPE_INT ),
				'quantity_returned'    => array( 'type' => self::TYPE_INT ),
				'in_cart'              => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}

	/**
	 * Deletes the customizations of a cart line with their values (the line was removed).
	 *
	 * @param int $id_cart              Cart.
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	public static function remove_for_line( int $id_cart, int $id_product, int $id_product_attribute ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		self::delete_images( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT d.`value` FROM %i c JOIN %i d ON d.id_customization = c.id_customization WHERE c.id_cart = %d AND c.id_product = %d AND c.id_product_attribute = %d AND d.`type` = 0', self::table(), $wpdb->prefix . 'bs_store_customized_data', $id_cart, $id_product, $id_product_attribute ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; one statement removes the values with their customization.
		$done = false !== $wpdb->query( $wpdb->prepare( 'DELETE c, d FROM %i c LEFT JOIN %i d ON d.id_customization = c.id_customization WHERE c.id_cart = %d AND c.id_product = %d AND c.id_product_attribute = %d', self::table(), $wpdb->prefix . 'bs_store_customized_data', $id_cart, $id_product, $id_product_attribute ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Removing the customizations of cart ' . $id_cart . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}

	/**
	 * Deletes one customization that never went into the cart (adding it failed), with its values and images.
	 *
	 * @param int $id Customization.
	 */
	public static function discard( int $id ): void {
		global $wpdb;
		$data = $wpdb->prefix . 'bs_store_customized_data';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		self::delete_images( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT `value` FROM %i WHERE id_customization = %d AND `type` = 0', $data, $id ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; one statement removes the values with their customization.
		if ( false === $wpdb->query( $wpdb->prepare( 'DELETE c, d FROM %i c LEFT JOIN %i d ON d.id_customization = c.id_customization WHERE c.id_customization = %d AND c.in_cart = 0', self::table(), $data, $id ) ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Removing customization ' . $id . ' failed: ' . $wpdb->last_error );
		}
	}

	/**
	 * Deletes the personalisation images (attachments) of removed customizations.
	 *
	 * @param array<int,string> $ids Attachment ids.
	 */
	private static function delete_images( array $ids ): void {
		foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
			if ( false === wp_delete_attachment( $id, true ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed delete must leave a trace.
				error_log( '[bs-store] Deleting personalisation image ' . $id . ' failed.' );
			}
		}
	}
}
