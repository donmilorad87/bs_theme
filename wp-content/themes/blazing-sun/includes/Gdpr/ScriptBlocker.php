<?php
/**
 * ScriptBlocker — holds scripts and iframes back until the visitor allows
 * them. A held-back script becomes `type="text/plain" data-bs-consent="key"`
 * and an iframe loses its src (kept in data-bs-src); cookie-consent.ts
 * switches them on once the key is allowed.
 *
 * What is held back: anything whose URL contains a fragment listed on a
 * sub-option, and (when "block other domains" is on) every script and
 * iframe that does not come from this site.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class ScriptBlocker {

	/** The consent key a URL needs, or '' when it may load straight away. */
	public function key_for( string $url ): string {
		foreach ( GdprSettings::block_rules() as $fragment => $key ) {
			if ( str_contains( $url, (string) $fragment ) ) {
				return $key;
			}
		}
		if ( ! GdprSettings::get()['block_external'] ) {
			return '';
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$own  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host || $host === $own || str_ends_with( $host, '.' . $own ) ) {
			return '';
		}

		return GdprSettings::external_key();
	}

	/**
	 * Filter for script_loader_tag: enqueued scripts.
	 */
	public function script_tag( mixed $tag, mixed $handle = '', mixed $src = '' ): mixed {
		if ( ! is_string( $tag ) || ! is_string( $src ) || is_admin() || ! GdprSettings::enabled() ) {
			return $tag;
		}
		$key = $this->key_for( $src );
		if ( '' === $key ) {
			return $tag;
		}

		// Only the tag that loads the file; inline "before" / "after" scripts in $tag stay as they are.
		return (string) preg_replace_callback(
			'/<script\b[^>]*\ssrc=[^>]*>/i',
			static function ( array $found ) use ( $key ): string {
				$is_module = 1 === preg_match( '/\stype=["\']module["\']/i', $found[0] );
				$opening   = (string) preg_replace( '/\stype=["\'][^"\']*["\']/i', '', $found[0], 1 );
				$marker    = ' type="text/plain" data-bs-consent="' . esc_attr( $key ) . '"' . ( $is_module ? ' data-bs-type="module"' : '' );

				return '<script' . $marker . substr( $opening, strlen( '<script' ) );
			},
			$tag,
			1
		);
	}

	/**
	 * Filter for post and widget content: embedded iframes (YouTube, maps, …).
	 */
	public function iframes( mixed $html ): mixed {
		if ( ! is_string( $html ) || ! str_contains( $html, '<iframe' ) || is_admin() || ! GdprSettings::enabled() ) {
			return $html;
		}

		// shortcut: regex, not an HTML parser, so an iframe written with an unquoted src is not held back; switch to WP_HTML_Tag_Processor if that shows up.
		return (string) preg_replace_callback(
			'/<iframe\b[^>]*>/i',
			function ( array $found ): string {
				if ( 1 !== preg_match( '/\ssrc=(["\'])(.*?)\1/i', $found[0], $src ) ) {
					return $found[0];
				}
				$key = $this->key_for( html_entity_decode( $src[2], ENT_QUOTES ) );

				return '' === $key ? $found[0] : (string) preg_replace( '/\ssrc=/i', ' data-bs-consent="' . esc_attr( $key ) . '" data-bs-src=', $found[0], 1 );
			},
			$html
		);
	}
}
