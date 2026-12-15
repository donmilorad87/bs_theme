<?php
/**
 * Popup — markup for the shared popup (assets/frontend/vite/src/js/popup.ts).
 *
 * Every popup in the theme is rendered here so they all get the same
 * dialog, heading bar, close button and mobile swipe bar.
 *
 * @package BlazingSun\Template
 */

declare(strict_types=1);

namespace BlazingSun\Template;

final class Popup {

	public const POSITIONS = array( 'center', 'top-left', 'top-right', 'bottom-left', 'bottom-right' );

	/**
	 * Build one popup.
	 *
	 * `center` is a modal (blurred backdrop, page scroll blocked); a corner
	 * position has no backdrop and leaves the page scrollable.
	 *
	 * A locked popup (GDPR and the like) has no X and no swipe bar and ignores
	 * Esc and the backdrop: its content must carry its own
	 * `<button data-bs-popup-close>`.
	 *
	 * @param array{id: string, title: string, content: string, position?: string, locked?: bool, auto?: bool, button?: string} $args
	 *        `content` is HTML the caller has already escaped; `button` is the
	 *        label of an opener button printed before the dialog ('' = none).
	 * @return string HTML, or '' when `id` is empty.
	 */
	public static function render( array $args ): string {
		$id = sanitize_html_class( (string) ( $args['id'] ?? '' ) );
		if ( '' === $id ) {
			return '';
		}
		$position = (string) ( $args['position'] ?? 'center' );
		if ( ! in_array( $position, self::POSITIONS, true ) ) {
			$position = 'center';
		}
		$locked = ! empty( $args['locked'] );
		$button = (string) ( $args['button'] ?? '' );

		$html = '';
		if ( '' !== $button ) {
			$html .= '<button type="button" class="bs-pop-open wp-element-button" data-bs-popup-open="' . esc_attr( $id ) . '" aria-haspopup="dialog">'
				. esc_html( $button ) . '</button>';
		}

		$html .= '<dialog id="' . esc_attr( $id ) . '" class="bs-pop" data-bs-popup="' . esc_attr( $position ) . '"'
			. ' aria-labelledby="' . esc_attr( $id ) . '-t"'
			. ( $locked ? ' data-bs-popup-locked' : '' )
			. ( ! empty( $args['auto'] ) ? ' data-bs-popup-auto' : '' ) . '>';
		if ( ! $locked ) {
			$html .= '<div class="bs-pop-bar" data-bs-popup-drag aria-hidden="true"></div>';
		}
		$html .= '<header class="bs-pop-hd"><h2 id="' . esc_attr( $id ) . '-t" class="bs-pop-t">'
			. esc_html( (string) ( $args['title'] ?? '' ) ) . '</h2>';
		if ( ! $locked ) {
			$html .= '<button type="button" class="bs-pop-x" data-bs-popup-close aria-label="'
				. esc_attr__( 'Close', 'blazing-sun' ) . '">&times;</button>';
		}
		$html .= '</header><div class="bs-pop-bd">' . (string) ( $args['content'] ?? '' ) . '</div></dialog>';

		return $html;
	}
}
