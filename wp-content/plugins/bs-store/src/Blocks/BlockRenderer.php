<?php
/**
 * HTML of the store blocks: each prints the same template parts the PHP store pages print, with the current store
 * page as context (or a sample product / category in the block editor).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Blocks;

use BlazingSun\Store\Controller\StorefrontController;
use BlazingSun\Store\Service\StorefrontPages;
use BlazingSun\Store\Service\StorePages;
use LogicException;

/**
 * One instance per request (current()); render.php of every block calls render(). A block that needs a product
 * prints nothing outside a product page, so a misplaced block is harmless.
 */
final class BlockRenderer {

	/** Blocks that need a product page => template part. */
	private const PRODUCT_PARTS = array(
		'product-gallery'  => 'product-gallery',
		'product-title'    => 'product-title',
		'product-price'    => 'price',
		'product-summary'  => 'product-summary',
		'product-buy'      => 'product-buy',
		'product-sections' => 'product-details',
	);

	/** Sections of the product details blocks. */
	private const SECTIONS = array(
		'product-description' => array( 'description' ),
		'product-details'     => array( 'description', 'features', 'pack', 'downloads' ),
		'product-accessories' => array( 'accessories' ),
	);

	/**
	 * Renderer of this request.
	 *
	 * @var self|null
	 */
	private static ?self $current = null;

	/**
	 * View of the store page being printed with blocks; null elsewhere.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $view = null;

	/** Whether the catalogue is limited to the visitor's customer groups (blocks on ordinary pages). */
	private bool $limited = false;

	/**
	 * Constructor.
	 *
	 * @param StorefrontController $store       Store pages (views, sample views).
	 * @param StorefrontPages      $pages       Lists, tiles, brands.
	 * @param StorePages           $store_pages Which WordPress page prints which view.
	 */
	public function __construct(
		private readonly StorefrontController $store,
		private readonly StorefrontPages $pages,
		private readonly StorePages $store_pages
	) {}

	/**
	 * Makes this the renderer the blocks use.
	 *
	 * @param self $renderer Renderer.
	 */
	public static function set_current( self $renderer ): void {
		self::$current = $renderer;
	}

	/**
	 * Renderer the blocks use (the blocks are registered only together with it).
	 *
	 * @throws LogicException When the store is not running.
	 */
	public static function current(): self {
		if ( null === self::$current ) {
			throw new LogicException( 'BS Store blocks rendered before the store started.' );
		}

		return self::$current;
	}

	/**
	 * Prints a store page with the WordPress page chosen for it; false when there is none (use the PHP template).
	 *
	 * @param array<string,mixed> $view View of the request.
	 */
	public function print_page( array $view ): bool {
		$post = get_post( $this->store_pages->page_for( (string) $view['template'] ) );
		if ( null === $post || 0 === $post->ID ) {
			return false;
		}
		$this->view = $view;
		// Like the_content, without the filters other plugins add to posts (summaries, related posts, …).
		$html = wp_filter_content_tags( do_blocks( $post->post_content ) );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- block output, each block escapes its own.
		if ( 'product' === $view['template'] ) {
			// One root for the product scripts (gallery, combination picker), wherever the owner put the blocks.
			echo '<article class="bs-store-product bs-store-blocks" data-bs-store-product>' . $html;
			bs_store_template_part( 'product-combinations', $view );
			echo '</article>';
		} else {
			echo '<div class="bs-store-blocks bs-store-blocks--' . esc_attr( sanitize_html_class( (string) $view['template'] ) ) . '">' . $html . '</div>';
		}
		// phpcs:enable

		return true;
	}

	/**
	 * HTML of one block.
	 *
	 * @param string              $slug       Block folder name.
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render( string $slug, array $attributes ): string {
		$attrs = BlockAttributes::clean( $attributes );
		if ( null === $this->view && ! $this->limited ) {
			$this->store->limit_for_visitor();
			$this->limited = true;
		}
		ob_start();
		$this->print_block( $slug, $attrs );
		$html = trim( (string) ob_get_clean() );

		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * Prints one block.
	 *
	 * @param string              $slug  Block folder name.
	 * @param array<string,mixed> $attrs Clean attributes.
	 */
	private function print_block( string $slug, array $attrs ): void {
		if ( str_starts_with( $slug, 'product-' ) ) {
			$view = $this->context( 'product', $attrs['sample'] );
			if ( null !== $view ) {
				$this->product_block( $slug, $attrs, $view );
			}
			return;
		}
		match ( $slug ) {
			'store-heading', 'store-breadcrumb', 'store-sort' => $this->page_block( $slug, $this->context( 'list', $attrs['sample'] ) ),
			'store-products'   => $this->products( $attrs ),
			'store-categories' => $this->categories( $attrs ),
			'store-brands'     => bs_store_template_part( 'brand-tiles', $this->pages->brands( $attrs['kind'] ) ),
			'store-search'     => bs_store_template_part( 'search-form' ),
			'mini-cart'        => bs_store_template_part( 'mini-cart', array( 'cart' => bs_store_links()->cart() ) ),
			'cart'             => bs_store_template_part( 'cart', 'cart' === ( $this->view['template'] ?? '' ) ? $this->view : $this->pages->cart() ),
			'checkout', 'account' => $this->personal( $slug ),
			default            => null,
		};
	}

