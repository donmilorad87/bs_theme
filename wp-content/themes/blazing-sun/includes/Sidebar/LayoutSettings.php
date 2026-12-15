<?php
/**
 * LayoutSettings — the global sidebar settings (Customizer → Sidebars):
 * per side on/off, the page types it shows on and its width; sticky for both.
 *
 * The defaults keep the site as it was before the setting existed: the right
 * sidebar on posts and the blog (latest posts and categories until it gets
 * content of its own), the left one on shop pages.
 *
 * @package BlazingSun\Sidebar
 */

declare(strict_types=1);

namespace BlazingSun\Sidebar;

final class LayoutSettings {

	public const DEFAULT_WIDTH = 280;

	private const DEFAULT_TYPES = array(
		'left'  => array( 'shop' ),
		'right' => array( 'post', 'archive' ),
	);

	/** Theme mod holding one setting of a side, e.g. bs_sidebar_left_width. */
	public static function mod( string $side, string $name ): string {
		return 'bs_sidebar_' . $side . '_' . $name;
	}

	public static function default_on( string $side, string $type ): bool {
		return in_array( $type, self::DEFAULT_TYPES[ $side ] ?? array(), true );
	}

	/**
	 * @return array{enabled:bool,types:string[],width:int}
	 */
	public static function side( string $side ): array {
		$types = array();
		foreach ( LayoutRules::TYPES as $type ) {
			if ( ! empty( get_theme_mod( self::mod( $side, 'on_' . $type ), self::default_on( $side, $type ) ) ) ) {
				$types[] = $type;
			}
		}

		return array(
			'enabled' => ! empty( get_theme_mod( self::mod( $side, 'enabled' ), true ) ),
			'types'   => $types,
			'width'   => LayoutRules::clamp_width( (int) get_theme_mod( self::mod( $side, 'width' ), self::DEFAULT_WIDTH ) ),
		);
	}

	public static function sticky(): bool {
		return ! empty( get_theme_mod( 'bs_sidebar_sticky', false ) );
	}
}
