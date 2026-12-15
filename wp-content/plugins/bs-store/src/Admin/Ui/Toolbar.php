<?php
/**
 * Buttons of a page header (thirty bees' toolbar: "Add new", "Export", "Duplicate", "Delete", …): an icon and a label.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * Styles: assets/css/store-admin.css, block "Page toolbar".
 */
final class Toolbar {

	/**
	 * Link styled as a button, escaped.
	 *
	 * @param string               $label   Visible text.
	 * @param string               $url     Target address.
	 * @param string               $icon    Dashicon name without the "dashicons-" prefix; '' for none.
	 * @param bool                 $primary The page's main action (orange).
	 * @param array<string,string> $attrs   Extra attributes (data-bs-*, target).
	 */
	public static function button( string $label, string $url, string $icon = '', bool $primary = false, array $attrs = array() ): string {
		$icon  = (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( $icon ) );
		$extra = '';
		foreach ( $attrs as $key => $value ) {
			$key = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $key ) );
			if ( '' !== $key ) {
				$extra .= ' ' . $key . '="' . esc_attr( (string) $value ) . '"';
			}
		}

		return '<a class="button' . ( $primary ? ' button-primary' : '' ) . ' bs-store-tool" href="' . esc_url( $url ) . '"' . $extra . '>'
			. ( '' !== $icon ? '<span class="dashicons dashicons-' . $icon . '" aria-hidden="true"></span>' : '' )
			. esc_html( $label ) . '</a>';
	}
}
