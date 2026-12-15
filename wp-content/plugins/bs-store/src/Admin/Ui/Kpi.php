<?php
/**
 * Row of key figures above a list or on a view page (thirty bees' KPI bar): icon, title, period, value.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Ui;

/**
 * Styles: assets/css/store-admin.css, block "Key figures".
 */
final class Kpi {

	private const TONES = array( 'blue', 'red', 'violet', 'green' );

	/**
	 * Tiles markup, escaped; '' without tiles.
	 *
	 * @param array<int,array{label:string,value:string,sub?:string,icon?:string,tone?:string}> $tiles Tiles in order; icon is a dashicon name, tone blue | red | violet | green.
	 */
	public static function row( array $tiles ): string {
		if ( array() === $tiles ) {
			return '';
		}
		$html = '<ul class="bs-store-kpis" aria-label="' . esc_attr( __( 'Key figures', 'bs-store' ) ) . '">';
		foreach ( $tiles as $tile ) {
			$tone  = in_array( $tile['tone'] ?? '', self::TONES, true ) ? $tile['tone'] : 'neutral';
			$icon  = (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( $tile['icon'] ?? 'chart-bar' ) );
			$html .= '<li class="bs-store-kpi bs-store-kpi--' . $tone . '">'
				. '<span class="bs-store-kpi__icon dashicons dashicons-' . $icon . '" aria-hidden="true"></span>'
				. '<span class="bs-store-kpi__title">' . esc_html( $tile['label'] ) . '</span>'
				. ( isset( $tile['sub'] ) && '' !== $tile['sub'] ? '<span class="bs-store-kpi__sub">' . esc_html( $tile['sub'] ) . '</span>' : '' )
				. '<strong class="bs-store-kpi__value">' . esc_html( $tile['value'] ) . '</strong>'
				. '</li>';
		}

		return $html . '</ul>';
	}
}
