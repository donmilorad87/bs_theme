<?php
/**
 * Breadcrumbs
 *
 * Enhanced breadcrumb class with microdata HTML, configurable separator,
 * and home label. Reuses logic from TemplateFunctions::get_breadcrumb_items().
 *
 * @package BlazingSun
 */

namespace BlazingSun\Seo;

class Breadcrumbs {

	/** @var Breadcrumbs|null Singleton instance. */
	private static $instance = null;

	/** @var array|null Cached breadcrumb items for the current request. */
	private $items_cache = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Build breadcrumb trail as structured data.
	 *
	 * Returns an ordered array of breadcrumb items. Each item is an
	 * associative array with 'label' (string) and optional 'url' (string).
	 *
	 * @return array[] List of breadcrumb items, empty on front page.
	 */
	public function get_items() {
		assert( function_exists( 'home_url' ), 'WordPress must be loaded' );
		assert( function_exists( 'is_front_page' ), 'is_front_page must exist' );

		if ( null !== $this->items_cache ) {
			return $this->items_cache;
		}

		if ( is_front_page() ) {
			$this->items_cache = array();
			return array();
		}

		/* Check per-page breadcrumb hide toggle */
		if ( is_singular() ) {
			$post_id = (int) get_the_ID();
			$hide    = SeoMetaHelper::get( $post_id, 'breadcrumb_hide' );

			if ( 'on' === $hide || '1' === $hide ) {
				$this->items_cache = array();
				return array();
			}
		}

		$max_depth    = 10;
		$items        = array();
		$home_label   = get_option( 'bs_seo_global_breadcrumb_home_label', '' );
		$home_url     = home_url( '/' );
		$home_page_id = (int) get_option( 'page_on_front' );

		if ( function_exists( 'bs_languages_enabled' ) && bs_languages_enabled() && function_exists( 'bs_get_current_language' ) ) {
			$current_iso = bs_get_current_language();
			if ( function_exists( 'bs_get_language_manager' ) ) {
				$mgr     = bs_get_language_manager();
				$default = $mgr->get_default();
				$def_iso = ( null !== $default && ! empty( $default['iso2'] ) ) ? $default['iso2'] : '';

				if ( '' !== $current_iso && '' !== $def_iso && $current_iso !== $def_iso ) {
					$home_url  = function_exists( 'bs_get_language_home_url' ) ? bs_get_language_home_url() : home_url( '/' . $current_iso . '/' );
					$lang_home = get_page_by_path( $current_iso, OBJECT, 'page' );
					if ( $lang_home instanceof \WP_Post ) {
						$home_page_id = (int) $lang_home->ID;
					}
				}
			}
		}

		if ( '' === $home_label ) {
			$home_label = __( 'Home', 'blazing-sun' );
		}

		if ( is_page() && $home_page_id > 0 && (int) get_the_ID() === $home_page_id ) {
			$this->items_cache = array();
			return array();
		}

		$items[] = array(
			'label' => $home_label,
			'url'   => $home_url,
		);

		if ( is_page() ) {
			$ancestors = get_post_ancestors( get_the_ID() );

			if ( ! empty( $ancestors ) ) {
				$ancestors = array_reverse( $ancestors );
				$depth     = 0;

				foreach ( $ancestors as $ancestor_id ) {
					if ( $depth >= $max_depth ) {
						break;
					}

					if ( $home_page_id && (int) $ancestor_id === $home_page_id ) {
						continue;
					}

					$items[] = array(
						'label' => get_the_title( $ancestor_id ),
						'url'   => get_permalink( $ancestor_id ),
					);
					++$depth;
				}
			}

			$items[] = array( 'label' => get_the_title() );

		} elseif ( is_single() ) {
			$categories = get_the_category();
			if ( ! empty( $categories ) ) {
				$items[] = array(
					'label' => $categories[0]->name,
					'url'   => get_category_link( $categories[0]->term_id ),
				);
			}

			$items[] = array( 'label' => get_the_title() );

		} elseif ( is_category() ) {
			$items[] = array( 'label' => single_cat_title( '', false ) );

		} elseif ( is_search() ) {
			$items[] = array( 'label' => __( 'Search Results', 'blazing-sun' ) );

		} elseif ( is_404() ) {
			$items[] = array( 'label' => __( 'Page Not Found', 'blazing-sun' ) );

		} elseif ( is_archive() ) {
			$items[] = array( 'label' => get_the_archive_title() );
		}

		/**
		 * Lets a page that is not a post or archive (e.g. a BS Store page) give its trail.
		 *
		 * @param array[] $items Items: 'label' and, except for the current page, 'url'.
		 */
		$items = (array) apply_filters( 'bs_breadcrumb_items', $items );

		assert( is_array( $items ), 'Breadcrumb items must be an array' );

		$this->items_cache = $items;

		return $items;
	}

	/**
	 * Render breadcrumbs HTML (no schema microdata).
	 *
	 * @return void
	 */
	public function render() {
		$items     = $this->get_items();
		$count     = count( $items );
		$max_items = 20;
		$separator = get_option( 'bs_seo_global_breadcrumb_separator', '' );

		if ( '' === $separator ) {
			$separator = '/';
		}

		if ( 0 === $count ) {
			return;
		}

		assert( is_array( $items ), 'Breadcrumb items must be an array' );
		assert( $count <= $max_items, 'Breadcrumb depth exceeds safe limit' );

		for ( $i = 0; $i < $count && $i < $max_items; $i++ ) {
			if ( $i > 0 ) {
				echo '<span class="breadcrumb-separator">' . esc_html( $separator ) . '</span>';
			}

			if ( isset( $items[ $i ]['url'] ) ) {
				echo '<a href="' . esc_url( $items[ $i ]['url'] ) . '">' . esc_html( $items[ $i ]['label'] ) . '</a>';
			} else {
				echo '<span class="breadcrumb-current">' . esc_html( $items[ $i ]['label'] ) . '</span>';
			}
		}
	}

	/**
	 * Reset the cached items (useful for testing).
	 *
	 * @return void
	 */
	public function reset() {
		$this->items_cache = null;
	}
}
