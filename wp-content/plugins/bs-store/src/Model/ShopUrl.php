<?php
/**
 * Model of the bs_store_shop_url table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * An address a shop answers on: domain plus an optional folder (physical_uri + virtual_uri).
 */
final class ShopUrl extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'shop_url',
			'primary' => 'id_shop_url',
			'fields'  => array(
				'id_shop'      => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'domain'       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 150,
					'validate' => 'generic_name',
				),
				'domain_ssl'   => array(
					'type'     => self::TYPE_STRING,
					'size'     => 150,
					'validate' => 'generic_name',
				),
				'physical_uri' => array(
					'type'     => self::TYPE_STRING,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'virtual_uri'  => array(
					'type'     => self::TYPE_STRING,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'main'         => array( 'type' => self::TYPE_BOOL ),
				'active'       => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
			),
		);
	}

	/**
	 * Saves the row; a shop has one main URL, so saving a main URL clears the flag on the shop's other URLs.
	 */
	public function save(): bool {
		if ( ! parent::save() ) {
			return false;
		}
		if ( 1 !== $this->get( 'main' ) ) {
			return true;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET main = 0 WHERE id_shop = %d AND id_shop_url <> %d', self::table(), $this->get( 'id_shop' ), $this->id() ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Clearing the other main URLs of shop ' . $this->get( 'id_shop' ) . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
