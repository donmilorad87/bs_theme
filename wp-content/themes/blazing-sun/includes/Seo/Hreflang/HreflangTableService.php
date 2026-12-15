<?php
/**
 * HreflangTableService — coordinator for the hreflang admin table.
 *
 * Wraps the four hreflang row transformations (load / sanitize / merge
 * with posts / decorate for UI) plus the per-language home URL helper
 * and a default-row builder.
 *
 * @package BlazingSun\Seo\Hreflang
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Hreflang;

use WP_Post;

final class HreflangTableService {

	private const MAX_ROWS = 1200;

	public function __construct(
		private readonly HreflangPostsRepository $posts,
		private readonly LanguageResolver $languages,
		private readonly HreflangUrlSanitizer $url_sanitizer,
	) {}

	/**
	 * Load saved rows from the `bs_seo_hreflang_table` option + sanitize.
	 *
	 * @param array<int, string> $iso2s
	 * @return array<int, array<string, mixed>>
	 */
	public function load( array $iso2s ): array {
		$raw  = get_option( 'bs_seo_hreflang_table', '' );
		$rows = array();

		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) && isset( $decoded['rows'] ) && is_array( $decoded['rows'] ) ) {
				$rows = $decoded['rows'];
			}
		} elseif ( is_array( $raw ) && isset( $raw['rows'] ) && is_array( $raw['rows'] ) ) {
			$rows = $raw['rows'];
		}

		return $this->sanitize( $rows, $iso2s );
	}

	/**
	 * @param array<int, mixed>  $rows
	 * @param array<int, string> $iso2s
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize( array $rows, array $iso2s ): array {
		$out   = array();
		$count = 0;
		foreach ( $rows as $row ) {
			if ( $count >= self::MAX_ROWS ) {
				break;
			}
			++$count;
			if ( ! is_array( $row ) || empty( $row['cells'] ) || ! is_array( $row['cells'] ) ) {
				continue;
			}

			$cells = array();
			foreach ( $iso2s as $iso2 ) {
				if ( ! isset( $row['cells'][ $iso2 ] ) || ! is_array( $row['cells'][ $iso2 ] ) ) {
					continue;
				}
				$cell        = $row['cells'][ $iso2 ];
				$post_id     = isset( $cell['post_id'] ) ? absint( $cell['post_id'] ) : 0;
				$custom_url  = isset( $cell['custom_url'] ) ? $this->url_sanitizer->sanitize( $cell['custom_url'] ) : '';
				$custom_lang = isset( $cell['custom_lang'] ) ? sanitize_key( $cell['custom_lang'] ) : '';
				if ( $post_id > 0 ) {
					$custom_url = '';
				}
				if ( $post_id <= 0 && '' === $custom_url && '' === $custom_lang ) {
					continue;
				}
				$cells[ $iso2 ] = array(
					'post_id'     => $post_id,
					'custom_url'  => $custom_url,
					'custom_lang' => $custom_lang,
				);
			}

			if ( empty( $cells ) ) {
				continue;
			}
			$out[] = array( 'cells' => $cells );
		}
		return $out;
	}

	/**
	 * Build rows from current pages+posts when no saved table exists.
	 *
	 * @param array<int, string> $iso2s
	 * @return array<int, array<string, mixed>>
	 */
	public function build_defaults( array $iso2s, string $default_iso ): array {
		$groups = array();
		foreach ( $this->posts->find() as $post ) {
			if ( ! ( $post instanceof WP_Post ) ) {
				continue;
			}
			$lang  = $this->languages->resolve_post_language( $post, $iso2s, $default_iso );
			$group = get_post_meta( $post->ID, 'bs_translation_group', true );
			$group = is_string( $group ) && '' !== $group ? $group : 'post_' . $post->ID;

			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array( 'cells' => array() );
			}
			if ( empty( $groups[ $group ]['cells'][ $lang ] ) ) {
				$groups[ $group ]['cells'][ $lang ] = array( 'post_id' => $post->ID );
			}
		}
		return array_values( $groups );
	}

	/**
	 * Merge new posts into existing saved rows using the translation-group
	 * post meta as the clustering key.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param array<int, string>               $iso2s
	 * @return array<int, array<string, mixed>>
	 */
	public function merge_with_posts( array $rows, array $iso2s, string $default_iso ): array {
		$used      = array();
		$group_map = array();
		foreach ( $rows as $idx => $row ) {
			if ( empty( $row['cells'] ) || ! is_array( $row['cells'] ) ) {
				continue;
			}
			foreach ( $row['cells'] as $cell ) {
				if ( isset( $cell['post_id'] ) && (int) $cell['post_id'] > 0 ) {
					$post_id          = (int) $cell['post_id'];
					$used[ $post_id ] = true;
					$group            = get_post_meta( $post_id, 'bs_translation_group', true );
					$group            = is_string( $group ) && '' !== $group ? $group : 'post_' . $post_id;
					if ( ! isset( $group_map[ $group ] ) ) {
						$group_map[ $group ] = $idx;
					}
				}
			}
		}

		$count = count( $rows );
		foreach ( $this->posts->find() as $post ) {
			if ( $count >= self::MAX_ROWS ) {
				break;
			}
			if ( ! ( $post instanceof WP_Post ) || isset( $used[ $post->ID ] ) ) {
				continue;
			}

			$lang  = $this->languages->resolve_post_language( $post, $iso2s, $default_iso );
			$group = get_post_meta( $post->ID, 'bs_translation_group', true );
			$group = is_string( $group ) && '' !== $group ? $group : 'post_' . $post->ID;

			if ( isset( $group_map[ $group ] ) ) {
				$idx = $group_map[ $group ];
				if ( isset( $rows[ $idx ] ) ) {
					if ( empty( $rows[ $idx ]['cells'] ) || ! is_array( $rows[ $idx ]['cells'] ) ) {
						$rows[ $idx ]['cells'] = array();
					}
					if ( empty( $rows[ $idx ]['cells'][ $lang ] ) ) {
						$rows[ $idx ]['cells'][ $lang ] = array( 'post_id' => $post->ID );
						$used[ $post->ID ]              = true;
						continue;
					}
				}
			}

			$rows[]              = array(
				'cells' => array(
					$lang => array( 'post_id' => $post->ID ),
				),
			);
			$used[ $post->ID ]   = true;
			$group_map[ $group ] = count( $rows ) - 1;
			++$count;
		}

		return $rows;
	}

	/**
	 * Decorate rows with post titles, permalinks, and type markers for the UI.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param array<int, string>               $iso2s
	 * @return array<int, array<string, mixed>>
	 */
	public function decorate( array $rows, array $iso2s ): array {
		$out   = array();
		$count = 0;
		foreach ( $rows as $row ) {
			if ( $count >= self::MAX_ROWS ) {
				break;
			}
			++$count;

			$cells = array();
			foreach ( $iso2s as $iso2 ) {
				if ( empty( $row['cells'][ $iso2 ] ) || ! is_array( $row['cells'][ $iso2 ] ) ) {
					continue;
				}
				$cell        = $row['cells'][ $iso2 ];
				$post_id     = isset( $cell['post_id'] ) ? absint( $cell['post_id'] ) : 0;
				$custom_url  = isset( $cell['custom_url'] ) ? $this->url_sanitizer->sanitize( $cell['custom_url'] ) : '';
				$custom_lang = isset( $cell['custom_lang'] ) ? sanitize_key( $cell['custom_lang'] ) : '';

				$title       = '';
				$type        = 'custom';
				$default_url = '';

				if ( $post_id > 0 ) {
					$post = get_post( $post_id );
					if ( $post instanceof WP_Post ) {
						$title       = $post->post_title;
						$type        = $post->post_type;
						$default_url = get_permalink( $post );
					}
				}

				$url = '' !== $custom_url ? $custom_url : $default_url;
				if ( '' === $title ) {
					$title = $url ? $url : __( '(no title)', 'blazing-sun' );
				}

				$cells[ $iso2 ] = array(
					'post_id'     => $post_id,
					'title'       => $title,
					'url'         => $url,
					'default_url' => $default_url,
					'post_type'   => $type,
					'custom_url'  => $custom_url,
					'custom_lang' => $custom_lang,
					'is_custom'   => ( $post_id <= 0 ),
				);
			}
			$out[] = array( 'cells' => $cells );
		}
		return $out;
	}

	/**
	 * Per-language home URL map: default language → /, others → /{iso2}/.
	 *
	 * @param array<int, string> $iso2s
	 * @return array<string, string>
	 */
	public function home_urls( array $iso2s, string $default_iso ): array {
		$urls = array();
		foreach ( $iso2s as $iso2 ) {
			$urls[ $iso2 ] = $iso2 === $default_iso ? home_url( '/' ) : home_url( '/' . $iso2 . '/' );
		}
		return $urls;
	}
}
