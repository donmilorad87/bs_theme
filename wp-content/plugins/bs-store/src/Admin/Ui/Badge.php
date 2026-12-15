<?php
/**
 * Count badge of a card heading ("Countries 244") and coloured status label (order and return statuses), as thirty
 * bees draws them, in the Blazing Sun look.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * Styles: assets/css/store-admin.css, blocks "Count badge" and "Status label".
 */
final class Badge {

	/**
	 * Grey pill with a number.
	 *
	 * @param int $count Number shown.
	 */
	public static function count( int $count ): string {
		return '<span class="bs-store-count">' . esc_html( (string) $count ) . '</span>';
	}

	/**
	 * Label in the status' own colour; the text is black or white, whichever reads better on it.
	 * A colour that is not #rgb / #rrggbb gives a neutral label (the value never reaches the style attribute).
	 *
	 * @param string $label Status name.
	 * @param string $hex   Status colour.
	 */
	public static function status( string $label, string $hex ): string {
		$hex = self::normalise( $hex );
		if ( '' === $hex ) {
			return '<span class="bs-store-status bs-store-status--plain">' . esc_html( $label ) . '</span>';
		}

		// The colour is data (set per status by the shop owner), so it travels as a custom property.
		return '<span class="bs-store-status" style="--bs-store-status-bg:' . esc_attr( $hex ) . ';--bs-store-status-fg:' . esc_attr( self::text_color( $hex ) ) . '">'
			. esc_html( $label ) . '</span>';
	}

	/**
	 * Black or white: the one with the higher WCAG contrast ratio against the background.
	 *
	 * @param string $hex Background colour, #rgb or #rrggbb.
	 */
	public static function text_color( string $hex ): string {
		$hex = self::normalise( $hex );
		if ( '' === $hex ) {
			return '#000000';
		}
		$luminance = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $index => $weight ) {
			$channel    = hexdec( substr( $hex, 1 + 2 * $index, 2 ) ) / 255;
			$linear     = $channel <= 0.03928 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
			$luminance += $weight * $linear;
		}
		$on_black = ( $luminance + 0.05 ) / 0.05;
		$on_white = 1.05 / ( $luminance + 0.05 );

		return $on_black >= $on_white ? '#000000' : '#ffffff';
	}

	/**
	 * #rrggbb in lower case, or '' when the value is not a hex colour.
	 *
	 * @param string $hex Colour as stored.
	 */
	private static function normalise( string $hex ): string {
		$hex = strtolower( trim( $hex ) );
		if ( 1 === preg_match( '/^#[0-9a-f]{3}$/', $hex ) ) {
			return '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
		}

		return 1 === preg_match( '/^#[0-9a-f]{6}$/', $hex ) ? $hex : '';
	}
}
