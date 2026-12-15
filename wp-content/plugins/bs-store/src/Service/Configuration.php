<?php
/**
 * Store settings, kept in the bs_store_configuration table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Reads and writes named settings. With several shops a value can be set for one shop, for a shop group
 * or for all shops; the most specific one wins.
 */
final class Configuration {

	/**
	 * Values that apply to the current shop, loaded on first use.
	 *
	 * @var array<string,string>|null
	 */
	private ?array $values = null;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db            WordPress database object.
	 * @param int  $shop_id       Current shop.
	 * @param int  $shop_group_id Group of the current shop.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly int $shop_id = 1,
		private readonly int $shop_group_id = 1
	) {}

	/**
	 * Value of a setting for the current shop.
	 *
	 * @param string      $name     Setting name, e.g. BS_COUNTRY_DEFAULT.
	 * @param string|null $fallback Returned when the setting was never saved.
	 */
	public function get( string $name, ?string $fallback = null ): ?string {
		if ( null === $this->values ) {
			$this->values = $this->load();
		}

		return $this->values[ $name ] ?? $fallback;
	}

	/**
	 * Saves a setting. With the default scope (0, 0) it applies to every shop.
	 *
	 * @param string $name          Setting name: starts with an upper-case letter; letters, digits and underscores (BS_ROUTE_product_rule).
	 * @param string $value         Value.
	 * @param int    $shop_group_id Only for this shop group (0 = all).
	 * @param int    $shop_id       Only for this shop (0 = all).
	 */
	public function set( string $name, string $value, int $shop_group_id = 0, int $shop_id = 0 ): bool {
		if ( 1 !== preg_match( '/^[A-Z][A-Za-z0-9_]{1,189}$/', $name ) ) {
			return false;
		}
		$this->get( $name );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->query(
			$this->db->prepare(
				'INSERT INTO %i (name, value, id_shop_group, id_shop) VALUES (%s, %s, %d, %d) ON DUPLICATE KEY UPDATE value = VALUES(value), date_upd = CURRENT_TIMESTAMP',
				$this->db->prefix . 'bs_store_configuration',
				$name,
				$value,
				$shop_group_id,
				$shop_id
			)
		);
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Saving setting ' . $name . ' failed: ' . $this->db->last_error );

			return false;
		}
		// shortcut: the value is shown at once whatever its scope; exact again on the next request. Revisit with the multistore screens.
		$this->values[ $name ] = $value;

		return true;
	}

	/**
	 * Changes a value for the rest of this request only, nothing is saved (Geolocation: the visitor's country
	 * as BS_COUNTRY_DEFAULT for prices, taxes and shipping estimates).
	 *
	 * @param string $name  Setting name.
	 * @param string $value Value for this request.
	 */
	public function override( string $name, string $value ): void {
		$this->get( $name );
		$this->values[ $name ] = $value;
	}

	/**
	 * Reads every setting that applies to the current shop with one query.
	 *
	 * @return array<string,string>
	 */
	private function load(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; read once per request.
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT name, value, id_shop_group, id_shop FROM %i WHERE id_shop IN (0, %d) AND id_shop_group IN (0, %d)',
				$this->db->prefix . 'bs_store_configuration',
				$this->shop_id,
				$this->shop_group_id
			),
			ARRAY_A
		);

		$values = array();
		$ranks  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$rank = 0;
			if ( (int) $row['id_shop'] > 0 ) {
				$rank = 2;
			} elseif ( (int) $row['id_shop_group'] > 0 ) {
				$rank = 1;
			}
			if ( $rank >= ( $ranks[ $row['name'] ] ?? 0 ) ) {
				$ranks[ $row['name'] ]  = $rank;
				$values[ $row['name'] ] = (string) $row['value'];
			}
		}

		return $values;
	}
}
