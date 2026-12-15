<?php
/**
 * HreflangUrlSanitizer — accepts absolute URLs (via esc_url_raw) AND
 * relative root-anchored paths ("/foo/bar") that esc_url_raw would reject.
 *
 * Extracted as its own class because hreflang rows legitimately store
 * partial paths (for language prefixes) alongside full URLs.
 *
 * @package BlazingSun\Seo\Hreflang
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Hreflang;

final class HreflangUrlSanitizer {

	public function sanitize( mixed $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$trimmed = trim( $raw );
		if ( '' === $trimmed ) {
			return '';
		}

		$url = esc_url_raw( $trimmed );

		/* Root-relative path: esc_url_raw returns '' but '/foo' is legitimate. */
		if ( '' === $url && '/' === $trimmed[0] ) {
			return '/' . ltrim( $trimmed, '/' );
		}

		return $url;
	}
}
