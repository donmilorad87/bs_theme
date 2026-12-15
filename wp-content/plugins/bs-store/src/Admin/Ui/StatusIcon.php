<?php
/**
 * Yes / no cell of a list, as thirty bees shows it: a green check or a red cross, a link when a click switches it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * Styles: assets/css/store-admin.css, block "Status icon".
 */
final class StatusIcon {

	private const CHECK = '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	private const CROSS = '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>';

	/**
	 * Icon markup, escaped.
	 *
	 * @param bool   $on  Current state.
	 * @param string $url Address that switches it; '' for a read-only cell.
	 */
	public static function html( bool $on, string $url = '' ): string {
		$class = 'bs-store-status-icon bs-store-status-icon--' . ( $on ? 'on' : 'off' );
		$icon  = $on ? self::CHECK : self::CROSS;
		if ( '' === $url ) {
			return '<span class="' . $class . '" role="img" aria-label="' . esc_attr( $on ? __( 'Yes', 'bs-store' ) : __( 'No', 'bs-store' ) ) . '">' . $icon . '</span>';
		}
		$label = $on ? __( 'Yes — click to switch off', 'bs-store' ) : __( 'No — click to switch on', 'bs-store' );

		return '<a class="' . $class . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . $icon . '</a>';
	}
}