	/**
	 * A block of the product page.
	 *
	 * @param string              $slug  Block folder name.
	 * @param array<string,mixed> $attrs Clean attributes.
	 * @param array<string,mixed> $view  Product view.
	 */
	private function product_block( string $slug, array $attrs, array $view ): void {
		if ( isset( self::SECTIONS[ $slug ] ) ) {
			$view['bs_store_sections'] = self::SECTIONS[ $slug ];
			$view['bs_store_tabs']     = 'product-details' === $slug && $attrs['tabs'];
			$slug                      = 'product-sections';
		}
		if ( 'product-availability' === $slug ) {
			// Hidden for a product an extension sells its own way (BS Booking), like in the buy box.
			if ( ! apply_filters( 'bs_store_product_replaces_cart_form', false, $view ) ) {
				echo '<div aria-live="polite">';
				bs_store_template_part( 'availability', $view );
				echo '</div>';
			}
			return;
		}
		if ( isset( self::PRODUCT_PARTS[ $slug ] ) ) {
			bs_store_template_part( self::PRODUCT_PARTS[ $slug ], array( 'bs_store_availability' => $attrs['availability'] ) + $view );
		}
	}

	/**
	 * Heading, breadcrumb or sort bar of the current store page.
	 *
	 * @param string                   $slug Block folder name.
	 * @param array<string,mixed>|null $view Page view.
	 */
	private function page_block( string $slug, ?array $view ): void {
		if ( null === $view ) {
			return;
		}
		if ( 'store-heading' === $slug ) {
			bs_store_template_part( 'store-heading', $view );
		} elseif ( 'store-breadcrumb' === $slug && ( ! bs_store_theme_shows_breadcrumbs() || $this->editing() ) ) {
			bs_store_template_part( 'breadcrumb', $view );
		} elseif ( 'store-sort' === $slug && isset( $view['products'], $view['total'] ) ) {
			bs_store_template_part( 'product-sort', $view );
		}
	}

	/**
	 * Product grid: the page's own list (with pagination), or a list of its own.
	 *
	 * @param array<string,mixed> $attrs Clean attributes.
	 */
	private function products( array $attrs ): void {
		$own  = 'current' !== $attrs['source'];
		$view = $own ? null : $this->context( 'list', $attrs['sample'] );
		// The page's list: a list page's products, or the featured products on the store page.
		$list = $own ? $this->pages->block_cards( $attrs['source'], $attrs['category'], $attrs['products'], $attrs['perPage'], $attrs['order'] ) : ( $view['products'] ?? $view['featured'] ?? null );
		// An empty list page says so; any other empty list is left out (in the editor it says so too).
		if ( null === $list || ( array() === $list && ! isset( $view['products'] ) && ! $this->editing() ) ) {
			return;
		}
		echo '<div class="bs-store-products bs-store-products--cols-' . esc_attr( (string) $attrs['columns'] ) . '">';
		if ( '' !== $attrs['heading'] ) {
			echo '<h2 class="bs-store-section__title">' . esc_html( $attrs['heading'] ) . '</h2>';
		}
		if ( array() === $list ) {
			echo '<p class="bs-store-empty">' . esc_html__( 'No products to show here yet.', 'bs-store' ) . '</p>';
		} else {
			bs_store_template_part( 'product-grid', array( 'products' => $list ) );
		}
		if ( ! $own && $attrs['pagination'] && isset( $view['pages'] ) ) {
			bs_store_template_part( 'pagination', $view );
		}
		echo '</div>';
	}

	/**
	 * Category tiles: subcategories of the current category (the store's top categories on the store page), or of a chosen one.
	 *
	 * @param array<string,mixed> $attrs Clean attributes.
	 */
	private function categories( array $attrs ): void {
		if ( 'category' === $attrs['source'] ) {
			$tiles = $this->pages->category_tiles( $attrs['category'] > 0 ? $attrs['category'] : $this->pages->home_category() );
		} else {
			$view  = $this->context( 'list', $attrs['sample'] );
			$tiles = (array) ( $view['subcategories'] ?? $view['categories'] ?? array() );
		}
		if ( array() !== $tiles ) {
			bs_store_template_part(
				'category-tiles',
				array(
					'categories' => $tiles,
					'heading'    => '' !== $attrs['heading'] ? $attrs['heading'] : __( 'Categories', 'bs-store' ),
				)
			);
		}
	}

	/**
	 * Checkout or My account: only on its own store page (the view holds the visitor's cart or account).
	 *
	 * @param string $slug checkout | account.
	 */
	private function personal( string $slug ): void {
		$template = (string) ( $this->view['template'] ?? '' );
		if ( $template === $slug ) {
			bs_store_template_part( $slug, (array) $this->view );
		} elseif ( $this->editing() ) {
			echo '<p class="bs-store-notice">' . esc_html( 'checkout' === $slug ? __( 'The checkout of the visitor\'s cart is shown here.', 'bs-store' ) : __( 'The customer\'s account pages are shown here.', 'bs-store' ) ) . '</p>';
		}
	}

	/**
	 * View a block works with: the store page being printed, or a sample in the block editor.
	 *
	 * @param string $need   product | list.
	 * @param int    $sample Sample product / category id chosen in the editor (0 = first product / store page).
	 * @return array<string,mixed>|null
	 */
	private function context( string $need, int $sample ): ?array {
		if ( null !== $this->view ) {
			return 'product' === $need && 'product' !== $this->view['template'] ? null : $this->view;
		}

		return $this->editing() ? $this->store->sample_view( $need, $sample ) : null;
	}

	/**
	 * Whether the block is drawn for the block editor's preview (REST block renderer).
	 */
	private function editing(): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}
}
