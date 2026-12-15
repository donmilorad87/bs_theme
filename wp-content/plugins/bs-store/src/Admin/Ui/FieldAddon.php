<?php
/**
 * Unit before or after an input ("€ [12.50]", "[20] %", "[0.5] kg"), joined to it as thirty bees' input groups are.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * The units get ids; the input lists them in aria-describedby (describedby()), so a screen reader reads the unit too.
 * Styles: assets/css/store-admin.css, block "Field addon".
 */
final class FieldAddon {

	/**
	 * The input wrapped with its units; the input unchanged when there is none.
	 *
	 * @param string $input  Input markup, already escaped.
	 * @param string $id     Input id (units get "<id>-prefix" / "<id>-suffix").
	 * @param string $prefix Text before the input.
	 * @param string $suffix Text after the input.
	 */
	public static function wrap( string $input, string $id, string $prefix, string $suffix ): string {
		if ( '' === $prefix && '' === $suffix ) {
			return $input;
		}

		return '<span class="bs-store-addon">'
			. ( '' !== $prefix ? '<span class="bs-store-addon__unit" id="' . esc_attr( $id . '-prefix' ) . '">' . esc_html( $prefix ) . '</span>' : '' )
			. $input
			. ( '' !== $suffix ? '<span class="bs-store-addon__unit" id="' . esc_attr( $id . '-suffix' ) . '">' . esc_html( $suffix ) . '</span>' : '' )
			. '</span>';
	}

	/**
	 * Ids of a field's units, space separated, for aria-describedby.
	 *
	 * @param array<string,mixed> $spec Field spec (prefix, suffix).
	 * @param string              $id   Input id.
	 */
	public static function describedby( array $spec, string $id ): string {
		$ids = array();
		foreach ( array( 'prefix', 'suffix' ) as $side ) {
			if ( '' !== (string) ( $spec[ $side ] ?? '' ) ) {
				$ids[] = $id . '-' . $side;
			}
		}

		return implode( ' ', $ids );
	}
}
