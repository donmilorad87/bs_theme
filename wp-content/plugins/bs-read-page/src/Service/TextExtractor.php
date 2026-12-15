<?php
/**
 * Turns rendered HTML into text that reads well aloud.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Service;

use DOMDocument;
use DOMXPath;

/**
 * HTML to speakable text, and text to request-sized chunks.
 */
final class TextExtractor {

	/**
	 * Nodes that must not be read aloud: code, the player itself, and
	 * anything an editor marked with data-bs-no-read.
	 */
	private const SKIP_XPATH = '//script | //style | //noscript | //template | //*[@data-bs-no-read] | //*[contains(concat(" ", normalize-space(@class), " "), " bs-read-page ")]';

	/**
	 * Extracts the visible text. Every text block ends with punctuation so
	 * the voice pauses between headings, paragraphs and list items.
	 *
	 * @param string $html Rendered HTML.
	 */
	public function extract( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded ) {
			return '';
		}

		$xpath = new DOMXPath( $dom );
		foreach ( iterator_to_array( $xpath->query( self::SKIP_XPATH ) ) as $node ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			$node->parentNode?->removeChild( $node );
		}

		$sentences = array();
		foreach ( $xpath->query( '//text()' ) as $text_node ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text_node->nodeValue ) );
			if ( '' === $text ) {
				continue;
			}
			$sentences[] = preg_match( '/[.!?…:;,]$/u', $text ) ? $text : $text . '.';
		}

		return implode( ' ', $sentences );
	}

	/**
	 * Splits text into chunks of at most $max_chars characters without
	 * cutting words. A single word longer than the limit becomes its own chunk.
	 *
	 * @param string $text      Text to split.
	 * @param int    $max_chars Chunk size limit.
	 * @return string[]
	 */
	public function chunks( string $text, int $max_chars = 1900 ): array {
		$words   = preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
		$chunks  = array();
		$current = '';

		foreach ( false === $words ? array() : $words as $word ) {
			$candidate = '' === $current ? $word : $current . ' ' . $word;
			if ( '' !== $current && mb_strlen( $candidate ) > $max_chars ) {
				$chunks[] = $current;
				$current  = $word;
			} else {
				$current = $candidate;
			}
		}
		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}
}
