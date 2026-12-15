<?php
/**
 * What an empty list or box shows: an icon, one sentence, and the action that fills it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * Styles: assets/css/store-admin.css, block "Empty state".
 */
final class EmptyState {

	/**
	 * Markup, escaped.
	 *
	 * @param string $text   Sentence.
	 * @param string $button Button markup, already escaped (Toolbar::button()); '' for none.
	 */
	public static function html( string $text, string $button = '' ): string {
		return '<div class="bs-store-empty">'
			. '<span class="bs-store-empty__icon dashicons dashicons-archive" aria-hidden="true"></span>'
			. '<p class="bs-store-empty__text">' . esc_html( $text ) . '</p>'
			. $button
			. '</div>';
	}
}
