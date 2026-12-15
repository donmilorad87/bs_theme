<?php
/**
 * Which shop of a multistore answers the current request.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\ShopGroup;
use BlazingSun\Store\Model\ShopUrl;
use wpdb;

/**
 * Matches host + path against the active shop URLs: the longest matching folder wins, then the main URL.
 * With no match, or multistore switched off, the default shop answers.
 */
final class ShopContext {

	/**
	 * Constructor.
	 *
	 * @param int                $shop_id       Current shop.
	 * @param int                $shop_group_id Its group.
	 * @param array<string,bool> $share         share_customer / share_order / share_stock of the group.
	 */
	private function __construct(
		private readonly int $shop_id,
		private readonly int $shop_group_id,
		private readonly array $share
	) {}

	/**
	 * Context of a request, read from the shop tables. Without multistore no table is read.
	 *
	 * @param wpdb          $db     WordPress database object.
	 * @param Configuration $config Store settings (global scope is enough: the switch is saved for all shops).
	 * @param string        $host   Request host, e.g. shop.example.com.
	 * @param string        $path   Request path, e.g. /en/products/.
	 */
	public static function load( wpdb $db, Configuration $config, string $host, string $path ): self {
		if ( '1' !== $config->get( 'BS_MULTISHOP_FEATURE_ACTIVE', '0' ) ) {
			return self::resolve( array(), array(), array(), $host, $path );
		}
		$rows = array();
		foreach ( array( ShopUrl::class, Shop::class, ShopGroup::class ) as $model ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; a handful of rows, read once per request.
			$result = $db->get_results( $db->prepare( 'SELECT * FROM %i', $model::table() ), ARRAY_A );
			if ( ! is_array( $result ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the default shop answers; the cause must leave a trace.
				error_log( '[bs-store] Reading ' . $model::table() . ' failed: ' . $db->last_error );
			}
			$rows[] = is_array( $result ) ? $result : array();
		}

		return self::resolve( $rows[0], $rows[1], $rows[2], $host, $path );
	}

	/**
	 * Picks the shop for host + path. Pure: every row is passed in.
	 *
	 * @param array<int,array<string,mixed>> $urls   shop_url rows.
	 * @param array<int,array<string,mixed>> $shops  shop rows.
	 * @param array<int,array<string,mixed>> $groups shop_group rows.
	 * @param string                         $host   Request host, optionally with :port.
	 * @param string                         $path   Request path.
	 */
	public static function resolve( array $urls, array $shops, array $groups, string $host, string $path ): self {
		$shops   = array_column( $shops, null, 'id_shop' );
		$groups  = array_column( $groups, null, 'id_shop_group' );
		$shop_id = self::match( $urls, $shops, strtolower( $host ), '/' . trim( $path, '/' ) . '/' );
		$shop_id = $shop_id ?? Shop::DEFAULT_ID;
		$group   = (int) ( $shops[ $shop_id ]['id_shop_group'] ?? 1 );
		$share   = array();
		foreach ( array( 'share_customer', 'share_order', 'share_stock' ) as $flag ) {
			$share[ $flag ] = 1 === (int) ( $groups[ $group ][ $flag ] ?? 0 );
		}

		return new self( $shop_id, $group, $share );
	}

	/**
	 * Id of the best matching shop, null when none matches.
	 *
	 * @param array<int,array<string,mixed>> $urls  shop_url rows.
	 * @param array<int|string,array<string,mixed>> $shops shop rows by id.
	 * @param string                         $host  Lower-case host.
	 * @param string                         $path  Path with a slash at both ends.
	 */
	private static function match( array $urls, array $shops, string $host, string $path ): ?int {
		$hosts = array( $host, (string) preg_replace( '/:\d+$/', '', $host ) );
		$best  = null;
		$score = -1;
		foreach ( $urls as $url ) {
			$shop    = $shops[ (int) $url['id_shop'] ] ?? null;
			$usable  = 1 === (int) $url['active'] && null !== $shop && 1 === (int) $shop['active'] && 1 !== (int) ( $shop['deleted'] ?? 0 );
			$domains = array( strtolower( (string) $url['domain'] ), strtolower( (string) $url['domain_ssl'] ) );
			$folder  = '/' . trim( trim( (string) $url['physical_uri'], '/' ) . '/' . trim( (string) $url['virtual_uri'], '/' ), '/' ) . '/';
			$folder  = '//' === $folder ? '/' : $folder;
			if ( ! $usable || array() === array_intersect( $hosts, $domains ) || ! str_starts_with( $path, $folder ) ) {
				continue;
			}
			// Longer folder first; on equal folders the main URL.
			$rank = strlen( $folder ) * 2 + (int) $url['main'];
			if ( $rank > $score ) {
				$score = $rank;
				$best  = (int) $url['id_shop'];
			}
		}

		return $best;
	}

	/**
	 * Current shop.
	 */
	public function shop_id(): int {
		return $this->shop_id;
	}

	/**
	 * Group of the current shop.
	 */
	public function shop_group_id(): int {
		return $this->shop_group_id;
	}

	/**
	 * Whether the shops of the group share customer accounts.
	 */
	public function share_customer(): bool {
		return $this->share['share_customer'];
	}

	/**
	 * Whether the shops of the group share orders.
	 */
	public function share_order(): bool {
		return $this->share['share_order'];
	}

	/**
	 * Whether the shops of the group share stock.
	 */
	public function share_stock(): bool {
		return $this->share['share_stock'];
	}
}
