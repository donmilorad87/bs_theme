<?php
/**
 * Everything the site refers to: attachment IDs and file names.
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

namespace BlazingSun\MediaCleanup\Service;

/**
 * Collects, from any text the scanner feeds it, the attachment IDs and the
 * media file names it mentions. An attachment is "used" when its ID or one of
 * its file names is in the index.
 *
 * Matching is loose on purpose: a file wrongly kept costs disk space, a file
 * wrongly deleted breaks a page. File names are compared by their "stem"
 * (no folder, extension, size suffix or -scaled), so every size of an image
 * and the same name in another folder or on the CDN all count as that file.
 */
final class UsageIndex {

	/**
	 * Setting, meta and attribute names whose numeric value is taken as an attachment ID.
	 */
	private const MEDIA_KEY = '/image|img|logo|icon|avatar|media|attachment|thumbnail|gallery|background|photo|picture|cover|banner|poster|file/i';

	/**
	 * Attachment IDs found in content: wp-image-12, "id":12 and "ids":[1,2] of blocks, ids="1,2" of shortcodes.
	 */
	private const CONTENT_IDS = array(
		'/wp-image-(\d+)/i',
		'/"ids?"\s*:\s*\[?\s*"?([\d,\s"]+)/i',
		'/\b(?:ids?|include|attachment_id|image_id|media_id)\s*=\s*["\']?([\d,\s]+)/i',
	);

	/**
	 * Name and number pairs anywhere in a value: "name":12 (JSON) and s:4:"name";i:12; (PHP serialized).
	 */
	private const PAIRS = array(
		'/"([A-Za-z0-9_\-]+)"\s*:\s*"?(\d+)"?(?![\d.])/',
		'/s:\d+:"([^"]+)";(?:i:(\d+);|s:\d+:"(\d+)";)/',
	);

	private const SUFFIXES = '/(?:-\d+x\d+|-scaled|-rotated|-e\d{10,}|@\dx)$/';

	/**
	 * Used attachment IDs (as keys).
	 *
	 * @var array<int,true>
	 */
	private array $ids = array();

	/**
	 * Stems of used file names (as keys).
	 *
	 * @var array<string,true>
	 */
	private array $stems = array();

	/**
	 * Finds "name.ext" for the known media extensions.
	 *
	 * @var string
	 */
	private string $file_pattern;

	/**
	 * Constructor.
	 *
	 * @param list<string> $extensions File extensions of media files, without the dot.
	 */
	public function __construct( array $extensions ) {
		$quoted             = array_map( static fn( string $extension ): string => preg_quote( $extension, '~' ), $extensions );
		$this->file_pattern = '~([^\s"\'<>\\\\/?#=,;()\[\]{}|&:]+\.(?:' . implode( '|', $quoted ) . '))(?![a-z0-9])~i';
	}

	/**
	 * The part of a file name that all its sizes and edits share, in lower case.
	 *
	 * @param string $file_name File name, with or without a folder.
	 */
	public static function stem( string $file_name ): string {
		$name = strtolower( rawurldecode( basename( str_replace( '\\', '/', $file_name ) ) ) );
		// Up to two extensions (photo.jpg.webp), then every size or edit suffix; applied to both sides of the comparison.
		$name = (string) preg_replace( '/(?:\.[a-z0-9]{2,5}){1,2}$/', '', $name );
		for ( $pass = 0; $pass < 4; $pass++ ) {
			$shorter = (string) preg_replace( self::SUFFIXES, '', $name );
			if ( $shorter === $name ) {
				break;
			}
			$name = $shorter;
		}

		return $name;
	}

	/**
	 * Marks an attachment as used.
	 *
	 * @param int $id Attachment ID.
	 */
	public function add_id( int $id ): void {
		if ( $id > 0 ) {
			$this->ids[ $id ] = true;
		}
	}

	/**
	 * Marks a file as used.
	 *
	 * @param string $file_name File name or address.
	 */
	public function add_file( string $file_name ): void {
		$stem = self::stem( $file_name );
		if ( '' !== $stem ) {
			$this->stems[ $stem ] = true;
		}
	}

	/**
	 * Reads post content: file names, and attachment IDs in blocks, image classes and shortcodes.
	 *
	 * @param string $content Post content or any other markup.
	 */
	public function add_content( string $content ): void {
		if ( '' === $content ) {
			return;
		}
		$this->add_files_in( $content );
		foreach ( self::CONTENT_IDS as $pattern ) {
			if ( preg_match_all( $pattern, $content, $found ) ) {
				$this->add_numbers_in( implode( ',', $found[1] ) );
			}
		}
		$this->add_media_pairs_in( $content );
	}

	/**
	 * Reads a stored value (post meta, option, user or term meta): file names,
	 * the value itself when the name says it holds media, and media IDs nested in JSON or serialized data.
	 *
	 * @param string $key   Name of the meta or option.
	 * @param string $value Raw stored value.
	 */
	public function add_value( string $key, string $value ): void {
		if ( '' === $value ) {
			return;
		}
		$this->add_files_in( $value );
		if ( 1 === preg_match( self::MEDIA_KEY, $key ) && 1 === preg_match( '/^[\d,\s]+$/', $value ) ) {
			$this->add_numbers_in( $value );
		}
		$this->add_media_pairs_in( $value );
	}

	/**
	 * Whether an attachment is referred to by ID or by one of its file names.
	 *
	 * @param int          $id         Attachment ID.
	 * @param list<string> $file_names The attachment's files (original and sizes).
	 */
	public function uses( int $id, array $file_names ): bool {
		if ( isset( $this->ids[ $id ] ) ) {
			return true;
		}
		foreach ( $file_names as $file_name ) {
			if ( isset( $this->stems[ self::stem( $file_name ) ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Every "name.ext" in a text.
	 *
	 * @param string $text Any text.
	 */
	private function add_files_in( string $text ): void {
		if ( str_contains( $text, '\\u' ) ) {
			// JSON writes é as \u00e9.
			$text = (string) preg_replace_callback( '/\\\\u([0-9a-fA-F]{4})/', static fn( array $hit ): string => mb_chr( (int) hexdec( $hit[1] ), 'UTF-8' ), $text );
		}
		if ( preg_match_all( $this->file_pattern, $text, $found ) ) {
			foreach ( $found[1] as $file_name ) {
				$this->add_file( $file_name );
			}
		}
	}

	/**
	 * Every number in a list such as "12, 13".
	 *
	 * @param string $numbers Numbers with anything between them.
	 */
	private function add_numbers_in( string $numbers ): void {
		if ( preg_match_all( '/\d+/', $numbers, $found ) ) {
			foreach ( $found[0] as $number ) {
				$this->add_id( (int) $number );
			}
		}
	}

	/**
	 * Numbers stored under a name that says "media" (custom_logo, mediaId, attachment_id, …).
	 *
	 * @param string $text JSON, serialized PHP or block markup.
	 */
	private function add_media_pairs_in( string $text ): void {
		foreach ( self::PAIRS as $pattern ) {
			if ( ! preg_match_all( $pattern, $text, $found, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $found as $pair ) {
				if ( 1 === preg_match( self::MEDIA_KEY, $pair[1] ) ) {
					$this->add_id( (int) ( '' !== ( $pair[2] ?? '' ) ? $pair[2] : ( $pair[3] ?? 0 ) ) );
				}
			}
		}
	}
}
