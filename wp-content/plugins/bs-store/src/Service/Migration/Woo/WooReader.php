<?php
/**
 * Reads a WooCommerce shop as rows of our tables, step by step (see SourceReader).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Migration\IdMap;
use BlazingSun\Store\Service\Migration\SourceReader;
use wpdb;

/**
 * Holds what every builder needs: the source, the id map, the shop's tax and unit settings, and lookups of our own
 * rows (countries, states, currencies, order states, groups). The rows themselves are built by WooShipping
 * (zones, taxes, carriers, settings), WooCatalog (catalogue) and WooSales (customers, coupons, orders).
 */
final class WooReader implements SourceReader {

	/** @var array<string,mixed>|null shop settings of the source, read once per request */
	private ?array $context = null;

	/** @var array<string,array<string,int>> lookups of our rows, read once per request */
	private array $lookups = array();

	/** @var array<string,mixed> values worked out once per request (product batches, attribute scan) */
	private array $memo = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db       Our database.
	 * @param WooSource     $woo      Source.
	 * @param IdMap         $map      Id map.
	 * @param Configuration $config   Our settings.
	 * @param string        $source   Import key (rows of the id map).
	 * @param bool          $dry      Dry run.
	 * @param bool          $settings Also copy the shop settings.
	 * @param string[]      $names    Setting names of our settings screens.
	 */
	public function __construct(
		public readonly wpdb $db,
		public readonly WooSource $woo,
		public readonly IdMap $map,
		public readonly Configuration $config,
		public readonly string $source,
		public readonly bool $dry,
		public readonly bool $settings,
		public readonly array $names = array()
	) {}

	/**
	 * Steps; the settings step only when asked for.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function steps(): array {
		$steps = WooPlan::steps();
		if ( ! $this->settings ) {
			unset( $steps['configuration'] );
		}

		return $steps;
	}

	/**
	 * Rows of a step.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $table Step.
	 * @param array<string,mixed> $step  Step options.
	 * @param int                 $limit Items.
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	public function rows( array $state, string $table, array $step, int $limit ): array {
		$offset = (int) $state['offset'];
		foreach ( array( new WooShipping( $this ), new WooCatalog( $this ), new WooSales( $this ) ) as $builder ) {
			$out = $builder->rows( $table, $offset, $limit );
			if ( null !== $out ) {
				return $out;
			}
		}

		return array( array(), 0 );
	}

	/**
	 * A slice of a full list: [rows of the slice, items read].
	 *
	 * @param array<int,array<string,mixed>> $all    Every row.
	 * @param int                            $offset Offset.
	 * @param int                            $limit  Items.
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	public static function slice( array $all, int $offset, int $limit ): array {
		$part = array_slice( array_values( $all ), $offset, $limit );

		return array( $part, count( $part ) );
	}

	/**
	 * Rows made per source item: [rows, items read].
	 *
	 * @param array<int,mixed> $items Items read.
	 * @param callable         $build Item → rows.
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	public static function each( array $items, callable $build ): array {
		$rows = array();
		foreach ( $items as $item ) {
			array_push( $rows, ...$build( $item ) );
		}

		return array( $rows, count( $items ) );
	}

	/**
	 * A value worked out once per request.
	 *
	 * @param string   $key  Key.
	 * @param callable $make Makes the value.
	 * @return mixed
	 */
	public function memo( string $key, callable $make ): mixed {
		if ( ! array_key_exists( $key, $this->memo ) ) {
			$this->memo[ $key ] = $make();
		}

		return $this->memo[ $key ];
	}

	/**
	 * Our currency for a code: one we had, or the one the import added.
	 *
	 * @param string $iso Currency code.
	 */
	public function currency( string $iso ): int {
		return max( $this->our_id( 'currency', $iso ), $this->ours( 'currency', strtoupper( $iso ) ) );
	}

	/**
	 * Our id of a row this import made earlier; 0 when it was not made (and during a dry run).
	 *
	 * @param string $entity Table.
	 * @param string $old    Source id.
	 */
	public function ours( string $entity, string $old ): int {
		return (int) $this->map->get( $entity, $old );
	}

	/**
	 * A GMT date of the source as a date of this site; the empty date stays empty.
	 *
	 * @param string $gmt GMT date.
	 */
	public static function local( string $gmt ): string {
		return '' === $gmt || str_starts_with( $gmt, '0000' ) ? WooMap::NO_DATE : get_date_from_gmt( $gmt );
	}

