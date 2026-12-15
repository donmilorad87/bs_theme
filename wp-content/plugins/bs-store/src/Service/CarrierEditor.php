<?php
/**
 * Saving a carrier from the carrier editor.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Carrier;

/**
 * An edit of a carrier that orders already use is saved as a new row with the same id_reference, and the old row is
 * soft-deleted, so the old orders keep showing the carrier and prices they were placed with.
 */
final class CarrierEditor {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings (the default carrier follows a copied carrier).
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * The carrier to save: the posted values over the saved row. It has no id when it must be saved as a copy.
	 *
	 * @param Carrier|null        $current Saved carrier being edited, null for a new one.
	 * @param array<string,mixed> $values  Posted columns.
	 */
	public function build( ?Carrier $current, array $values ): Carrier {
		if ( null === $current ) {
			return new Carrier( $values + array( 'position' => Carrier::next_position() ) );
		}
		$row = $values + $current->to_array();
		if ( $current->is_used() ) {
			unset( $row['id_carrier'] );
		}

		return new Carrier( $row );
	}

	/**
	 * Saves the carrier from build() with its ranges, zones and customer groups.
	 *
	 * @param Carrier|null                                                               $current   Saved carrier being edited, null for a new one.
	 * @param Carrier                                                                    $carrier   Result of build(), already validated.
	 * @param array<int,array{delimiter1:float,delimiter2:float,prices:array<int,float>}> $ranges    Result of ranges().
	 * @param int[]                                                                      $zone_ids  Zones served.
	 * @param int[]                                                                      $group_ids Customer groups allowed.
	 */
	public function save( ?Carrier $current, Carrier $carrier, array $ranges, array $zone_ids, array $group_ids ): bool {
		$is_new  = 0 === $carrier->id();
		$is_copy = $is_new && null !== $current;
		if ( ! $carrier->save() ) {
			return false;
		}
		$done = true;
		if ( $is_new && ! $is_copy ) {
			$carrier->set( 'id_reference', $carrier->id() );
			$done = $carrier->save();
		}
		if ( $is_copy ) {
			// The new row is saved first, so a failure here never leaves the shop without the carrier.
			$done = $current->delete() && $done;
			if ( (string) $current->id() === $this->config->get( 'BS_CARRIER_DEFAULT' ) ) {
				$done = $this->config->set( 'BS_CARRIER_DEFAULT', (string) $carrier->id() ) && $done;
			}
		}
		// A free carrier keeps no prices, as in thirty bees.
		$done = $carrier->save_ranges( 1 === $carrier->get( 'is_free' ) ? array() : $ranges ) && $done;
		$done = Association::replace( 'carrier_zone', 'id_carrier', $carrier->id(), 'id_zone', $zone_ids ) && $done;

		return Association::replace( 'carrier_group', 'id_carrier', $carrier->id(), 'id_group', $group_ids ) && $done;
	}

	/**
	 * Reads the ranges × zones grid of the editor.
	 *
	 * @param array<int,string>              $from     Lower limit of each range column.
	 * @param array<int,string>              $to       Upper limit of each range column.
	 * @param array<int,array<int,string>>   $fees     Zone id => price of each range column.
	 * @param int[]                          $zone_ids Ticked zones; prices of other zones are ignored.
	 * @return array{ranges:array<int,array{delimiter1:float,delimiter2:float,prices:array<int,float>}>,error:string}
	 *         error: '' | range_missing | range_order | range_overlap | price_missing.
	 */
	public static function ranges( array $from, array $to, array $fees, array $zone_ids ): array {
		$ranges = array();
		foreach ( $from as $i => $lower ) {
			$upper = $to[ $i ] ?? '';
			if ( '' === trim( $lower ) && '' === trim( $upper ) ) {
				continue;
			}
			$range = array(
				'delimiter1' => self::number( $lower ),
				'delimiter2' => self::number( $upper ),
				'prices'     => array(),
			);
			if ( null === $range['delimiter1'] || null === $range['delimiter2'] || $range['delimiter1'] < 0 || $range['delimiter1'] >= $range['delimiter2'] ) {
				return self::grid_error( 'range_order' );
			}
			foreach ( $zone_ids as $zone_id ) {
				$price = self::number( $fees[ $zone_id ][ $i ] ?? '' );
				if ( null === $price || $price < 0 ) {
					return self::grid_error( 'price_missing' );
				}
				$range['prices'][ $zone_id ] = $price;
			}
			$ranges[] = $range;
		}
		if ( array() === $ranges ) {
			return self::grid_error( 'range_missing' );
		}
		usort( $ranges, static fn( array $a, array $b ): int => $a['delimiter1'] <=> $b['delimiter1'] );
		for ( $i = 1, $count = count( $ranges ); $i < $count; $i++ ) {
			if ( $ranges[ $i ]['delimiter1'] < $ranges[ $i - 1 ]['delimiter2'] ) {
				return self::grid_error( 'range_overlap' );
			}
		}

		return array(
			'ranges' => $ranges,
			'error'  => '',
		);
	}

	/**
	 * A typed number (decimal comma accepted), or null when it is not one.
	 *
	 * @param string $text Typed value.
	 */
	private static function number( string $text ): ?float {
		$text = str_replace( ',', '.', trim( $text ) );

		return is_numeric( $text ) ? (float) $text : null;
	}

	/**
	 * Result of ranges() for a grid that cannot be saved.
	 *
	 * @param string $error Error code.
	 * @return array{ranges:array<int,array{delimiter1:float,delimiter2:float,prices:array<int,float>}>,error:string}
	 */
	private static function grid_error( string $error ): array {
		return array(
			'ranges' => array(),
			'error'  => $error,
		);
	}
}
