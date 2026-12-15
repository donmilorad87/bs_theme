<?php
/**
 * Product search rules of Preferences → Search, without the database: which words of a query are searched, whether a
 * word of a product matches, and how much a product scores.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Same behaviour as thirty bees' search (Search::sanitize() / Search::find() and the "close matches" fallback of its
 * search page), applied to the product's text directly instead of a word index:
 * - text is lower-cased, accents removed; dots, dashes and underscores inside a word join it ("demo_1" = "demo1"),
 * - aliases replace a misspelled query word, then blacklisted and too short words are dropped,
 * - a word matches the beginning of a product word; "within_word" matches anywhere, "exact_end" only at the end,
 * - every query word must match somewhere; the score adds the field's weight for each product word it matches,
 * - close matches (optional): a product word at most 1 (5-letter words) or 2 (longer words) letters away.
 */
final class SearchScorer {

	/** Fields a product is searched in, in the order of the settings screen. */
	public const FIELDS = array( 'name', 'reference', 'description_short', 'description', 'category', 'manufacturer', 'tag', 'attribute', 'feature' );

	/** What accented letters become: plain letter(s) => the accented letters. */
	private const ACCENTS = array(
		'a'  => 'àáâãäåāăą',
		'c'  => 'çćĉċč',
		'd'  => 'ďð',
		'dj' => 'đ',
		'e'  => 'èéêëēĕėęě',
		'g'  => 'ĝğġģ',
		'h'  => 'ĥħ',
		'i'  => 'ìíîïĩīĭįı',
		'j'  => 'ĵ',
		'k'  => 'ķ',
		'l'  => 'ĺļľŀł',
		'n'  => 'ñńņň',
		'o'  => 'òóôõöøōŏő',
		'r'  => 'ŕŗř',
		's'  => 'śŝşšș',
		'ss' => 'ß',
		't'  => 'ţťŧț',
		'u'  => 'ùúûüũūŭůűų',
		'w'  => 'ŵ',
		'y'  => 'ýÿŷ',
		'z'  => 'źżž',
		'ae' => 'æ',
		'oe' => 'œ',
		'th' => 'þ',
	);

	/** @var array<string,int> Field => weight, only fields with a weight above 0. */
	private array $weights;

	private int $min_length;

	/** @var array<string,true> Blacklisted words. */
	private array $blacklist = array();

	/** @var array<string,string[]> Misspelled word => words searched instead. */
	private array $aliases = array();

	private bool $within_word;

	private bool $exact_end;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed>  $settings weights (field => int), min_length (int, default 3), blacklist (words
	 *                                       separated by "|"), within_word (bool), exact_end (bool).
	 * @param array<string,string> $aliases  Active aliases: misspelled word => what is searched instead.
	 */
	public function __construct( array $settings, array $aliases = array() ) {
		$weights       = array_intersect_key( (array) ( $settings['weights'] ?? array() ), array_flip( self::FIELDS ) );
		$this->weights = array_filter( array_map( static fn( $weight ): int => max( 0, (int) $weight ), $weights ) );
		uksort( $this->weights, static fn( string $a, string $b ): int => array_search( $a, self::FIELDS, true ) <=> array_search( $b, self::FIELDS, true ) );
		$this->min_length  = max( 1, (int) ( $settings['min_length'] ?? 3 ) );
		$this->within_word = ! empty( $settings['within_word'] );
		$this->exact_end   = ! empty( $settings['exact_end'] );
		foreach ( explode( '|', (string) ( $settings['blacklist'] ?? '' ) ) as $word ) {
			foreach ( self::split( $word, false ) as $token ) {
				$this->blacklist[ $token ] = true;
			}
		}
		foreach ( $aliases as $alias => $search ) {
			$key = implode( '', self::split( (string) $alias, false ) );
			if ( '' !== $key ) {
				$this->aliases[ $key ] = self::split( (string) $search, false );
			}
		}
	}

	/**
	 * Fields searched (weight above 0).
	 *
	 * @return string[]
	 */
	public function fields(): array {
		return array_keys( $this->weights );
	}

	/**
	 * Words of a query that are searched: aliases applied, blacklisted and short words dropped, duplicates removed.
	 *
	 * @param string $query What the visitor typed.
	 * @return string[]
	 */
	public function words( string $query ): array {
		return $this->kept( self::split( $query, false ) );
	}

