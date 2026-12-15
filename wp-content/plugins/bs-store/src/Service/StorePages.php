<?php
/**
 * The WordPress pages the owner builds the store with: which page prints which store view, and making the defaults.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use Closure;

/**
 * Store, Cart, Checkout and My account are published pages; the category and product templates are private pages
 * (edited in the block editor like any page, never shown at their own address). Their ids are settings (BS_PAGE_*).
 * A view whose page is not set, in the bin or deleted is printed with its PHP template as before.
 */
final class StorePages {

	/** Page => setting that holds its id. */
	public const SETTINGS = array(
		'store'    => 'BS_PAGE_STORE',
		'cart'     => 'BS_PAGE_CART',
		'checkout' => 'BS_PAGE_CHECKOUT',
		'account'  => 'BS_PAGE_ACCOUNT',
		'category' => 'BS_PAGE_CATEGORY',
		'product'  => 'BS_PAGE_PRODUCT',
	);

	/** View template => page. Brand and list pages (new, price drops, search) share the category template. */
	private const BY_TEMPLATE = array(
		'home'     => 'store',
		'cart'     => 'cart',
		'checkout' => 'checkout',
		'account'  => 'account',
		'category' => 'category',
		'brand'    => 'category',
		'listing'  => 'category',
		'product'  => 'product',
	);

	/** Statuses a page may have to be used. */
	private const LIVE = array( 'publish', 'private' );

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 * @param Closure       $status fn( int $id ): string — post status of a page, '' when there is no such page.
	 * @param Closure       $insert fn( array $post ): int — creates a post (wp_insert_post arguments), 0 on failure.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly Closure $status,
		private readonly Closure $insert
	) {}

	/**
	 * Pages stored as WordPress pages.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function wordpress( Configuration $config ): self {
		return new self(
			$config,
			static fn( int $id ): string => 'page' === get_post_type( $id ) ? (string) get_post_status( $id ) : '',
			static function ( array $post ): int {
				$id = wp_insert_post( wp_slash( $post ), true );
				if ( is_wp_error( $id ) ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
					error_log( '[bs-store] wp_insert_post: ' . $id->get_error_message() );
					return 0;
				}
				return (int) $id;
			}
		);
	}

	/**
	 * Default block layout of a page (patterns/store-pages.php, also offered as block patterns).
	 *
	 * @param string $key Page.
	 */
	public static function pattern( string $key ): string {
		static $layouts = null;
		if ( null === $layouts ) {
			$layouts = include dirname( __DIR__, 2 ) . '/patterns/store-pages.php';
		}

		return is_array( $layouts ) ? (string) ( $layouts[ $key ] ?? '' ) : '';
	}

	/**
	 * Titles and statuses of the pages.
	 *
	 * @return array<string,array{title:string,status:string}>
	 */
	public static function definitions(): array {
		return array(
			'store'    => array(
				'title'  => __( 'Store', 'bs-store' ),
				'status' => 'publish',
			),
			'cart'     => array(
				'title'  => __( 'Cart', 'bs-store' ),
				'status' => 'publish',
			),
			'checkout' => array(
				'title'  => __( 'Checkout', 'bs-store' ),
				'status' => 'publish',
			),
			'account'  => array(
				'title'  => __( 'My account', 'bs-store' ),
				'status' => 'publish',
			),
			'category' => array(
				'title'  => __( 'Store – category template', 'bs-store' ),
				'status' => 'private',
			),
			'product'  => array(
				'title'  => __( 'Store – product template', 'bs-store' ),
				'status' => 'private',
			),
		);
	}

	/**
	 * Id of the page that prints a view, 0 to use the view's PHP template.
	 *
	 * @param string $template View template (home, category, product, cart, …).
	 */
	public function page_for( string $template ): int {
		$key = self::BY_TEMPLATE[ $template ] ?? '';

		return '' === $key ? 0 : $this->live( $key );
	}

	/**
	 * Pages in use: page => id.
	 *
	 * @return array<string,int>
	 */
	public function ids(): array {
		$ids = array();
		foreach ( array_keys( self::SETTINGS ) as $key ) {
			$id = $this->live( $key );
			if ( $id > 0 ) {
				$ids[ $key ] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Whether the pages were never made (no page setting saved yet).
	 */
	public function never_created(): bool {
		return null === $this->config->get( self::SETTINGS['store'] );
	}

	/**
	 * Creates every page that is not in use and saves its id. Running it again creates nothing.
	 *
	 * @param Closure $content fn( string $key ): string — block markup of a new page.
	 * @return string[] Pages created.
	 */
	public function create_missing( Closure $content ): array {
		$created = array();
		foreach ( self::definitions() as $key => $page ) {
			if ( $this->live( $key ) > 0 ) {
				continue;
			}
			$id = (int) ( $this->insert )(
				array(
					'post_type'    => 'page',
					'post_status'  => $page['status'],
					'post_title'   => $page['title'],
					'post_content' => $content( $key ),
					// The page's own address redirects to the store, so the theme's sitemap leaves it out.
					'meta_input'   => array( 'bs_seo_robots_index' => 'noindex' ),
				)
			);
			if ( $id <= 0 ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
				error_log( '[bs-store] Creating the store page "' . $key . '" failed.' );
				continue;
			}
			$this->config->set( self::SETTINGS[ $key ], (string) $id );
			$created[] = $key;
		}

		return $created;
	}

	/**
	 * Id of a page when it exists and may be shown, else 0.
	 *
	 * @param string $key Page.
	 */
	private function live( string $key ): int {
		$id = (int) $this->config->get( self::SETTINGS[ $key ], '0' );

		return $id > 0 && in_array( ( $this->status )( $id ), self::LIVE, true ) ? $id : 0;
	}
}
