<?php
/**
 * Advanced Parameters → Import from WooCommerce: copies a whole WooCommerce shop from its database.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Service\Migration\IdMap;
use BlazingSun\Store\Service\Migration\ShopImport;
use BlazingSun\Store\Service\Migration\SourceDatabase;
use BlazingSun\Store\Service\Migration\Woo\WooPlan;
use BlazingSun\Store\Service\Migration\Woo\WooReader;
use BlazingSun\Store\Service\Migration\Woo\WooSource;
use wpdb;

/**
 * Its run also keeps "settings" (copy the shop settings too, off by default: the store keeps its own).
 */
final class WooImportPage extends ImportPage {

	public const SLUG = 'bs-store-woo-import';

	protected const ACTION = 'bs_store_woo_import';

	protected const KIND = 'wc';

	/**
	 * Tables, version, order storage and counts of the shop.
	 *
	 * @param SourceDatabase $source Source database.
	 * @return array<string,mixed>|string
	 */
	protected function inspect( SourceDatabase $source ): array|string {
		return WooPlan::inspect( $source );
	}

	/**
	 * No options besides the mode.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	protected function start_options( array $state ): array {
		return array();
	}

	/**
	 * The importer, with the WooCommerce reader.
	 *
	 * @param wpdb                $db     Our database.
	 * @param SourceDatabase      $source Source.
	 * @param IdMap               $map    Id map.
	 * @param array<string,mixed> $state  State.
	 */
	protected function importer( wpdb $db, SourceDatabase $source, IdMap $map, array $state ): ShopImport {
		[ $media, $writer, $names ] = self::parts( $db, $map, $state );
		$reader                     = new WooReader( $db, new WooSource( $source ), $map, $this->config, (string) $state['source'], (bool) $state['dry'], ! empty( $state['settings'] ), $names );

		return new ShopImport( $db, $source, $map, $media, $writer, $names, $reader );
	}

	/**
	 * Template values.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	protected function view( array $state ): array {
		$steps = WooPlan::steps();
		if ( empty( $state['settings'] ) ) {
			unset( $steps['configuration'] );
		}

		return array(
			'kind'       => 'wc',
			'counts'     => (array) ( $state['counts'] ?? array() ),
			'not_copied' => isset( $state['tables'] ) ? WooPlan::not_copied( $state ) : array(),
			'steps'      => array_keys( $steps ),
		);
	}

	/**
	 * Text of the "not a shop" notice.
	 */
	protected static function not_a_shop(): string {
		return __( 'No WooCommerce shop was found in this database with this table prefix.', 'bs-store' );
	}
}
