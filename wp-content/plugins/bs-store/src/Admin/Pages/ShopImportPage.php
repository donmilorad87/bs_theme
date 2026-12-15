<?php
/**
 * Advanced Parameters → Import from thirty bees: copies a whole thirty bees / PrestaShop 1.6 shop from its database.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Service\Migration\IdMap;
use BlazingSun\Store\Service\Migration\Plan;
use BlazingSun\Store\Service\Migration\ShopImport;
use BlazingSun\Store\Service\Migration\SourceDatabase;
use wpdb;

/**
 * Its run also keeps the chosen language (lang) and the shop's languages.
 */
final class ShopImportPage extends ImportPage {

	public const SLUG = 'bs-store-shop-import';

	protected const ACTION = 'bs_store_shop_import';

	protected const KIND = 'tb';

	/**
	 * Tables, languages and default language of the shop.
	 *
	 * @param SourceDatabase $source Source database.
	 * @return array<string,mixed>|string
	 */
	protected function inspect( SourceDatabase $source ): array|string {
		$found = ShopImport::inspect( $source );

		return is_string( $found ) ? $found : $found + array( 'lang' => $found['default_lang'] );
	}

	/**
	 * The chosen language.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	protected function start_options( array $state ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
		$lang = absint( wp_unslash( $_POST['lang'] ?? $state['lang'] ) );

		return array( 'lang' => isset( $state['languages'][ $lang ] ) ? $lang : (int) $state['lang'] );
	}

	/**
	 * The importer.
	 *
	 * @param wpdb                $db     Our database.
	 * @param SourceDatabase      $source Source.
	 * @param IdMap               $map    Id map.
	 * @param array<string,mixed> $state  State.
	 */
	protected function importer( wpdb $db, SourceDatabase $source, IdMap $map, array $state ): ShopImport {
		[ $media, $writer, $names ] = self::parts( $db, $map, $state );

		return new ShopImport( $db, $source, $map, $media, $writer, $names );
	}

	/**
	 * Template values.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	protected function view( array $state ): array {
		$main   = array( 'product', 'product_attribute', 'category', 'image', 'customer', 'address', 'orders', 'carrier', 'manufacturer', 'supplier' );
		$counts = array();
		foreach ( $main as $table ) {
			$counts[ $table ] = (int) ( $state['tables'][ $table ]['rows'] ?? 0 );
		}

		return array(
			'kind'       => 'tb',
			'counts'     => $counts,
			'not_copied' => isset( $state['tables'] ) ? ShopImport::not_copied( $state['tables'] ) : array(),
			'steps'      => array_keys( Plan::steps() ),
		);
	}

	/**
	 * Text of the "not a shop" notice.
	 */
	protected static function not_a_shop(): string {
		return __( 'No thirty bees or PrestaShop 1.6 shop was found in this database with this table prefix.', 'bs-store' );
	}
}
