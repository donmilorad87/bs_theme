<?php
/**
 * Friendly URL (link_rewrite) made from a name, obeying BS_ALLOW_ACCENTED_CHARS_URL.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * sanitize_title() turns accented Latin letters into plain ones and percent-encodes other alphabets. With accented
 * URLs on, those letters are kept (decoded); off, they are dropped.
 */
final class FriendlyUrl {

	/**
	 * Slug of a text.
	 *
	 * @param string $text     Name or typed friendly URL.
	 * @param bool   $accented Keep letters of any alphabet (BS_ALLOW_ACCENTED_CHARS_URL).
	 */
	public static function make( string $text, bool $accented ): string {
		$slug = sanitize_title( $text );
		if ( $accented ) {
			return rawurldecode( $slug );
		}
		$ascii = self::ascii_only( $slug );

		// shortcut: a name with no Latin letter at all (e.g. only Cyrillic) keeps its letters rather than getting an
		// empty address; add a transliteration table if a shop needs Latin-only addresses for such names.
		return '' === $ascii ? rawurldecode( $slug ) : $ascii;
	}

	/**
	 * A slug without its percent-encoded letters.
	 *
	 * @param string $slug Slug from sanitize_title().
	 */
	public static function ascii_only( string $slug ): string {
		$slug = (string) preg_replace( '/%[0-9a-f]{2}/i', '', $slug );

		return trim( (string) preg_replace( '/-{2,}/', '-', $slug ), '-' );
	}

	/**
	 * Slug of a text where no Configuration is at hand (models): the setting is read only when the text has letters
	 * sanitize_title() cannot turn into Latin ones.
	 *
	 * @param string $text Name.
	 */
	public static function from_name( string $text ): string {
		$slug = sanitize_title( $text );
		if ( ! str_contains( $slug, '%' ) ) {
			return $slug;
		}
		global $wpdb;
		$setting = ( new Configuration( $wpdb ) )->get( 'BS_ALLOW_ACCENTED_CHARS_URL', '1' );

		return self::make( $text, '1' === $setting );
	}
}
