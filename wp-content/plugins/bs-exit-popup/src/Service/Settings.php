<?php
/**
 * Plugin settings (Blazing Sun Theme → Add-ons → BS Exit Popup → Settings).
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

namespace BlazingSun\ExitPopup\Service;

/**
 * Reads and cleans the `bs_exit_popup_settings` option: the default popup,
 * where popups show, how soon and how often.
 */
final class Settings {

	public const OPTION = 'bs_exit_popup_settings';

	/**
	 * Post meta: the popup chosen for that page (a popup ID, or PopupService::NONE); absent = the default popup.
	 */
	public const META_POPUP = '_bs_exit_popup';

	private const DEFAULT_POST_TYPES = array( 'post', 'page' );
	private const MAX_DELAY_SECONDS  = 60;
	private const MAX_REPEAT_DAYS    = 365;

	/**
	 * Current settings with defaults filled in.
	 *
	 * @return array{default_popup:int,post_types:list<string>,delay_seconds:int,repeat_days:int}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Sanitize callback of the settings form.
	 *
	 * @param mixed $input Submitted or stored values.
	 * @return array{default_popup:int,post_types:list<string>,delay_seconds:int,repeat_days:int}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$types = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : self::DEFAULT_POST_TYPES;

		return array(
			// 0 = no default popup.
			'default_popup' => self::number( $input, 'default_popup', 0, PHP_INT_MAX ),
			'post_types'    => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) ) ) ),
			// Seconds a visitor must be on the page before the popup may show.
			'delay_seconds' => self::number( $input, 'delay_seconds', 2, self::MAX_DELAY_SECONDS ),
			// Days until a visitor who saw a popup sees one again; 0 = once per browser session.
			'repeat_days'   => self::number( $input, 'repeat_days', 1, self::MAX_REPEAT_DAYS ),
		);
	}

	/**
	 * A whole number from the input, never negative and never above $max.
	 *
	 * @param array<mixed> $input    Raw values.
	 * @param string       $key      Field.
	 * @param int          $fallback Value when the field is missing.
	 * @param int          $max      Highest allowed value.
	 */
	private static function number( array $input, string $key, int $fallback, int $max ): int {
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
			return $fallback;
		}

		return min( $max, absint( $input[ $key ] ) );
	}
}
