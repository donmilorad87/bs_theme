<?php
/**
 * Language singleton.
 *
 * Provides data-preparation for the language switcher component,
 * page translation lookups, and menu location resolution.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Template;

use BlazingSun\Multilang\LanguagePageManager;

class Language {

	/** @var Language|null Singleton instance. */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		assert( null === self::$instance || self::$instance instanceof self, 'Instance must be null or Language' );

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		assert( self::$instance instanceof self, 'Instance must be Language' );

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {}

	/**
	 * Get all translations for a given post (keyed by iso2 => post_id).
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, int>
	 */
	public function get_page_translations( int $post_id ): array {
		assert( $post_id > 0, 'post_id must be positive' );
		assert( class_exists( LanguagePageManager::class ), 'LanguagePageManager must be loaded' );

		$page_mgr = new LanguagePageManager();
		return $page_mgr->get_translations( $post_id );
	}

	/**
	 * Get the translated page ID for a specific language.
	 *
	 * @param int    $post_id Source post ID.
	 * @param string $iso2    Target language code.
	 * @return int|null Post ID or null.
	 */
	public function get_page_for_language( int $post_id, string $iso2 ): ?int {
		assert( $post_id > 0, 'post_id must be positive' );
		assert( '' !== $iso2, 'iso2 must be non-empty' );

		$page_mgr = new LanguagePageManager();
		return $page_mgr->get_page_for_language( $post_id, $iso2 );
	}

	/**
	 * Get the homepage URL for a specific language.
	 *
	 * @param string $iso2 Language code.
	 * @return string URL.
	 */
	public function get_homepage_for_language( string $iso2 ): string {
		assert( '' !== $iso2, 'iso2 must be non-empty' );
		assert( function_exists( 'get_option' ), 'get_option must exist' );

		$front_page_id = (int) get_option( 'page_on_front' );

		if ( $front_page_id > 0 ) {
			$translated = $this->get_page_for_language( $front_page_id, $iso2 );

			if ( null !== $translated ) {
				$url = get_permalink( $translated );
				if ( $url ) {
					return $url;
				}
			}
		}

		return home_url( '/' );
	}

	/**
	 * Build the language switcher data array.
	 *
	 * @return array{items: array, current_iso2: string, is_multilingual: bool}
	 */
	public function get_language_switcher_data(): array {
		assert( function_exists( 'bs_get_language_manager' ), 'bs_get_language_manager must exist' );
		assert( function_exists( 'bs_get_current_language' ), 'bs_get_current_language must exist' );

		$mgr       = bs_get_language_manager();
		$languages = $mgr->get_enabled();

		if ( count( $languages ) < 2 ) {
			return array(
				'items'           => array(),
				'current_iso2'    => bs_get_current_language(),
				'is_multilingual' => false,
			);
		}

		$current_iso2  = bs_get_current_language();
		$post_id       = get_the_ID();
		$translations  = array();
		$hreflang_urls = array();
		$default_iso2  = 'en';
		$default_lang  = $mgr->get_default();
		if ( is_array( $default_lang ) && ! empty( $default_lang['iso2'] ) ) {
			$default_iso2 = (string) $default_lang['iso2'];
		}

		if ( $post_id ) {
			$translations  = $this->get_page_translations( $post_id );
			$hreflang_urls = $this->get_hreflang_urls_for_post( (int) $post_id, $languages );
		}

		$items     = array();
		$max_langs = 50;
		$count     = 0;

		foreach ( $languages as $lang ) {
			if ( $count >= $max_langs ) {
				break;
			}
			++$count;

			$iso2       = $lang['iso2'];
			$is_current = ( $iso2 === $current_iso2 );

			$target_url = home_url( '/' );

			if ( $post_id && isset( $translations[ $iso2 ] ) ) {
				$translated_post = get_post( $translations[ $iso2 ] );
				if ( $translated_post && 'publish' === $translated_post->post_status ) {
					$permalink = get_permalink( $translated_post );
					if ( $permalink ) {
						$target_url = $permalink;
					}
				}
			} elseif ( ! $post_id || is_front_page() ) {
				$target_url = $this->get_homepage_for_language( $iso2 );
			}

			if ( isset( $hreflang_urls[ $iso2 ] ) && '' !== $hreflang_urls[ $iso2 ] ) {
				$target_url = $hreflang_urls[ $iso2 ];
			}

			$flag_raw = isset( $lang['flag'] ) ? $lang['flag'] : '';
			$flag_id  = 0;
			$flag_url = '';

			if ( is_numeric( $flag_raw ) ) {
				$flag_id = absint( $flag_raw );
			} elseif ( is_string( $flag_raw ) && '' !== $flag_raw && function_exists( 'attachment_url_to_postid' ) ) {
				$flag_id = absint( attachment_url_to_postid( $flag_raw ) );
			}

			if ( $flag_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
				$flag_url = wp_get_attachment_image_url( $flag_id, 'thumbnail' );
			}

			if ( ! $flag_url && is_string( $flag_raw ) ) {
				$flag_url = $flag_raw;
			}

			$items[] = array(
				'iso2'       => $iso2,
				'name'       => $lang['native_name'],
				'flag_id'    => $flag_id,
				'flag_url'   => $flag_url,
				'flag_emoji' => self::iso2_to_flag_emoji( $iso2 ),
				'target_url' => $target_url,
				'is_current' => $is_current,
			);
		}

		return array(
			'items'           => $items,
			'current_iso2'    => $current_iso2,
			'is_multilingual' => ( count( $items ) >= 2 ),
		);
	}

	/**
	 * Get hreflang URLs from the saved table for a post.
	 *
	 * @param int   $post_id   Post ID.
	 * @param array $languages Enabled languages.
	 * @return array<string, string>
	 */
	private function get_hreflang_urls_for_post( int $post_id, array $languages ): array {
		if ( $post_id <= 0 || empty( $languages ) ) {
			return array();
		}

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

		if ( empty( $rows ) ) {
			return array();
		}

		$iso2s = array();
		foreach ( $languages as $lang ) {
			if ( ! empty( $lang['iso2'] ) ) {
				$iso2s[] = sanitize_key( $lang['iso2'] );
			}
		}

		$row      = null;
		$max_rows = 1500;
		$checked  = 0;

		foreach ( $rows as $candidate ) {
			if ( $checked >= $max_rows ) {
				break;
			}
			++$checked;

			if ( empty( $candidate['cells'] ) || ! is_array( $candidate['cells'] ) ) {
				continue;
			}

			foreach ( $iso2s as $iso2 ) {
				if ( empty( $candidate['cells'][ $iso2 ] ) || ! is_array( $candidate['cells'][ $iso2 ] ) ) {
					continue;
				}
				$cell = $candidate['cells'][ $iso2 ];
				if ( isset( $cell['post_id'] ) && (int) $cell['post_id'] === $post_id ) {
					$row = $candidate;
					break 2;
				}
			}
		}

		if ( null === $row ) {
			return array();
		}

		$urls = array();
		foreach ( $iso2s as $iso2 ) {
			$url = '';
			if ( isset( $row['cells'][ $iso2 ] ) && is_array( $row['cells'][ $iso2 ] ) ) {
				$cell       = $row['cells'][ $iso2 ];
				$custom_url = isset( $cell['custom_url'] ) && is_string( $cell['custom_url'] ) ? trim( $cell['custom_url'] ) : '';

				if ( '' !== $custom_url ) {
					$url = $custom_url;
				} elseif ( isset( $cell['post_id'] ) && (int) $cell['post_id'] > 0 ) {
					$url = get_permalink( (int) $cell['post_id'] );
				}
			}

			if ( '' === $url ) {
				$url = $this->get_homepage_for_language( $iso2 );
			}

			if ( is_string( $url ) && '' !== $url && '/' === $url[0] ) {
				$url = home_url( $url );
			}

			if ( is_string( $url ) && '' !== $url ) {
				$urls[ $iso2 ] = $url;
			}
		}

		return $urls;
	}

	/**
	 * Convert an ISO2 language code to a Unicode flag emoji (regional indicators).
	 *
	 * Maps common language codes to country codes when they differ
	 * (e.g. en → GB, sr → RS, sq → AL). Falls back to uppercasing the
	 * ISO2 code when treating it as a country code is reasonable. Returns
	 * empty string for codes outside the A-Z regional indicator range.
	 */
	public static function iso2_to_flag_emoji( string $iso2 ): string {
		$iso2 = strtolower( trim( $iso2 ) );
		if ( 2 !== strlen( $iso2 ) ) {
			return '';
		}

		/* Map language ISO2 → country ISO2 where they differ. */
		$lang_to_country = array(
			'en' => 'gb',
			'sr' => 'rs',
			'sq' => 'al',
			'cs' => 'cz',
			'da' => 'dk',
			'el' => 'gr',
			'et' => 'ee',
			'ja' => 'jp',
			'ko' => 'kr',
			'sl' => 'si',
			'sv' => 'se',
			'uk' => 'ua',
			'vi' => 'vn',
			'zh' => 'cn',
			'he' => 'il',
			'fa' => 'ir',
			'ar' => 'sa',
			'hi' => 'in',
			'ur' => 'pk',
			'ka' => 'ge',
		);
		$cc              = $lang_to_country[ $iso2 ] ?? $iso2;

		$c1 = ord( $cc[0] );
		$c2 = ord( $cc[1] );
		if ( $c1 < ord( 'a' ) || $c1 > ord( 'z' ) || $c2 < ord( 'a' ) || $c2 > ord( 'z' ) ) {
			return '';
		}

		/* Regional Indicator Symbol Letter A = U+1F1E6 (which is 0x61 + 0x1F185). */
		$base = 0x1F1E6 - ord( 'a' );
		return mb_chr( $base + $c1, 'UTF-8' ) . mb_chr( $base + $c2, 'UTF-8' );
	}

	/**
	 * Check if the site has multiple languages enabled.
	 *
	 * @return bool
	 */
	public function is_multilingual(): bool {
		assert( function_exists( 'bs_get_language_manager' ), 'bs_get_language_manager must exist' );

		$mgr     = bs_get_language_manager();
		$enabled = $mgr->get_enabled();

		assert( is_array( $enabled ), 'enabled must be an array' );

		return count( $enabled ) >= 2;
	}

	/**
	 * Get the correct menu location for the current language.
	 *
	 * @param string $base_location Base menu location (e.g. 'main-menu').
	 * @return string Resolved menu location slug.
	 */
	public function get_menu_location( string $base_location ): string {
		assert( is_string( $base_location ) && '' !== $base_location, 'Base location must be a non-empty string' );

		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			if ( has_nav_menu( $base_location ) ) {
				return $base_location;
			}

			$default_iso2 = 'en';
			if ( function_exists( 'bs_get_language_manager' ) ) {
				$mgr     = bs_get_language_manager();
				$default = $mgr->get_default();
				if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
					$default_iso2 = (string) $default['iso2'];
				}
			}

			$fallback_location = $base_location . '-' . $default_iso2;
			if ( has_nav_menu( $fallback_location ) ) {
				return $fallback_location;
			}

			return $base_location;
		}

		$current       = bs_get_current_language();
		$lang_location = $base_location . '-' . $current;

		if ( has_nav_menu( $lang_location ) ) {
			return $lang_location;
		}

		$mgr     = bs_get_language_manager();
		$default = $mgr->get_default();
		$iso2    = ( null !== $default ) ? $default['iso2'] : 'en';

		assert( is_string( $iso2 ), 'Default language iso2 must be a string' );

		return $base_location . '-' . $iso2;
	}
}
