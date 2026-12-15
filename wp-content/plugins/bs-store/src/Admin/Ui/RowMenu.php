<?php
/**
 * Actions at the end of a list row, as thirty bees groups them: a visible "Edit" button joined to a ▾ menu with the
 * other actions (Delete, View, …). The menu is a native <details>: no script, works with the keyboard.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * Styles: assets/css/store-admin.css, block "Row actions".
 */
final class RowMenu {

	/**
	 * Markup.
	 *
	 * @param string               $edit_url Address of the edit form.
	 * @param array<string,string> $more     Other actions: key => link markup, already escaped by whoever built it.
	 * @param string               $name     Name of the row, for screen readers ("Edit Candle").
	 */
	public static function html( string $edit_url, array $more, string $name ): string {
		$html = '<div class="bs-store-rowmenu">'
			. '<a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html( __( 'Edit', 'bs-store' ) )
			. '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></a>';
		if ( array() !== $more ) {
			/* translators: %s: name of the row (product, country, …). */
			$label = sprintf( __( 'More actions for %s', 'bs-store' ), $name );
			$html .= '<details class="bs-store-rowmenu__more">'
				. '<summary class="button button-small" title="' . esc_attr( $label ) . '"><span class="screen-reader-text">' . esc_html( $label ) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>'
				. '<ul>';
			foreach ( $more as $link ) {
				$html .= '<li>' . $link . '</li>';
			}
			$html .= '</ul></details>';
		}

		return $html . '</div>';
	}
}
