<?php
/**
 * Tags allowed in descriptions (products, categories, brands), obeying BS_ALLOW_HTML_IFRAME.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * As in thirty bees the switch is checked when a description is saved: with it off, frames are taken out on save.
 * Storefront templates print with allowed( true ), so a frame saved while the switch was on keeps working.
 */
final class StoreHtml {

	/** Attributes a frame may carry: no srcdoc, no event handlers, no style. */
	private const IFRAME = array(
		'src'             => true,
		'width'           => true,
		'height'          => true,
		'title'           => true,
		'allow'           => true,
		'allowfullscreen' => true,
		'frameborder'     => true,
		'loading'         => true,
		'referrerpolicy'  => true,
	);

	/**
	 * Allowed tags for wp_kses(): WordPress' post tags, plus iframe when asked.
	 *
	 * @param bool $iframes Allow embedded frames (videos, maps).
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed( bool $iframes ): array {
		$tags = wp_kses_allowed_html( 'post' );
		unset( $tags['iframe'] );

		return $iframes ? $tags + array( 'iframe' => self::IFRAME ) : $tags;
	}

	/**
	 * A description cleaned for saving.
	 *
	 * @param string $html    Typed HTML.
	 * @param bool   $iframes BS_ALLOW_HTML_IFRAME.
	 */
	public static function clean( string $html, bool $iframes ): string {
		return wp_kses( $html, self::allowed( $iframes ) );
	}
}