	/**
	 * Texts a product must contain one of (SQL LIKE) to be worth scoring: the words, the parts of joined words
	 * ("demo" of "demo_5"), and for close matches both halves of each word, as one typo leaves a half intact.
	 *
	 * @param string $query What the visitor typed.
	 * @param bool   $close Whether close matches are searched.
	 * @return string[]
	 */
	public function like_terms( string $query, bool $close = false ): array {
		$words = $this->words( $query );
		$terms = array_merge( $words, $this->kept( self::split( $query, true ) ) );
		if ( $close ) {
			foreach ( $words as $word ) {
				$half = (int) ceil( mb_strlen( $word ) / 2 );
				if ( mb_strlen( $word ) >= 4 ) {
					$terms[] = mb_substr( $word, 0, $half );
					$terms[] = mb_substr( $word, -$half );
				}
			}
		}

		return array_values( array_unique( $terms ) );
	}

	/**
	 * Score of a product: 0 when a word matches none of its searched fields.
	 *
	 * @param array<string,string> $fields Field => text (HTML allowed); missing fields are empty.
	 * @param string[]             $words  Words from words().
	 * @param bool                 $close  Whether close matches count too.
	 */
	public function score( array $fields, array $words, bool $close = false ): int {
		if ( array() === $words ) {
			return 0;
		}
		$tokens = array();
		foreach ( $this->weights as $field => $weight ) {
			$tokens[ $field ] = self::tokens( (string) ( $fields[ $field ] ?? '' ) );
		}
		$total = 0;
		foreach ( $words as $word ) {
			$found = 0;
			foreach ( $this->weights as $field => $weight ) {
				$found += $weight * count( array_filter( $tokens[ $field ], fn( string $token ): bool => $this->matches( $word, $token, $close ) ) );
			}
			if ( 0 === $found ) {
				return 0;
			}
			$total += $found;
		}

		return $total;
	}

	/**
	 * Whether a query word matches a product word.
	 *
	 * @param string $word  Query word.
	 * @param string $token Product word.
	 * @param bool   $close Whether a close match counts.
	 */
	private function matches( string $word, string $token, bool $close ): bool {
		$hit = match ( true ) {
			$this->within_word && $this->exact_end => str_ends_with( $token, $word ),
			$this->within_word => str_contains( $token, $word ),
			$this->exact_end => $token === $word,
			default => str_starts_with( $token, $word ),
		};
		if ( $hit || ! $close ) {
			return $hit;
		}
		$length   = mb_strlen( $word );
		$distance = $length >= 6 ? 2 : ( $length >= 4 ? 1 : 0 );
		$size     = mb_strlen( $token );

		return $distance > 0 && $size >= 0.7 * $length && $size <= 1.5 * $length && levenshtein( $word, $token ) <= $distance;
	}

	/**
	 * Applies aliases, then drops blacklisted, short and repeated words.
	 *
	 * @param string[] $words Normalised words.
	 * @return string[]
	 */
	private function kept( array $words ): array {
		$out = array();
		foreach ( $words as $word ) {
			foreach ( $this->aliases[ $word ] ?? array( $word ) as $kept ) {
				if ( ! isset( $this->blacklist[ $kept ] ) && mb_strlen( $kept ) >= $this->min_length ) {
					$out[] = $kept;
				}
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Words of a product text: the split words, plus the joined form of words with dots, dashes or underscores.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function tokens( string $text ): array {
		$parts = self::split( $text, true );

		return array_merge( $parts, array_values( array_diff( self::split( $text, false ), $parts ) ) );
	}

	/**
	 * Lower-case words without accents, tags or entities.
	 *
	 * @param string $text      Text.
	 * @param bool   $split_all True: "demo_1" gives "demo", "1"; false: it gives "demo1".
	 * @return string[]
	 */
	private static function split( string $text, bool $split_all ): array {
		$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = strtr( mb_strtolower( $text, 'UTF-8' ), self::accent_map() );
		if ( ! $split_all ) {
			$text = (string) preg_replace( '/(?<=[\p{L}\p{N}])[._\-]+(?=[\p{L}\p{N}])/u', '', $text );
		}
		$words = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );

		return false === $words ? array() : $words;
	}

	/**
	 * Accented letter => plain letter(s), built once from ACCENTS.
	 *
	 * @return array<string,string>
	 */
	private static function accent_map(): array {
		static $map = null;
		if ( null === $map ) {
			$map = array();
			foreach ( self::ACCENTS as $plain => $letters ) {
				$map += array_fill_keys( mb_str_split( $letters ), $plain );
			}
		}

		return $map;
	}
}
