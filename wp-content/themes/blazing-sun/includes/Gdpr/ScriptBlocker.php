<?php
/**
 * ScriptBlocker — holds back, on the final HTML of a page (DOM-based, so
 * hard-coded tags in templates, widgets and plugins are covered too),
 * everything that would contact a third party before the visitor allows it:
 *
 *   <script src>          → type="text/plain" data-bs-consent="key"
 *   <iframe|video|audio|embed|source src> → data-bs-src + data-bs-consent (iframes get a placeholder button)
 *   <img|source srcset>   → data-bs-srcset;  <object data> → data-bs-data
 *   <img> tracking pixel  → data-bs-src (≤ 2×2 px from another site, or a listed URL)
 *   <link> styles / fonts / preconnect with a listed URL → data-bs-src
 *
 * "Listed" means the URL contains a fragment from a sub-option's "hold
 * back" field (its key is then the sub-option); with "hold back other
 * domains" on, any other-site script, iframe, player, embed or object
 * waits for the third-party category (sources inside <picture> are
 * images: only listed ones). cookie-consent.ts switches allowed ones on.
 *
 * "Other site" is decided the way a browser reads the URL, not as
 * parse_url does (see host_of()). When blocking fails, the page fails
 * closed: other-site scripts and iframes are neutralised (see neutralise()).
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class ScriptBlocker {

	private const MAX_PIXEL = 2;

	/** Every element that can load something from another site. */
	private const SELECTOR = 'script[src], iframe[src], img[src], img[srcset], link[href], video[src], audio[src], embed[src], object[data], source[src], source[srcset]';

	/** URL attributes held back per tag; others use src. srcset first, so restoring it never fetches the fallback first. */
	private const URL_ATTRIBUTES = array(
		'link'   => array( 'href' ),
		'object' => array( 'data' ),
		'img'    => array( 'srcset', 'src' ),
		'source' => array( 'srcset', 'src' ),
	);

	/** Schemes for which browsers read `scheme:host` with any number of (back)slashes. */
	private const SPECIAL_SCHEME = '#^(?:https?|wss?|ftp):#i';

	/**
	 * The key a listed URL needs: a sub-option id, '' for a Necessary
	 * sub-option (always allowed), null when no sub-option lists it.
	 */
	public function listed_key( string $url ): ?string {
		foreach ( GdprSettings::block_rules() as $fragment => $key ) {
			if ( str_contains( $url, (string) $fragment ) ) {
				return $key;
			}
		}

		return null;
	}

	/** The consent key a script or iframe URL needs, or '' when it may load straight away. */
	public function key_for( string $url ): string {
		return $this->key_for_urls( array( $url ) );
	}

	/**
	 * @param array<int,string> $urls Every URL one element loads.
	 */
	private function key_for_urls( array $urls ): string {
		$listed = $this->listed_in( $urls );
		if ( null !== $listed ) {
			return $listed;
		}

		return GdprSettings::get()['block_external'] && $this->any_external( $urls ) ? GdprSettings::external_key() : '';
	}

	/**
	 * @param array<int,string> $urls URLs to look up.
	 */
	private function listed_in( array $urls ): ?string {
		foreach ( $urls as $url ) {
			$key = $this->listed_key( $url );
			if ( null !== $key ) {
				return $key;
			}
		}

		return null;
	}

	/**
	 * @param array<int,string> $urls URLs to check.
	 */
	private function any_external( array $urls ): bool {
		foreach ( $urls as $url ) {
			if ( $this->is_external( $url ) ) {
				return true;
			}
		}

		return false;
	}

	private function is_external( string $url ): bool {
		$host = self::host_of( $url );
		$own  = self::host_of( home_url( '/' ) );

		return '' !== $host && $host !== $own && ! str_ends_with( $host, '.' . $own );
	}

	/**
	 * The host a browser would load $url from, '' for same-origin and
	 * non-network URLs. Read as the WHATWG URL parser does, not as
	 * parse_url: tab/CR/LF removed, "\" is "/", http(s) takes any number
	 * of slashes ("https:\\evil.com"), the host follows the last "@".
	 */
	private static function host_of( string $url ): string {
		$url = str_replace( array( '\\', "\t", "\n", "\r" ), array( '/', '', '', '' ), trim( $url, "\x00..\x20" ) );
		if ( 1 === preg_match( self::SPECIAL_SCHEME, $url, $scheme ) ) {
			$rest = substr( $url, strlen( $scheme[0] ) );
		} elseif ( str_starts_with( $url, '//' ) ) {
			$rest = $url;
		} else {
			return '';
		}
		$authority = (string) preg_split( '#[/?\#]#', ltrim( $rest, '/' ), 2 )[0];
		$at        = strrpos( $authority, '@' );
		$authority = false === $at ? $authority : substr( $authority, $at + 1 );
		$host      = str_starts_with( $authority, '[' ) ? (string) strstr( $authority, ']', true ) . ']' : explode( ':', $authority, 2 )[0];

		return rtrim( strtolower( $host ), '.' );
	}

	/** Output buffer callback for front-end pages. */
	public function buffer( string $html ): string {
		return $this->html( $html );
	}

	/**
	 * Rewrites a whole HTML document. Returns it unchanged when there is
	 * nothing to hold back, GDPR is off, or the text is not a full page.
	 * Fails closed: on any error other-site scripts and iframes are
	 * neutralised, unless the `bs_gdpr_blocking_fail_open` filter says otherwise.
	 */
	public function html( string $html ): string {
		if ( ! GdprSettings::enabled() || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		if ( ! class_exists( \Dom\HTMLDocument::class ) ) {
			return $this->fallback( $html, 'PHP 8.4+ DOM extension missing' );
		}
		try {
			return $this->hold_all( $html );
		} catch ( \Throwable $error ) {
			// The class only: a message may carry the page URL or its query (no personal data in logs).
			return $this->fallback( $html, get_class( $error ) );
		}
	}

	private function hold_all( string $html ): string {
		$document = \Dom\HTMLDocument::createFromString( $html, LIBXML_NOERROR, 'UTF-8' );
		$changed  = false;
		foreach ( $document->querySelectorAll( self::SELECTOR ) as $element ) {
			$changed = $this->hold( $element ) || $changed;
		}

		return $changed ? $document->saveHtml() : $html;
	}

	private function fallback( string $html, string $reason ): string {
		/**
		 * Whether a page whose blocking failed is served unblocked (true) instead of with other-site scripts and iframes neutralised.
		 *
		 * @param bool $fail_open Default false: fail closed.
		 */
		$fail_open = true === apply_filters( 'bs_gdpr_blocking_fail_open', false );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the owner must know; no URL, no personal data.
		error_log( 'Blazing Sun GDPR: blocking failed (' . $reason . '); ' . ( $fail_open ? 'page served without blocking.' : 'other-site scripts and iframes held back.' ) );

		return $fail_open ? $html : $this->neutralise( $html );
	}

	/**
	 * String-level fallback: every <script src> / <iframe src> from another
	 * site gets src renamed to data-bs-src (no consent key, so it stays off),
	 * scripts type="text/plain". The first of duplicate attributes wins in
	 * HTML, so the inserted type beats an existing one.
	 */
	private function neutralise( string $html ): string {
		return (string) preg_replace_callback(
			'/<(script|iframe)\b[^>]*>/i',
			function ( array $tag ): string {
				if ( 1 !== preg_match( '/(?<=[\s\/"\'])src\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag[0], $url ) || ! $this->is_external( html_entity_decode( $url[1], ENT_QUOTES | ENT_HTML5 ) ) ) {
					return $tag[0];
				}
				$held = (string) preg_replace( '/(?<=[\s\/"\'])src(?=\s*=)/i', 'data-bs-src', $tag[0] );

				return 'script' === strtolower( $tag[1] ) ? substr_replace( $held, ' type="text/plain"', 7, 0 ) : $held;
			},
			$html
		);
	}

	/** Holds one element back when it needs consent. */
	private function hold( \Dom\Element $element ): bool {
		if ( $element->hasAttribute( 'data-bs-consent' ) ) {
			return false;
		}
		$tag        = strtolower( $element->localName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM property.
		$attributes = array_values( array_filter( self::URL_ATTRIBUTES[ $tag ] ?? array( 'src' ), array( $element, 'hasAttribute' ) ) );
		$urls       = array();
		foreach ( $attributes as $attribute ) {
			$value = trim( (string) $element->getAttribute( $attribute ) );
			$urls  = array_merge( $urls, 'srcset' === $attribute ? self::srcset_urls( $value ) : array( $value ) );
		}
		$parent = strtolower( (string) $element->parentElement?->localName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM property.
		$key    = match ( true ) {
			'img' === $tag                             => $this->pixel_key( $element, $urls ),
			'link' === $tag                            => $this->link_key( $element, $urls ),
			'source' === $tag && 'picture' === $parent => (string) $this->listed_in( $urls ), // Pictures are images: only listed ones.
			default                                    => $this->key_for_urls( $urls ),
		};
		if ( '' === $key ) {
			return false;
		}

		$element->setAttribute( 'data-bs-consent', $key );
		if ( 'script' === $tag ) {
			if ( 'module' === strtolower( (string) $element->getAttribute( 'type' ) ) ) {
				$element->setAttribute( 'data-bs-type', 'module' );
			}
			$element->setAttribute( 'type', 'text/plain' );

			return true;
		}
		foreach ( $attributes as $attribute ) {
			// A link's href is kept in data-bs-src, like every other single URL.
			$element->setAttribute( 'data-bs-' . ( 'href' === $attribute ? 'src' : $attribute ), trim( (string) $element->getAttribute( $attribute ) ) );
			$element->removeAttribute( $attribute );
		}

		return true;
	}

	/**
	 * @return array<int,string> The candidate URLs of a srcset ("url 2x, url 640w").
	 */
	private static function srcset_urls( string $srcset ): array {
		$urls = array();
		foreach ( explode( ',', $srcset ) as $candidate ) {
			$url = (string) preg_split( '/\s+/', trim( $candidate ) )[0];
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}

	/**
	 * An image is held back when listed, or when it is a tiny image from another site (a tracking pixel).
	 *
	 * @param array<int,string> $urls Its src and srcset URLs.
	 */
	private function pixel_key( \Dom\Element $image, array $urls ): string {
		$listed = $this->listed_in( $urls );
		if ( null !== $listed ) {
			return $listed;
		}
		$width  = $image->getAttribute( 'width' );
		$height = $image->getAttribute( 'height' );
		$tiny   = null !== $width && null !== $height && (int) $width <= self::MAX_PIXEL && (int) $height <= self::MAX_PIXEL;

		return $tiny && $this->any_external( $urls ) ? GdprSettings::external_key() : '';
	}

	/**
	 * Style sheets, fonts and preconnect hints are held back only when listed.
	 *
	 * @param array<int,string> $urls Its href.
	 */
	private function link_key( \Dom\Element $link, array $urls ): string {
		$rel = strtolower( (string) $link->getAttribute( 'rel' ) );
		if ( 1 !== preg_match( '/\b(stylesheet|preconnect|dns-prefetch|preload|prefetch)\b/', $rel ) ) {
			return '';
		}

		return (string) $this->listed_in( $urls );
	}
}
