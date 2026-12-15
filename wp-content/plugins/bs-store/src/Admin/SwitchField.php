<?php
/**
 * The yes / no switch of every store screen, as thirty bees shows it: a grey pill reading YES | NO with a coloured
 * block under the chosen side. It is one real checkbox (posts "1" when on, nothing when off), so every save handler
 * reads it exactly as before, and keyboard (Space) and screen readers treat it as a checkbox with its label.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

/**
 * Builds the switch markup; styles in assets/css/store-admin.css (.bs-store-switch).
 */
final class SwitchField {

	/**
	 * Switch markup, escaped.
	 *
	 * @param string               $id          Input id (the row's <label for> points at it).
	 * @param string               $name        Field name.
	 * @param bool                 $on          Whether it is on.
	 * @param string               $describedby Id of the help text, '' for none.
	 * @param array<string,string> $attrs       Extra input attributes (e.g. data-bs-*).
	 */
	public static function html( string $id, string $name, bool $on, string $describedby = '', array $attrs = array() ): string {
		$extra = '';
		foreach ( $attrs as $key => $value ) {
			$key = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $key ) );
			if ( '' !== $key ) {
				$extra .= ' ' . $key . '="' . esc_attr( (string) $value ) . '"';
			}
		}

		return '<span class="bs-store-switch">'
			. '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"'
			. ( $on ? ' checked="checked"' : '' )
			. ( '' !== $describedby ? ' aria-describedby="' . esc_attr( $describedby ) . '"' : '' )
			. $extra . '>'
			. '<span class="bs-store-switch__yes" aria-hidden="true">' . esc_html( __( 'Yes', 'bs-store' ) ) . '</span>'
			. '<span class="bs-store-switch__no" aria-hidden="true">' . esc_html( __( 'No', 'bs-store' ) ) . '</span>'
			. '<span class="bs-store-switch__slider" aria-hidden="true"></span>'
			. '</span>';
	}
}
