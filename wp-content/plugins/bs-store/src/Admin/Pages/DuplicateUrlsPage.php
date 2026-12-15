<?php
/**
 * Preferences → Duplicate URLs: store pages that share one address (thirty bees' AdminDuplicateUrls), and WordPress
 * pages hidden below the store address. Read-only report with links to fix each one.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\DuplicateUrlFinder;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StoreRouter;

/**
 * The rows are read here; DuplicateUrlFinder builds the addresses and finds the clashes.
 */
final class DuplicateUrlsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-duplicate-urls';

	/** WordPress pages and posts looked at. */
	private const MAX_POSTS = 2000;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * No handlers: the report changes nothing.
	 */
	public function register(): void {}

	/**
	 * Prints the report.
	 */
	public function render(): void {
		$links    = StoreLinks::current();
		$base     = $links->base_slug();
		$bs_store = array(
			'groups' => DuplicateUrlFinder::find( $this->rows( $base ), $links->rules() ),
			'home'   => $links->home(),
			'base'   => $base,
			'labels' => self::labels(),
			'edit'   => array( self::class, 'edit_url' ),
			'seo'    => OrderAdmin::url( 'bs-store-seo-urls' ),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/duplicate-urls.php';
	}

	/**
	 * Where a page of the report is edited; '' for a fixed store page.
	 *
	 * @param string $entity Entity.
	 * @param int    $id     Id.
	 */
	public static function edit_url( string $entity, int $id ): string {
		return match ( $entity ) {
			'product'      => ProductPage::url(
				array(
					'action' => 'edit',
					'id'     => $id,
				)
			),
			'category'     => OrderAdmin::url(
				CategoriesPage::FORM_SLUG,
				array(
					'action' => 'edit',
					'id'     => $id,
				)
			),
			'manufacturer' => OrderAdmin::url(
				'bs-store-manufacturers',
				array(
					'action' => 'edit',
					'id'     => $id,
				)
			),
			'supplier'     => OrderAdmin::url(
				'bs-store-suppliers',
				array(
					'action' => 'edit',
					'id'     => $id,
				)
			),
			'wp_page'      => (string) get_edit_post_link( $id, 'raw' ),
			default        => '',
		};
	}

	/**
	 * Names of the kinds of page.
	 *
	 * @return array<string,string>
	 */
	private static function labels(): array {
		return array(
			'page'         => __( 'Store page', 'bs-store' ),
			'category'     => __( 'Category', 'bs-store' ),
			'product'      => __( 'Product', 'bs-store' ),
			'manufacturer' => __( 'Brand', 'bs-store' ),
			'supplier'     => __( 'Supplier', 'bs-store' ),
			'wp_page'      => __( 'WordPress page', 'bs-store' ),
		);
	}

	/**
	 * Everything that has an address below the store base.
	 *
	 * @param string $base Store base slug.
	 * @return array<string,mixed> Input of DuplicateUrlFinder::find().
	 */
	private function rows( string $base ): array {
		global $wpdb;
		$p     = $wpdb->prefix . 'bs_store_';
		$read  = static function ( string $sql, string $table ) use ( $wpdb ): array {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table; $sql is fixed text with one %i.
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $table ), ARRAY_A );
			return is_array( $rows ) ? $rows : array();
		};
		$pages = StoreRouter::PAGES;
		/** This filter is documented in src/Controller/StorefrontController.php */
		$extra = apply_filters( 'bs_store_pages', array() );

		return array(
			'categories'   => $read( 'SELECT id_category, id_parent, level_depth, name, link_rewrite FROM %i', $p . 'category' ),
			'products'     => $read( 'SELECT id_product, name, link_rewrite, id_category_default, reference, ean13, id_manufacturer, id_supplier FROM %i', $p . 'product' ),
			'manufacturer' => $read( 'SELECT id_manufacturer AS id, name FROM %i', $p . 'manufacturer' ),
			'supplier'     => $read( 'SELECT id_supplier AS id, name FROM %i', $p . 'supplier' ),
			'pages'        => $pages + ( is_array( $extra ) ? $extra : array() ),
			'wp_pages'     => $this->wordpress_rows( $base ),
		);
	}

	/**
	 * Published WordPress pages and posts whose address starts with the store base.
	 *
	 * @param string $base Store base slug.
	 * @return array<int,array{id:int,name:string,path:string}>
	 */
	private function wordpress_rows( string $base ): array {
		$home  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$posts = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => 'publish',
				'numberposts'      => self::MAX_POSTS,
				'suppress_filters' => false,
			)
		);
		$rows  = array();
		foreach ( $posts as $post ) {
			$path = trim( substr( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ), strlen( $home ) ), '/' );
			if ( $path === $base || str_starts_with( $path, $base . '/' ) ) {
				$rows[] = array(
					'id'   => (int) $post->ID,
					'name' => get_the_title( $post ),
					'path' => rawurldecode( substr( $path, strlen( $base ) ) ),
				);
			}
		}

		return $rows;
	}
}
