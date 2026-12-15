<?php
/**
 * Preferences → Search (thirty bees AdminSearchConf): how the store's product search finds and ranks products, and
 * the search aliases.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Model\Alias;

/**
 * Field specs of the Search screen and the Search aliases screen. Defaults: data/seeds/073_search.sql; the rules are
 * applied by Service\SearchScorer and Service\ProductSearch.
 */
final class SearchSettings {

	public const SLUG = 'bs-store-search';

	/**
	 * Settings of the Search screen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function fields(): array {
		return self::search() + self::weights();
	}

	/**
	 * List and form of the search aliases.
	 */
	public static function aliases_screen(): CrudScreen {
		return new CrudScreen(
			'bs-store-search-aliases',
			__( 'Search aliases', 'bs-store' ),
			Alias::class,
			array(
				'alias'  => __( 'Misspelling', 'bs-store' ),
				'search' => __( 'Searched instead', 'bs-store' ),
				'active' => __( 'Enabled', 'bs-store' ),
			),
			array(
				'alias'  => self::field( 'text', __( 'Misspelling', 'bs-store' ), __( 'One word as visitors type it wrongly, for example "blose".', 'bs-store' ) ),
				'search' => self::field( 'text', __( 'Searched instead', 'bs-store' ), __( 'The word (or words) the store searches for instead, for example "blouse".', 'bs-store' ) ),
				'active' => self::field( 'switch', __( 'Enabled', 'bs-store' ) ),
			)
		);
	}

	/**
	 * How words are searched.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function search(): array {
		return array(
			'BS_SEARCH_AJAX'       => self::field(
				'switch',
				__( 'Suggestions while typing', 'bs-store' ),
				__( 'Shows the first products that match under the search box as the visitor types. The store search finds products only and reads them directly, so a saved product is found at once and there is no index to rebuild. The site search of the Blazing Sun theme (posts and pages) is separate and set up in the theme.', 'bs-store' ),
				array( 'section' => __( 'Search', 'bs-store' ) )
			),
			'BS_INSTANT_SEARCH'    => self::field( 'switch', __( 'Instant results', 'bs-store' ), __( 'On the search results page, the list of products changes as the visitor types, without pressing Search.', 'bs-store' ) ),
			'BS_SEARCH_START'      => self::field( 'switch', __( 'Find words inside other words', 'bs-store' ), __( 'Off: "blo" finds "blouse" but "lous" does not. On: "lous" finds "blouse" too. Finds more, but also more products that do not fit.', 'bs-store' ) ),
			'BS_SEARCH_END'        => self::field( 'switch', __( 'Match the end of the word exactly', 'bs-store' ), __( 'Off: "book" finds "book", "bookcase" and "bookend". On: "book" finds only "book".', 'bs-store' ) ),
			'BS_SEARCH_SIMILAR'    => self::field( 'switch', __( 'Find close matches', 'bs-store' ), __( 'When nothing matches exactly, products with a word one or two letters away are shown, so "sleves" still finds "sleeves".', 'bs-store' ) ),
			'BS_SEARCH_INSTOCK'    => self::field( 'switch', __( 'Only products in stock', 'bs-store' ), __( 'Leaves out products that cannot be ordered now. Products that can be ordered when out of stock stay in.', 'bs-store' ) ),
			'BS_SEARCH_MINWORDLEN' => self::field( 'number', __( 'Shortest word searched', 'bs-store' ), __( 'Shorter words in a search are ignored.', 'bs-store' ), array( 'suffix' => __( 'letters', 'bs-store' ) ) ),
			'BS_SEARCH_BLACKLIST'  => self::field( 'textarea', __( 'Words never searched', 'bs-store' ), __( 'Words such as "the" or "and" that would match almost every product. Separate them with a | sign, for example the|and|with.', 'bs-store' ) ),
		);
	}

	/**
	 * Weight of each product field in the ranking.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function weights(): array {
		$help = __( 'A higher number ranks products that match here higher: a field with 8 counts four times as much as one with 2. 0 means this field is not searched.', 'bs-store' );

		return array(
			'BS_SEARCH_WEIGHT_PNAME'     => self::field( 'number', __( 'Product name', 'bs-store' ), $help, array( 'section' => __( 'Ranking', 'bs-store' ) ) ),
			'BS_SEARCH_WEIGHT_REF'       => self::field( 'number', __( 'Reference, EAN-13 and UPC', 'bs-store' ), __( 'Also the references of the combinations.', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_SHORTDESC' => self::field( 'number', __( 'Summary', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_DESC'      => self::field( 'number', __( 'Description', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_CNAME'     => self::field( 'number', __( 'Category names', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_MNAME'     => self::field( 'number', __( 'Brand', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_TAG'       => self::field( 'number', __( 'Tags', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_ATTRIBUTE' => self::field( 'number', __( 'Combination values (size, colour…)', 'bs-store' ) ),
			'BS_SEARCH_WEIGHT_FEATURE'   => self::field( 'number', __( 'Feature values', 'bs-store' ) ),
		);
	}

	/**
	 * Field spec.
	 *
	 * @param string              $type  Field type.
	 * @param string              $label Label.
	 * @param string              $help  Help text under the field.
	 * @param array<string,mixed> $extra More keys (section, suffix).
	 * @return array<string,mixed>
	 */
	private static function field( string $type, string $label, string $help = '', array $extra = array() ): array {
		return array(
			'type'  => $type,
			'label' => $label,
			'help'  => $help,
		) + $extra;
	}
}