	/**
	 * Shop settings of the source used while mapping (read once).
	 *
	 * @return array<string,mixed>
	 */
	public function context(): array {
		if ( null !== $this->context ) {
			return $this->context;
		}
		$o      = array( $this->woo, 'option' );
		$base   = explode( ':', (string) $o( 'woocommerce_default_country' ) . ':' );
		$taxes  = 'yes' === $o( 'woocommerce_calc_taxes' );
		$weight = (string) $o( 'woocommerce_weight_unit' );
		$size   = (string) $o( 'woocommerce_dimension_unit' );
		$rates  = array();
		$all    = $this->woo->tax_rates();
		foreach ( $all as $rate ) {
			$rates[] = array(
				'country'  => (string) $rate['tax_rate_country'],
				'state'    => (string) $rate['tax_rate_state'],
				'rate'     => (string) $rate['tax_rate'],
				'priority' => (string) $rate['tax_rate_priority'],
				'compound' => (string) $rate['tax_rate_compound'],
				'class'    => (string) $rate['tax_rate_class'],
				'order'    => (string) $rate['tax_rate_order'],
			);
		}
		$our_weight    = $this->settings ? $weight : (string) $this->config->get( 'BS_WEIGHT_UNIT', 'kg' );
		$this->context = array(
			'taxes'      => $taxes,
			'incl'       => $taxes && 'yes' === $o( 'woocommerce_prices_include_tax' ),
			'country'    => $base[0],
			'state'      => $base[1],
			'rates'      => $rates,
			'tax_rates'  => $all,
			'classes'    => $this->woo->tax_classes(),
			'currency'   => (string) $o( 'woocommerce_currency' ),
			'weight'     => array( $weight, 'lb' === $our_weight ? 'lbs' : $our_weight ),
			'size'       => array( $size, $this->settings ? $size : (string) $this->config->get( 'BS_DIMENSION_UNIT', 'cm' ) ),
			'ship_class' => (string) $o( 'woocommerce_shipping_tax_class' ),
			'uploads'    => '' !== (string) $o( 'upload_url_path' ) ? (string) $o( 'upload_url_path' ) : rtrim( (string) $o( 'siteurl' ), '/' ) . '/wp-content/uploads',
		);

		return $this->context;
	}

	/**
	 * Our id of a row found by a code (country by ISO code, …); 0 when we have none.
	 *
	 * @param string $kind country | state (key "<id_country>:<iso>") | currency | order_state (key BS_OS_*) | logable (order state id).
	 * @param string $key  Code.
	 */
	public function our_id( string $kind, string $key ): int {
		if ( ! isset( $this->lookups[ $kind ] ) ) {
			$this->lookups[ $kind ] = $this->lookup( $kind );
		}

		return (int) ( $this->lookups[ $kind ][ strtoupper( $key ) ] ?? 0 );
	}

	/**
	 * One lookup list.
	 *
	 * @param string $kind Kind.
	 * @return array<string,int>
	 */
	private function lookup( string $kind ): array {
		$t = fn( string $table ): string => $this->db->prefix . 'bs_store_' . $table;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; one read per request.
		$rows = match ( $kind ) {
			'country'  => $this->db->get_results( $this->db->prepare( 'SELECT UPPER(iso_code) AS k, id_country AS v FROM %i', $t( 'country' ) ), ARRAY_A ),
			'state'    => $this->db->get_results( $this->db->prepare( "SELECT CONCAT(id_country, ':', UPPER(iso_code)) AS k, id_state AS v FROM %i", $t( 'state' ) ), ARRAY_A ),
			'currency' => $this->db->get_results( $this->db->prepare( 'SELECT UPPER(iso_code) AS k, id_currency AS v FROM %i WHERE deleted = 0', $t( 'currency' ) ), ARRAY_A ),
			'logable'  => $this->db->get_results( $this->db->prepare( 'SELECT id_order_state AS k, logable AS v FROM %i', $t( 'order_state' ) ), ARRAY_A ),
			default    => array(),
		};
		// phpcs:enable
		$out = array_map( 'intval', array_column( is_array( $rows ) ? $rows : array(), 'v', 'k' ) );
		if ( 'order_state' === $kind ) {
			foreach ( array( 'BS_OS_BANKWIRE', 'BS_OS_COD_VALIDATION', 'BS_OS_PAYPAL', 'BS_OS_PAYMENT', 'BS_OS_DELIVERED', 'BS_OS_CANCELED', 'BS_OS_REFUND', 'BS_OS_ERROR' ) as $name ) {
				$out[ $name ] = (int) $this->config->get( $name, '0' );
			}
		}

		return $out;
	}

	/**
	 * Our country and state of a WooCommerce address: [id_country, id_state].
	 *
	 * @param string $country Country code.
	 * @param string $state   State code.
	 * @return array{0:int,1:int}
	 */
	public function place( string $country, string $state ): array {
		$id = $this->our_id( 'country', $country );

		return array( $id, '' === $state || 0 === $id ? 0 : $this->our_id( 'state', $id . ':' . $state ) );
	}

	/**
	 * Our setting as an int.
	 *
	 * @param string $name Setting.
	 */
	public function setting( string $name ): int {
		return (int) $this->config->get( $name, '0' );
	}

	/**
	 * Our home category (the parent of the top categories).
	 */
	public function home_category(): int {
		$id = $this->setting( 'BS_HOME_CATEGORY' );
		if ( $id > 0 ) {
			return $id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT id_category FROM %i WHERE is_root_category = 1 ORDER BY id_category LIMIT 1', $this->db->prefix . 'bs_store_category' ) );
	}

	/**
	 * The tax rules group made for a WooCommerce tax class (0 for none or when taxes are off).
	 *
	 * @param string $tax_class Tax class slug ('' = standard).
	 */
	public function tax_group( string $tax_class ): int {
		return $this->context()['taxes'] ? $this->ours( 'tax_rules_group', 'class:' . $tax_class ) : 0;
	}

	/**
	 * Our id of a customer: a registered customer by user id, a guest by e-mail.
	 *
	 * @param int    $user_id User id (0 = guest).
	 * @param string $email   E-mail address.
	 */
	public function customer( int $user_id, string $email ): int {
		return $user_id > 0 ? $this->ours( 'customer', (string) $user_id ) : $this->ours( 'customer', 'g:' . strtolower( $email ) );
	}
}
