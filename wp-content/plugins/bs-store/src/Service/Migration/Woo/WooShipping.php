<?php
/**
 * WooCommerce shipping zones, taxes, carriers and shop settings as rows of our tables.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

/**
 * Zones: one zone of ours per WooCommerce zone; its countries move into it (a country belongs to one zone here). Our
 * carriers that served a moved country keep serving it: they get the new zone with the same prices. The methods of
 * "everywhere else" (zone 0) serve every zone the import did not make.
 */
final class WooShipping {

	/**
	 * Constructor.
	 *
	 * @param WooReader $r Reader.
	 */
	public function __construct( private readonly WooReader $r ) {}

	/**
	 * Rows of a step; null when the step is not one of these.
	 *
	 * @param string $table  Step.
	 * @param int    $offset Offset.
	 * @param int    $limit  Items.
	 * @return array{0:array<int,array<string,mixed>>,1:int}|null
	 */
	public function rows( string $table, int $offset, int $limit ): ?array {
		$all = match ( $table ) {
			'zone'            => $this->zones(),
			'country'         => $this->countries(),
			'currency'        => $this->currency(),
			'tax'             => $this->taxes(),
			'tax_rules_group' => $this->groups(),
			'tax_rule'        => $this->rules(),
			'carrier'         => $this->carriers(),
			'carrier_zone'    => $this->carrier_zones(),
			'range_price'     => $this->ranges(),
			'delivery'        => $this->deliveries(),
			'configuration'   => $this->configuration(),
			default           => null,
		};

		return null === $all ? null : WooReader::slice( $all, $offset, $limit );
	}

