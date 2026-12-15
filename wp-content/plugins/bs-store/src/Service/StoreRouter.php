<?php
/**
 * Which store page a URL path below the store base is.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Fixed pages (cart, search, …) first; then the URL patterns of the settings. The seeded patterns all read {rewrite},
 * so a path can match several routes: the slug is looked up as a category, then a product, a brand, a supplier
 * (the order thirty bees' dispatcher gives its default routes), and the first route that knows it wins.
 */
final class StoreRouter {

	/** Fixed pages: path below the store base => route. */
	public const PAGES = array(
		''              => 'home',
		'cart'          => 'cart',
		'search'        => 'search',
		'new-products'  => 'new_products',
		'prices-drop'   => 'prices_drop',
		'best-sales'    => 'best_sales',
		'stores'        => 'stores',
		'manufacturers' => 'manufacturers',
		'suppliers'     => 'suppliers',
	);

	/** Order in which overlapping patterns are tried. */
	public const ORDER = array( 'category', 'product', 'manufacturer', 'supplier' );

	/**
	 * Constructor.
	 *
	 * @param array<string,string>   $rules   Route => URL pattern (BS_ROUTE_<route>_rule).
	 * @param array<string,callable> $lookups Route => fn( array<string,string> $keywords ): int, the id of the page the keywords name, 0 when none.
	 * @param array<string,string>   $extra   More fixed pages (path => route), e.g. a checkout added by another part of the store.
	 */
	public function __construct(
		private readonly array $rules,
		private readonly array $lookups,
		private readonly array $extra = array()
	) {}

	/**
	 * The page of a path.
	 *
	 * @param string $path Path below the store base, e.g. "shoes/red-boot/".
	 * @return array{route:string,id:int}|null Null when no page has that address.
	 */
	public function resolve( string $path ): ?array {
		$path  = trim( $path, '/' );
		$pages = self::PAGES + $this->extra;
		if ( isset( $pages[ $path ] ) ) {
			return array(
				'route' => $pages[ $path ],
				'id'    => 0,
			);
		}
		foreach ( self::ORDER as $route ) {
			$id = $this->match( $route, $path );
			if ( $id > 0 ) {
				return array(
					'route' => $route,
					'id'    => $id,
				);
			}
		}

		return null;
	}

	/**
	 * WordPress rewrite rules of the store: the base and everything below it, and the same under each language prefix
	 * of the theme ("/en/shop/…", query variable bs_lang, the one the theme's own language rules set).
	 *
	 * @param string   $slug      Store base.
	 * @param string   $query_var Query variable that receives the path.
	 * @param string[] $languages Two-letter codes of the enabled languages; others are skipped.
	 * @return array<string,string> Regex => query.
	 */
	public static function rewrite_rules( string $slug, string $query_var, array $languages ): array {
		$base  = preg_quote( $slug, '#' );
		$rules = array(
			'^' . $base . '/?$'       => 'index.php?' . $query_var . '=/',
			'^' . $base . '/(.+?)/?$' => 'index.php?' . $query_var . '=$matches[1]',
		);
		foreach ( $languages as $iso ) {
			if ( 1 === preg_match( '/^[a-z]{2}$/', (string) $iso ) ) {
				$rules[ '^' . $iso . '/' . $base . '/?$' ]       = 'index.php?' . $query_var . '=/&bs_lang=' . $iso;
				$rules[ '^' . $iso . '/' . $base . '/(.+?)/?$' ] = 'index.php?' . $query_var . '=$matches[1]&bs_lang=' . $iso;
			}
		}

		return $rules;
	}

	/**
	 * Id of the page of one route that the path names, 0 when the pattern does not match or nothing has that slug.
	 *
	 * @param string $route Route.
	 * @param string $path  Path.
	 */
	private function match( string $route, string $path ): int {
		$rule = (string) ( $this->rules[ $route ] ?? '' );
		if ( ! isset( $this->lookups[ $route ] ) || ! RouteRules::is_valid( $route, $rule ) ) {
			return 0;
		}
		if ( 1 !== preg_match( RouteRules::regex( $route, $rule ), $path, $matches ) ) {
			return 0;
		}
		$keywords = array_filter( $matches, 'is_string', ARRAY_FILTER_USE_KEY );

		return (int) ( $this->lookups[ $route ] )( $keywords );
	}
}
