<?php
/**
 * LanguageResolver — read enabled languages + resolve a post's language.
 *
 * Extracted from SeoSettings. Wraps the language-manager helper lookups so
 * the hreflang builders can depend on a narrower seam than raw get_option +
 * bs_get_language_manager() calls scattered through the god class.
 *
 * @package BlazingSun\Seo\Hreflang
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Hreflang;

use WP_Post;

final class LanguageResolver {

	private const MAX_LANGUAGES = 50;

	/**
	 * @return array<int, array{iso2:string,name:string}>
	 */
	public function enabled_languages(): array {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return array();
		}

		$manager = bs_get_language_manager();
		$items   = array();
		$count   = 0;

		foreach ( $manager->get_enabled() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			if ( empty( $lang['iso2'] ) ) {
				continue;
			}
			$iso2 = sanitize_key( $lang['iso2'] );
			if ( '' === $iso2 ) {
				continue;
			}
			$items[] = array(
				'iso2' => $iso2,
				'name' => isset( $lang['native_name'] ) ? (string) $lang['native_name'] : strtoupper( $iso2 ),
			);
		}

		return $items;
	}

	public function default_iso2(): string {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return 'en';
		}
		$default = bs_get_language_manager()->get_default();
		if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
			return sanitize_key( $default['iso2'] );
		}
		return 'en';
	}

	/**
	 * Resolve a post's language via: explicit meta → parent page slug → own
	 * slug → default. Falls back to the passed default iso when no match.
	 *
	 * @param array<int, string> $enabled_iso2_list
	 */
	public function resolve_post_language( WP_Post $post, array $enabled_iso2_list, string $default_iso ): string {
		$meta = get_post_meta( $post->ID, 'bs_language', true );
		$meta = is_string( $meta ) ? sanitize_key( $meta ) : '';
		if ( '' !== $meta && in_array( $meta, $enabled_iso2_list, true ) ) {
			return $meta;
		}

		if ( 'page' === $post->post_type && $post->post_parent ) {
			$parent = get_post( $post->post_parent );
			if ( $parent instanceof WP_Post ) {
				$candidate = sanitize_key( $parent->post_name );
				if ( '' !== $candidate && in_array( $candidate, $enabled_iso2_list, true ) ) {
					return $candidate;
				}
			}
		}

		$slug = sanitize_key( $post->post_name );
		if ( '' !== $slug && in_array( $slug, $enabled_iso2_list, true ) ) {
			return $slug;
		}

		return $default_iso;
	}
}
