<?php
/**
 * Footer singleton.
 *
 * Provides data-preparation for the footer template.
 *
 * @package BS_Custom
 */

namespace BSCustom\Template;

class Footer {

	/** @var Footer|null Singleton instance. */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		assert( true === true, 'instance() called' );

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		assert( self::$instance instanceof self, 'Instance must be Footer' );

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {}

	/**
	 * Gather all data needed by the footer template.
	 *
	 * @return array{footer_columns: int, has_footer_widgets: bool, footer_copyright: string, current_language: string, languages_enabled: bool, default_language: string}
	 */
	public function get_footer_data() {
		$footer_columns = absint( get_theme_mod( 'bs_footer_columns', 3 ) );

		if ( $footer_columns < 2 ) {
			$footer_columns = 2;
		}
		if ( $footer_columns > 5 ) {
			$footer_columns = 5;
		}

		$current_language  = function_exists( 'bs_get_current_language' ) ? bs_get_current_language() : 'en';
		$languages_enabled = function_exists( 'bs_languages_enabled' ) ? bs_languages_enabled() : true;
		$default_language  = $current_language;
		if ( function_exists( 'bs_get_language_manager' ) ) {
			$mgr     = bs_get_language_manager();
			$default = $mgr->get_default();
			if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
				$default_language = (string) $default['iso2'];
			}
		}

		$has_footer_widgets = false;
		$max_columns        = 5;

		for ( $i = 1; $i <= $max_columns; $i++ ) {
			if ( $i > $footer_columns ) {
				continue;
			}
			$sidebar_id = $languages_enabled
				? 'footer-column-' . $i . '-' . $current_language
				: 'footer-column-' . $i;

			if ( is_active_sidebar( $sidebar_id ) ) {
				$has_footer_widgets = true;
				break;
			}

            if ( $languages_enabled ) {
                $fallback_id = 'footer-column-' . $i . '-' . $default_language;
                if ( $fallback_id !== $sidebar_id && is_active_sidebar( $fallback_id ) ) {
                    $has_footer_widgets = true;
                    break;
                }
			}
		}

		$copyright_raw = get_theme_mod(
			'bs_footer_copyright',
			'© {year} Blazing Sun'
		);
		$footer_copyright = str_replace( '{year}', date_i18n( 'Y' ), $copyright_raw );

		assert( is_int( $footer_columns ), 'footer_columns must be an int' );
		assert( is_bool( $has_footer_widgets ), 'has_footer_widgets must be a bool' );

		return array(
			'footer_columns'     => $footer_columns,
			'has_footer_widgets' => $has_footer_widgets,
			'footer_copyright'   => $footer_copyright,
			'current_language'   => $current_language,
			'languages_enabled'  => $languages_enabled,
			'default_language'   => $default_language,
		);
	}
}
