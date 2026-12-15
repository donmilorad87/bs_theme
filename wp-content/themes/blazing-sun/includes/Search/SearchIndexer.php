<?php
/**
 * Search Indexer - Trigram-based content indexing for fuzzy search.
 *
 * Breaks page titles and content into overlapping 3-character sequences
 * (trigrams) stored in a dedicated lookup table for fast fuzzy matching.
 *
 * @package BlazingSun\Search
 */

declare(strict_types=1);

namespace BlazingSun\Search;

use BlazingSun\Multilang\Translator;

final class SearchIndexer {

	/** Post types the search covers. */
	public const POST_TYPES = array( 'page', 'post' );

	/** @var int Maximum content length to index per page (chars). */
	const MAX_CONTENT_LENGTH = 50000;

	/**
	 * Generate trigrams from a string.
	 *
	 * Each word is padded with a boundary marker ("_") on both sides so
	 * short words and typos at word boundaries still produce matching
	 * trigrams (e.g. "calculate" -> "__calculate__" -> trigrams include
	 * "__c", "_ca", "te_", "e__"). This makes the fuzzy match tolerate
	 * users dropping 1-2 letters anywhere in the word without losing
	 * every overlapping trigram.
	 *
	 * @param string $text Input text.
	 * @return string[] Unique trigrams.
	 */
	public static function generate_trigrams( $text ) {
		assert( is_string( $text ), 'Text must be a string' );

		$text = mb_strtolower( trim( $text ) );
		$text = preg_replace( '/\s+/', ' ', $text );

		if ( '' === $text ) {
			return array();
		}

		$trigrams = array();
		$words    = explode( ' ', $text );

		for ( $w = 0, $wlen = count( $words ); $w < $wlen; $w++ ) {
			$word = $words[ $w ];
			if ( '' === $word ) {
				continue;
			}

			$padded = '__' . $word . '__';
			$length = mb_strlen( $padded );
			$max    = $length - 2;

			for ( $i = 0; $i < $max; $i++ ) {
				$trigram              = mb_substr( $padded, $i, 3 );
				$trigrams[ $trigram ] = true;
			}
		}

		assert( is_array( $trigrams ), 'Trigrams must be an array' );

		return array_keys( $trigrams );
	}

	/**
	 * Extract plain text from post content (strip HTML, shortcodes, blocks).
	 *
	 * @param string $content Raw post content.
	 * @return string Plain text.
	 */
	public static function extract_text( $content ) {
		assert( is_string( $content ), 'Content must be a string' );

		$text = wp_strip_all_tags( strip_shortcodes( $content ) );
		$text = preg_replace( '/<!--.*?-->/s', '', $text );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( $text );

		if ( mb_strlen( $text ) > self::MAX_CONTENT_LENGTH ) {
			$text = mb_substr( $text, 0, self::MAX_CONTENT_LENGTH );
		}

		return $text;
	}

	/**
	 * What the index stores for a post: the text visitors read. Every
	 * bs_translate() expression is resolved in the post's own language.
	 *
	 * @param int $post_id Post ID.
	 * @return array{post_id: int, title: string, url: string, excerpt: string, content_text: string, post_type: string, language: string}|null Null when the post must not be in the index.
	 */
	public static function build_document( int $post_id ): ?array {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, self::POST_TYPES, true ) ) {
			return null;
		}

		$language     = self::post_language( $post_id );
		$locale       = (string) preg_replace( '/[^A-Za-z_]/', '', (string) get_post_meta( $post_id, 'bs_locale', true ) );
		$translator   = new Translator( $language, '' === $locale ? null : $locale );
		$content_text = self::extract_text( self::resolve_translations( (string) $post->post_content, $translator, $post_id ) );
		$excerpt      = has_excerpt( $post_id )
			? wp_strip_all_tags( self::resolve_translations( (string) $post->post_excerpt, $translator, $post_id ) )
			: wp_trim_words( $content_text, 30, '...' );

		return array(
			'post_id'      => $post_id,
			'title'        => wp_strip_all_tags( self::resolve_translations( (string) $post->post_title, $translator, $post_id ) ),
			'url'          => (string) get_permalink( $post_id ),
			'excerpt'      => $excerpt,
			'content_text' => $content_text,
			'post_type'    => (string) $post->post_type,
			'language'     => $language,
		);
	}

	/**
	 * Resolve bs_translate() expressions with the same Translator the front end
	 * uses (raw: the indexer strips tags itself). A malformed expression is
	 * logged and left out; the rest of the text is still indexed.
	 *
	 * @param string     $text       Raw text.
	 * @param Translator $translator Translator for the post's language.
	 * @param int        $post_id    Post ID, for the log message.
	 */
	public static function resolve_translations( string $text, Translator $translator, int $post_id ): string {
		if ( false === strpos( $text, 'bs_translate(' ) ) {
			return $text;
		}

		$resolved = $translator->parse_bs_translate_patterns_raw( $text );
		if ( false === strpos( $resolved, 'bs_translate(' ) ) {
			return $resolved;
		}

		preg_match( '/bs_translate\([^)]{0,80}/', $resolved, $bad );
		error_log( '[bs-search] post ' . $post_id . ': malformed bs_translate() expression left out of the search index: ' . ( $bad[0] ?? '' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- indexing must go on; the editor needs to know which post to fix.

		/* Drop the call up to its closing parenthesis, or just its name and quoted key when it never closes. */
		return (string) preg_replace( '/bs_translate\((?:[^()]*\)|\s*[\'"]?[A-Za-z0-9_]*[\'"]?)/', '', $resolved );
	}

	/**
	 * The post's language (bs_language meta), else the site's default language.
	 */
	private static function post_language( int $post_id ): string {
		$language = sanitize_key( (string) get_post_meta( $post_id, 'bs_language', true ) );
		if ( '' !== $language ) {
			return $language;
		}
		$default = function_exists( 'bs_get_language_manager' ) ? bs_get_language_manager()->get_default() : null;
		return is_array( $default ) && ! empty( $default['iso2'] ) ? sanitize_key( (string) $default['iso2'] ) : 'en';
	}

	/**
	 * Ensure search tables exist. Called on theme activation or first use.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		assert( is_object( $wpdb ), 'wpdb must be available' );

		$charset = $wpdb->get_charset_collate();

		$index_table   = $wpdb->prefix . 'bs_search_index';
		$trigram_table = $wpdb->prefix . 'bs_search_trigrams';

		$sql_index = "CREATE TABLE {$index_table} (
			post_id bigint(20) unsigned NOT NULL,
			title varchar(500) NOT NULL DEFAULT '',
			url varchar(2048) NOT NULL DEFAULT '',
			excerpt text NOT NULL,
			content_text longtext NOT NULL,
			post_type varchar(20) NOT NULL DEFAULT 'page',
			excluded tinyint(1) NOT NULL DEFAULT 0,
			indexed_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY (post_id),
			KEY idx_excluded (excluded),
			KEY idx_post_type (post_type)
		) {$charset};";

		$sql_trigrams = "CREATE TABLE {$trigram_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			trigram varchar(3) NOT NULL DEFAULT '',
			post_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY (id),
			KEY idx_trigram (trigram),
			KEY idx_post_id (post_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql_index );
		dbDelta( $sql_trigrams );
	}
}