	/**
	 * Zones.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function zones(): array {
		$locations = $this->r->woo->zone_locations();
		$out       = array();
		foreach ( $this->r->woo->zones() as $zone ) {
			$problems = array();
			foreach ( $locations[ (int) $zone['zone_id'] ] ?? array() as [ $code, $type ] ) {
				if ( 'country' !== $type ) {
					/* translators: 1: zone, 2: location (region, postcode or continent). */
					$problems[] = sprintf( __( 'Zone %1$s: %2$s cannot be copied; zones here hold whole countries. Add its countries by hand if needed.', 'bs-store' ), (string) $zone['zone_name'], $type . ' ' . $code );
				}
			}
			$out[] = array(
				'id_zone'   => (int) $zone['zone_id'],
				'name'      => (string) $zone['zone_name'],
				'active'    => 1,
				'_problems' => $problems,
			);
		}

		return $out;
	}

	/**
	 * Country code → WooCommerce zone id, first zone wins.
	 *
	 * @return array<string,int>
	 */
	private function zone_of_country(): array {
		$locations = $this->r->woo->zone_locations();
		$out       = array();
		foreach ( $this->r->woo->zones() as $zone ) {
			foreach ( $locations[ (int) $zone['zone_id'] ] ?? array() as [ $code, $type ] ) {
				if ( 'country' === $type && ! isset( $out[ strtoupper( $code ) ] ) ) {
					$out[ strtoupper( $code ) ] = (int) $zone['zone_id'];
				}
			}
		}

		return $out;
	}

	/**
	 * Countries moved into the zones.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function countries(): array {
		$out = array();
		foreach ( $this->zone_of_country() as $iso => $zone ) {
			$row = array(
				'id_country' => $iso,
				'iso_code'   => $iso,
				'id_zone'    => $zone,
			);
			if ( 0 === $this->r->our_id( 'country', $iso ) ) {
				/* translators: %s: country code. */
				$row['_skip'] = sprintf( __( 'Country %s is not in the store’s country list.', 'bs-store' ), $iso );
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * The shop currency, when we do not have it yet.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function currency(): array {
		$iso = strtoupper( (string) $this->r->context()['currency'] );
		if ( '' === $iso || $this->r->our_id( 'currency', $iso ) > 0 ) {
			return array();
		}

		return array(
			array(
				'id_currency'     => $iso,
				'iso_code'        => $iso,
				'name'            => $iso,
				'sign'            => $iso,
				'conversion_rate' => 1,
				'decimals'        => 1,
				'decimal_places'  => (int) $this->r->woo->option( 'woocommerce_price_num_decimals' ),
				'active'          => 1,
				'deleted'         => 0,
				/* translators: %s: currency code. */
				'_problems'       => array( sprintf( __( 'Currency %s was added with exchange rate 1; check its sign and rate on the Currencies page.', 'bs-store' ), $iso ) ),
			),
		);
	}

	/**
	 * Taxes: one per WooCommerce tax rate.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function taxes(): array {
		$out = array();
		foreach ( $this->r->context()['tax_rates'] as $rate ) {
			$name  = (string) $rate['tax_rate_name'];
			$out[] = array(
				'id_tax'  => (int) $rate['tax_rate_id'],
				'name'    => '' !== $name ? $name : trim( $rate['tax_rate_country'] . ' ' . (float) $rate['tax_rate'] . '%' ),
				'rate'    => (float) $rate['tax_rate'],
				'active'  => 1,
				'deleted' => 0,
			);
		}

		return $out;
	}

	/**
	 * Tax rules groups: one per tax class.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function groups(): array {
		$out = array();
		$now = current_time( 'mysql' );
		foreach ( $this->r->context()['classes'] as $slug => $name ) {
			$out[] = array(
				'id_tax_rules_group' => 'class:' . $slug,
				'name'               => $name,
				'active'             => 1,
				'deleted'            => 0,
				'date_add'           => $now,
				'date_upd'           => $now,
			);
		}

		return $out;
	}

	/**
	 * Tax rules: a rate in its class's group, one rule per postcode range.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rules(): array {
		$out = array();
		foreach ( $this->r->context()['tax_rates'] as $rate ) {
			[ $country, $state ] = $this->r->place( (string) $rate['tax_rate_country'], (string) $rate['tax_rate_state'] );
			$codes               = WooMap::postcodes( $rate['postcodes'] );
			$problems            = $codes['problems'];
			if ( array() !== $rate['cities'] ) {
				/* translators: %s: tax rate name. */
				$problems[] = sprintf( __( 'Tax rate %s is limited to cities; it was copied for the whole country or region.', 'bs-store' ), (string) $rate['tax_rate_name'] );
			}
			$skip = '';
			if ( '' === (string) $rate['tax_rate_country'] ) {
				/* translators: %s: tax rate name. */
				$skip = sprintf( __( 'Tax rate %s applies to every country: add it for the countries you need on the tax rules page.', 'bs-store' ), (string) $rate['tax_rate_name'] );
			} elseif ( 0 === $country ) {
				/* translators: %s: country code. */
				$skip = sprintf( __( 'Country %s is not in the store’s country list.', 'bs-store' ), (string) $rate['tax_rate_country'] );
			}
			foreach ( $codes['ranges'] as $n => [ $from, $to ] ) {
				$out[] = array(
					'id_tax_rule'  => 'r' . $rate['tax_rate_id'] . ':' . $n,
					'id_tax'       => (int) $rate['tax_rate_id'],
					'zipcode_from' => $from,
					'zipcode_to'   => $to,
					'behavior'     => WooMap::behavior( (string) $rate['tax_rate_compound'] ),
					'description'  => (string) $rate['tax_rate_name'],
					'_ours'        => array(
						'id_tax_rules_group' => $this->r->ours( 'tax_rules_group', 'class:' . $rate['tax_rate_class'] ),
						'id_country'         => $country,
						'id_state'           => $state,
					),
					'_problems'    => 0 === $n ? $problems : array(),
					'_skip'        => $skip,
				);
			}
		}

		return $out;
	}

	/**
	 * Methods of the zones as carriers, with their ranges and zones: instance id => [method row, carrier].
	 *
	 * @return array<int,array{0:array<string,mixed>,1:array<string,mixed>}>
	 */
	private function methods(): array {
		$out = array();
		foreach ( $this->r->woo->zone_methods() as $method ) {
			$out[ (int) $method['instance_id'] ] = array( $method, WooMap::carrier( (string) $method['method_id'], array_map( 'strval', array_filter( $method['settings'], 'is_scalar' ) ) ) );
		}

		return $out;
	}

	/**
	 * Carriers.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function carriers(): array {
		$class = $this->r->context()['ship_class'];
		$out   = array();
		foreach ( $this->methods() as $id => [ $method, $carrier ] ) {
			if ( null === $carrier['row'] ) {
				$out[] = array(
					'id_carrier' => $id,
					'_skip'      => implode( ' ', $carrier['problems'] ),
				);
				continue;
			}
			$row = $carrier['row'] + array(
				'id_carrier'   => $id,
				'id_reference' => $id,
				'position'     => (int) $method['method_order'],
				'url'          => '',
				'_ours'        => array( 'id_tax_rules_group' => $carrier['taxed'] ? $this->r->tax_group( 'inherit' === $class ? '' : $class ) : 0 ),
				'_problems'    => $carrier['problems'],
			);
			if ( '1' !== (string) $method['is_enabled'] ) {
				$row['active'] = 0;
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Our zones a WooCommerce zone stands for: its own zone, or for zone 0 every zone the import did not make.
	 *
	 * @param int $zone WooCommerce zone id.
	 * @return array<int,array{0:string,1:int}> [column of the row, value]: id_zone with the source id, or _ours with ours.
	 */
	private function our_zones( int $zone ): array {
		if ( $zone > 0 ) {
			return array( array( 'id_zone', $zone ) );
		}
		$made = array();
		foreach ( $this->r->woo->zones() as $row ) {
			$made[] = $this->r->ours( 'zone', (string) $row['zone_id'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$all = array_map( 'intval', (array) $this->r->db->get_col( $this->r->db->prepare( 'SELECT id_zone FROM %i WHERE active = 1', $this->r->db->prefix . 'bs_store_zone' ) ) );

		return array_map( static fn( int $id ): array => array( '_ours', $id ), array_values( array_diff( $all, $made ) ) );
	}

	/**
	 * Carrier ↔ zone links, and the new zones for our carriers that served a moved country.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function carrier_zones(): array {
		$out = array();
		foreach ( $this->methods() as $id => [ $method, $carrier ] ) {
			if ( null === $carrier['row'] ) {
				continue;
			}
			foreach ( $this->our_zones( (int) $method['zone_id'] ) as [ $column, $zone ] ) {
				$out[] = '_ours' === $column ? array(
					'id_carrier' => $id,
					'_ours'      => array( 'id_zone' => $zone ),
				) : array(
					'id_carrier' => $id,
					'id_zone'    => $zone,
				);
			}
		}
		foreach ( $this->kept() as [ $carrier, $woo_zone ] ) {
			$out[] = array(
				'id_zone' => $woo_zone,
				'_ours'   => array( 'id_carrier' => $carrier ),
			);
		}

		return $out;
	}

	/**
	 * Price ranges (one per carrier that charges).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function ranges(): array {
		$out = array();
		foreach ( $this->methods() as $id => [ , $carrier ] ) {
			foreach ( null === $carrier['row'] ? array() : $carrier['ranges'] as [ $from, $to ] ) {
				$out[] = array(
					'id_range_price' => $id,
					'id_carrier'     => $id,
					'delimiter1'     => $from,
					'delimiter2'     => $to,
				);
			}
		}

		return $out;
	}

	/**
	 * Prices per zone, and the copied prices of our carriers for the new zones.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function deliveries(): array {
		$out = array();
		foreach ( $this->methods() as $id => [ $method, $carrier ] ) {
			foreach ( null === $carrier['row'] ? array() : $carrier['ranges'] as [ , , $price ] ) {
				foreach ( $this->our_zones( (int) $method['zone_id'] ) as [ $column, $zone ] ) {
					$row   = array(
						'id_delivery'     => 'i' . $id . 'z' . ( '_ours' === $column ? 'o' : '' ) . $zone,
						'id_carrier'      => $id,
						'id_range_price'  => $id,
						'id_range_weight' => 0,
						'id_shop'         => 0,
						'id_shop_group'   => 0,
						'price'           => $price,
					);
					$out[] = '_ours' === $column ? $row + array( '_ours' => array( 'id_zone' => $zone ) ) : $row + array( 'id_zone' => $zone );
				}
			}
		}

		return array_merge( $out, $this->kept_prices() );
	}

	/**
	 * Our carriers (not made by the import) that served a country before the import moved it: [our carrier, WooCommerce zone].
	 *
	 * @return array<int,array{0:int,1:int}>
	 */
	private function kept(): array {
		$out = array();
		foreach ( $this->moved() as [ $old_zone, $woo_zone ] ) {
			foreach ( $this->carriers_of( $old_zone ) as $carrier ) {
				$out[ $carrier . ':' . $woo_zone ] = array( $carrier, $woo_zone );
			}
		}

		return array_values( $out );
	}

	/**
	 * Prices of kept carriers for the new zones (copies of their prices for the old zone).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function kept_prices(): array {
		$out = array();
		foreach ( $this->moved() as [ $old_zone, $woo_zone ] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$rows = $this->r->db->get_results( $this->r->db->prepare( 'SELECT * FROM %i WHERE id_zone = %d', $this->r->db->prefix . 'bs_store_delivery', $old_zone ), ARRAY_A );
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				if ( ! in_array( (int) $row['id_carrier'], $this->carriers_of( $old_zone ), true ) ) {
					continue;
				}
				$out[ $row['id_delivery'] . ':' . $woo_zone ] = array(
					'id_delivery' => 'k' . $row['id_delivery'] . 'z' . $woo_zone,
					'id_zone'     => $woo_zone,
					'price'       => $row['price'],
					'_ours'       => array(
						'id_carrier'      => (int) $row['id_carrier'],
						'id_range_price'  => (int) $row['id_range_price'],
						'id_range_weight' => (int) $row['id_range_weight'],
						'id_shop'         => (int) $row['id_shop'],
						'id_shop_group'   => (int) $row['id_shop_group'],
					),
				);
			}
		}

		return array_values( $out );
	}

	/**
	 * Zones countries were moved out of: [our old zone, WooCommerce zone] (from the id map, so a second run finds them too).
	 *
	 * @return array<int,array{0:int,1:int}>
	 */
	private function moved(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows  = $this->r->db->get_results( $this->r->db->prepare( "SELECT old_id, previous FROM %i WHERE source = %s AND entity = 'country' AND previous IS NOT NULL", $this->r->db->prefix . 'bs_store_import_map', $this->r->source ), ARRAY_A );
		$zones = $this->zone_of_country();
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$previous = json_decode( (string) $row['previous'], true );
			$old      = (int) ( $previous['id_zone'] ?? 0 );
			$woo      = $zones[ (string) $row['old_id'] ] ?? 0;
			if ( $old > 0 && $woo > 0 && $old !== $this->r->ours( 'zone', (string) $woo ) ) {
				$out[ $old . ':' . $woo ] = array( $old, $woo );
			}
		}

		return array_values( $out );
	}

	/**
	 * Our carriers (not made by this import, not deleted) that serve a zone.
	 *
	 * @param int $zone Our zone.
	 * @return int[]
	 */
	private function carriers_of( int $zone ): array {
		$made = array();
		foreach ( array_keys( $this->methods() ) as $id ) {
			$made[] = $this->r->ours( 'carrier', (string) $id );
		}
		$sql = 'SELECT cz.id_carrier FROM %i cz JOIN %i c ON c.id_carrier = cz.id_carrier WHERE cz.id_zone = %d AND c.deleted = 0';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$ids = array_map( 'intval', (array) $this->r->db->get_col( $this->r->db->prepare( $sql, $this->r->db->prefix . 'bs_store_carrier_zone', $this->r->db->prefix . 'bs_store_carrier', $zone ) ) );

		return array_values( array_diff( $ids, $made ) );
	}

	/**
	 * Shop settings (only when asked for), and those left out.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function configuration(): array {
		$names   = array( 'woocommerce_store_address', 'woocommerce_store_address_2', 'woocommerce_store_city', 'woocommerce_store_postcode', 'woocommerce_email_from_address', 'woocommerce_weight_unit', 'woocommerce_dimension_unit', 'woocommerce_calc_taxes', 'woocommerce_manage_stock', 'woocommerce_enable_guest_checkout', 'woocommerce_tax_round_at_subtotal', 'woocommerce_allowed_countries', 'woocommerce_ship_to_countries', 'woocommerce_tax_based_on', 'woocommerce_tax_display_shop', 'woocommerce_tax_display_cart', 'woocommerce_currency_pos', 'woocommerce_price_thousand_sep', 'woocommerce_price_decimal_sep', 'woocommerce_hold_stock_minutes', 'woocommerce_notify_low_stock_amount', 'woocommerce_enable_reviews' );
		$options = array();
		foreach ( $names as $name ) {
			$options[ $name ] = $this->r->woo->option( $name );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$ours                = (array) $this->r->db->get_col( $this->r->db->prepare( 'SELECT DISTINCT name FROM %i', $this->r->db->prefix . 'bs_store_configuration' ) );
		$ours                = array_merge( $ours, $this->r->names );
		$converted           = WooMap::settings( array_filter( $options, static fn( string $value ): bool => '' !== $value ), $ours );
		$context             = $this->r->context();
		[ $country, $state ] = $this->r->place( $context['country'], $context['state'] );
		$ids                 = array(
			'BS_CURRENCY_DEFAULT' => max( $this->r->our_id( 'currency', $context['currency'] ), $this->r->ours( 'currency', strtoupper( $context['currency'] ) ) ),
			'BS_COUNTRY_DEFAULT'  => $country,
			'BS_SHOP_COUNTRY_ID'  => $country,
			'BS_SHOP_STATE_ID'    => $state,
		);
		foreach ( $ids as $name => $id ) {
			if ( in_array( $name, $ours, true ) && ( $id > 0 || 'BS_SHOP_STATE_ID' === $name ) ) {
				$converted['values'][ $name ] = (string) $id;
			}
		}
		$out = array();
		foreach ( $converted['values'] as $name => $value ) {
			$out[] = array(
				'id_configuration' => $name,
				'name'             => $name,
				'value'            => $value,
				'id_shop_group'    => 0,
				'id_shop'          => 0,
			);
		}
		$out[] = array( '_skipped' => $converted['skipped'] );

		return $out;
	}
}
