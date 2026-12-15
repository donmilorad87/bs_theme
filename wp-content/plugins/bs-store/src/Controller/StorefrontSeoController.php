<?php
/**
 * Title, meta description, canonical, social cards, robots and Schema.org of the store pages, given to the theme's SEO layer.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StoreSchema;

/**
 * The theme prints one set of tags for every page; for a store page it asks the bs_seo_meta_<field> filters
 * (description, canonical, og_title, og_description, og_image, og_type), bs_breadcrumb_items and bs_schema_graph, which this class answers.
 * The document title goes through WordPress' own document_title_parts, and noindex through wp_robots.
 */
final class StorefrontSeoController {

	/** Longest generated meta description, in characters. */
	private const DESCRIPTION_LENGTH = 160;

	/**
	 * Constructor.
	 *
	 * @param StorefrontController $storefront Gives the current store view.
	 * @param bool                 $emit       BS_EMIT_SEO_FIELDS: print the canonical address and the hreflang links.
	 */
	public function __construct(
		private readonly StorefrontController $storefront,
		private readonly bool $emit = true
	) {}

	/**
	 * Hooks into WordPress and the theme.
	 */
	public function register(): void {
		add_filter( 'document_title_parts', array( $this, 'title_parts' ) );
		add_filter( 'bs_seo_meta_description', array( $this, 'description' ) );
		add_filter( 'bs_seo_meta_og_description', array( $this, 'description' ) );
		add_filter( 'bs_seo_meta_canonical', array( $this, 'canonical' ) );
		add_filter( 'bs_seo_meta_og_title', array( $this, 'social_title' ) );
		add_filter( 'bs_seo_meta_og_image', array( $this, 'image' ) );
		add_filter( 'bs_seo_meta_og_type', array( $this, 'og_type' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'bs_schema_graph', array( $this, 'graph' ) );
		add_filter( 'bs_breadcrumb_items', array( $this, 'breadcrumb' ) );
		add_action( 'wp_head', array( $this, 'hreflang' ), 5 );
	}

	/**
	 * The page in every language of the theme (hreflang links, x-default = the default language), on indexed pages.
	 */
	public function hreflang(): void {
		$view = $this->storefront->view();
		if ( ! $this->emit || null === $view || ! empty( $view['noindex'] ) || '' === (string) $view['canonical'] ) {
			return;
		}
		$roots = StoreLinks::language_roots();
		if ( array() === $roots ) {
			return;
		}
		$alternates = StoreLinks::alternates( $this->canonical( '' ), trailingslashit( bs_get_language_home_url() ), $roots );
		foreach ( $alternates as $iso => $url ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( $iso ), esc_url( $url ) );
		}
		$default = array_search( home_url( '/' ), $roots, true );
		if ( false !== $default && isset( $alternates[ $default ] ) ) {
			printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( $alternates[ $default ] ) );
		}
	}

	/**
	 * The theme's breadcrumb (and its BreadcrumbList node) shows the store trail.
	 *
	 * @param array<int,array<string,string>> $items Theme items.
	 * @return array<int,array<string,string>>
	 */
	public function breadcrumb( array $items ): array {
		$view = $this->storefront->view();
		if ( null === $view || array() === $view['breadcrumb'] ) {
			return $items;
		}
		$trail = array();
		foreach ( $view['breadcrumb'] as $crumb ) {
			$trail[] = array(
				'label' => wp_strip_all_tags( $crumb['label'] ),
				'url'   => $crumb['url'],
			);
		}
		// The current page is shown without a link.
		unset( $trail[ count( $trail ) - 1 ]['url'] );

		return $trail;
	}

	/**
	 * Page title in the browser tab.
	 *
	 * @param array<string,string> $parts Title parts.
	 * @return array<string,string>
	 */
	public function title_parts( array $parts ): array {
		$view = $this->storefront->view();
		if ( null === $view ) {
			return $parts;
		}
		$parts['title'] = $this->title( $view );
		unset( $parts['tagline'] );
		if ( (int) ( $view['page'] ?? 1 ) > 1 ) {
			/* translators: %d: page number of a product list. */
			$parts['page'] = sprintf( __( 'Page %d', 'bs-store' ), (int) $view['page'] );
		}

		return $parts;
	}

	/**
	 * Meta description: the one typed in, else the start of the page's description.
	 *
	 * @param string $value Theme value.
	 */
	public function description( string $value ): string {
		$view = $this->storefront->view();
		if ( null === $view ) {
			return $value;
		}
		if ( '' !== (string) $view['meta_description'] ) {
			return (string) $view['meta_description'];
		}
		$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $view['description_short'] ?? '' ) . ' ' . (string) ( $view['description'] ?? '' ) ) ) );

		return mb_strlen( $text ) > self::DESCRIPTION_LENGTH ? mb_substr( $text, 0, self::DESCRIPTION_LENGTH - 3 ) . '...' : $text;
	}

	/**
	 * Canonical URL (with the page number of a list after page 1).
	 *
	 * @param string $value Theme value.
	 */
	public function canonical( string $value ): string {
		$view = $this->storefront->view();
		if ( null === $view || '' === (string) $view['canonical'] ) {
			return $value;
		}
		if ( ! $this->emit ) {
			return '';
		}
		$page = (int) ( $view['page'] ?? 1 );

		return $page > 1 ? add_query_arg( 'pg', $page, (string) $view['canonical'] ) : (string) $view['canonical'];
	}

	/**
	 * Title for social cards.
	 *
	 * @param string $value Theme value.
	 */
	public function social_title( string $value ): string {
		$view = $this->storefront->view();

		return null === $view ? $value : $this->title( $view );
	}

	/**
	 * Image for social cards: the product cover, category image or brand logo.
	 *
	 * @param string $value Theme value.
	 */
	public function image( string $value ): string {
		$view = $this->storefront->view();
		$src  = null === $view || (int) $view['image'] <= 0 ? false : wp_get_attachment_image_url( (int) $view['image'], 'large' );

		return false === $src ? $value : $src;
	}

	/**
	 * Open Graph type: product on product pages.
	 *
	 * @param string $value Theme value.
	 */
	public function og_type( string $value ): string {
		$view = $this->storefront->view();

		return null === $view ? $value : (string) $view['og_type'];
	}

	/**
	 * Keeps search results, the cart and the maintenance page out of search engines.
	 *
	 * @param array<string,bool|string> $robots Directives.
	 * @return array<string,bool|string>
	 */
	public function robots( array $robots ): array {
		$view = $this->storefront->view();
		if ( null !== $view && ! empty( $view['noindex'] ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}

		return $robots;
	}

	/**
	 * Adds the page's nodes (Product, ItemList), and the breadcrumb node when the theme did not add one (its breadcrumb is off).
	 *
	 * @param array<int,mixed> $graph Graph nodes.
	 * @return array<int,mixed>
	 */
	public function graph( array $graph ): array {
		$view = $this->storefront->view();
		if ( null === $view ) {
			return $graph;
		}
		$has_trail = array() !== array_filter( $graph, static fn( $node ): bool => is_array( $node ) && 'BreadcrumbList' === ( $node['@type'] ?? '' ) );
		if ( ! $has_trail && array() !== $view['breadcrumb'] && '' !== (string) $view['canonical'] ) {
			$graph[] = StoreSchema::breadcrumb_list( strtok( (string) $view['canonical'], '?#' ) . '#breadcrumb', $view['breadcrumb'] );
		}

		return array_merge( $graph, (array) $view['schema'] );
	}

	/**
	 * Title of a view: the SEO title typed in, else the page title.
	 *
	 * @param array<string,mixed> $view View.
	 */
	private function title( array $view ): string {
		return '' !== (string) $view['meta_title'] ? (string) $view['meta_title'] : wp_strip_all_tags( (string) $view['title'] );
	}
}
