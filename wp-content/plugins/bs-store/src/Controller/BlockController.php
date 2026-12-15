<?php
/**
 * Store blocks and store pages in WordPress: block types, block category, patterns, editor data, and the redirect
 * from a store page's own address to its store address.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StorePages;
use BlazingSun\Store\Service\StoreText;

/**
 * Blocks live in blocks/<slug>/ (block.json + render.php); one editor script (blocks/editor.js, no build step) draws
 * every block with ServerSideRender and its settings. Front-end behaviour is the store's own script
 * (assets/js/public), already loaded on every page for the mini-cart, so the blocks add no script of their own.
 */
final class BlockController {

	public const EDITOR_HANDLE = 'bs-store-blocks-editor';

	/**
	 * Constructor.
	 *
	 * @param StorePages $pages       Store pages.
	 * @param StoreLinks $links       Store URLs.
	 * @param string     $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly StorePages $pages,
		private readonly StoreLinks $links,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( $this, 'category' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
		add_action( 'template_redirect', array( $this, 'redirect_page' ), 2 );
	}

	/**
	 * Block types, the editor script and style, the pattern category and the patterns.
	 */
	public function register_blocks(): void {
		$dir = dirname( $this->plugin_file );
		wp_register_script( self::EDITOR_HANDLE, plugins_url( 'blocks/editor.js', $this->plugin_file ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), (string) filemtime( $dir . '/blocks/editor.js' ), true );
		wp_set_script_translations( self::EDITOR_HANDLE, 'bs-store', $dir . '/languages' );
		wp_register_style( 'bs-store-public', plugins_url( 'assets/css/store-public.css', $this->plugin_file ), array( 'bs-store-mini-cart' ), (string) filemtime( $dir . '/assets/css/store-public.css' ) );
		wp_register_style( 'bs-store-mini-cart', plugins_url( 'assets/css/store-mini-cart.css', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/css/store-mini-cart.css' ) );
		foreach ( (array) glob( $dir . '/blocks/*/block.json' ) as $file ) {
			register_block_type( dirname( (string) $file ) );
		}
		register_block_pattern_category( 'bs-store', array( 'label' => __( 'BS Store', 'bs-store' ) ) );
		foreach ( StorePages::definitions() as $key => $page ) {
			register_block_pattern(
				'bs-store/' . $key,
				array(
					/* translators: %s: page name, e.g. Cart. */
					'title'      => sprintf( __( 'Store page: %s', 'bs-store' ), $page['title'] ),
					'categories' => array( 'bs-store' ),
					'postTypes'  => array( 'page' ),
					'content'    => StorePages::pattern( $key ),
				)
			);
		}
	}

	/**
	 * Filter block_categories_all: the "BS Store" group in the block inserter.
	 *
	 * @param mixed $categories Categories.
	 * @return array<int,mixed>
	 */
	public function category( $categories ): array {
		$categories   = is_array( $categories ) ? $categories : array();
		$categories[] = array(
			'slug'  => 'bs-store',
			'title' => __( 'BS Store', 'bs-store' ),
			'icon'  => 'cart',
		);

		return $categories;
	}

	/**
	 * Products and categories the editor offers for samples and hand-picked lists.
	 */
	public function editor_data(): void {
		$label = static fn( array $options ): array => array_map(
			static fn( $id, $name ): array => array(
				'value' => (int) $id,
				'label' => wp_strip_all_tags( StoreText::get( (string) $name ) ),
			),
			array_keys( $options ),
			$options
		);
		$data  = array(
			'blocks'     => array_values( array_filter( array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ), static fn( string $name ): bool => str_starts_with( $name, 'bs-store/' ) ) ),
			'products'   => $label( array_slice( Product::options( 'name' ), 0, 500, true ) ),
			'categories' => $label( Category::options() ),
		);
		wp_add_inline_script( self::EDITOR_HANDLE, 'window.bsStoreBlocks = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * A store page's own address (/store/, /cart/, …) sends the visitor to the store address that shows it, so each
	 * page has one address. The category and product templates go to the store home.
	 */
	public function redirect_page(): void {
		$id  = is_page() ? (int) get_queried_object_id() : 0;
		$key = $id > 0 ? array_search( $id, $this->pages->ids(), true ) : false;
		if ( false === $key ) {
			return;
		}
		$url = match ( $key ) {
			'cart'     => $this->links->cart(),
			'checkout' => $this->links->checkout(),
			'account'  => $this->links->my_account(),
			default    => $this->links->home(),
		};
		wp_safe_redirect( $url, 301 );
		exit;
	}
}
