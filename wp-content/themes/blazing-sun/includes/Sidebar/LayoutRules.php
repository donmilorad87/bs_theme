<?php
/**
 * LayoutRules — which sidebars a page shows. Pure decisions, no WordPress
 * calls, so every combination is covered by tests:
 *
 * - A side set to "Show" on the page always shows; "Hide" never does.
 * - Otherwise ("Inherit") it shows when it is switched on globally and the
 *   page type is ticked for it, unless the page is "Full width".
 * - The global content is the newest published sidebar entry for the side in
 *   the visitor's language, else in the default language, else one marked
 *   "all languages".
 *
 * @package BlazingSun\Sidebar
 */

declare(strict_types=1);

namespace BlazingSun\Sidebar;

final class LayoutRules {

	public const SIDES = array( 'left', 'right' );

	/** Page types a global sidebar can be switched on for. 'none' (checkout, cart, "no asides" templates) is never inherited. */
	public const TYPES = array( 'page', 'post', 'archive', 'search', '404', 'shop' );

	public const MIN_WIDTH = 240;
	public const MAX_WIDTH = 360;

	/** Page templates whose pages get no sidebar unless the page says "Show". */
	public const TEMPLATES_WITHOUT_SIDEBARS = array( 'site-wide', 'site-blank', 'shop-cart', 'shop-checkout', 'shop-order-confirmation', 'shop-account' );

	/**
	 * @param array{enabled:bool,types:string[]} $side       Global settings of the side.
	 * @param string                             $page_type  One of TYPES or 'none'.
	 * @param string                             $override   Page setting: '' (inherit), 'show' or 'hide'.
	 * @param bool                               $full_width Page is set to full width.
	 */
	public static function visible( array $side, string $page_type, string $override, bool $full_width ): bool {
		if ( 'show' === $override || 'hide' === $override ) {
			return 'show' === $override;
		}

		return ! $full_width && $side['enabled'] && in_array( $page_type, $side['types'], true );
	}

	/**
	 * Page type of the current request, from the conditions the caller looked up.
	 *
	 * @param array<string,mixed> $conditions Keys: store_path, store_private, not_found, search, shop, page, template, singular, archive.
	 */
	public static function page_type( array $conditions ): string {
		if ( '' !== (string) ( $conditions['store_path'] ?? '' ) ) {
			// The store keeps its private pages (cart, checkout, account) out of the page cache; those get no sidebars.
			return empty( $conditions['store_private'] ) ? 'shop' : 'none';
		}

		$checks = array(
			'not_found' => '404',
			'search'    => 'search',
			'shop'      => 'shop',
			'page'      => 'page',
			'singular'  => 'post',
			'archive'   => 'archive',
		);
		foreach ( $checks as $key => $type ) {
			if ( ! empty( $conditions[ $key ] ) ) {
				$template = (string) ( $conditions['template'] ?? '' );
				return 'page' === $type && in_array( $template, self::TEMPLATES_WITHOUT_SIDEBARS, true ) ? 'none' : $type;
			}
		}

		return 'none';
	}

	/**
	 * Id of the global sidebar entry to show, or 0.
	 *
	 * @param array<int,array{id:int,language:string}> $candidates Published entries of one side, newest first.
	 * @param string                                   $language   Visitor's language.
	 * @param string                                   $fallback   Site's default language.
	 */
	public static function pick_global( array $candidates, string $language, string $fallback ): int {
		foreach ( array( $language, $fallback, '' ) as $wanted ) {
			foreach ( $candidates as $candidate ) {
				if ( $candidate['language'] === $wanted ) {
					return $candidate['id'];
				}
			}
		}

		return 0;
	}

	public static function clamp_width( int $width ): int {
		return max( self::MIN_WIDTH, min( self::MAX_WIDTH, $width ) );
	}

	/**
	 * New page settings from the old on/off ones. The old "Full width" was on by default and
	 * changed nothing visible, so it is not carried over.
	 *
	 * @param array<string,string> $old         Old meta: bs_sidebar_left, bs_sidebar_right, bs_page_full_width.
	 * @param string[]             $own_content Sides the page has a "BS Sidebar Content" block for.
	 * @return array<string,string>
	 */
	public static function from_legacy( array $old, array $own_content ): array {
		$on = array();
		foreach ( self::SIDES as $side ) {
			$on[ $side ] = in_array( $old[ 'bs_sidebar_' . $side ] ?? '', array( 'on', 'global', 'custom' ), true );
		}

		return array(
			'bs_layout_left'          => $on['left'] ? 'show' : '',
			'bs_layout_right'         => $on['right'] ? 'show' : '',
			'bs_layout_left_content'  => $on['left'] && in_array( 'left', $own_content, true ) ? 'page' : '',
			'bs_layout_right_content' => $on['right'] && in_array( 'right', $own_content, true ) ? 'page' : '',
			'bs_layout_full_width'    => '',
		);
	}

	/**
	 * Old page settings from the new ones (to roll the migration back).
	 *
	 * @param array<string,string> $layout New meta.
	 * @return array<string,string>
	 */
	public static function to_legacy( array $layout ): array {
		return array(
			'bs_sidebar_left'    => 'show' === ( $layout['bs_layout_left'] ?? '' ) ? 'on' : 'off',
			'bs_sidebar_right'   => 'show' === ( $layout['bs_layout_right'] ?? '' ) ? 'on' : 'off',
			'bs_page_full_width' => 'on' === ( $layout['bs_layout_full_width'] ?? '' ) ? 'on' : 'off',
		);
	}
}
