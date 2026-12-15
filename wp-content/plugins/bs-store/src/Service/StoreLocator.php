<?php
/**
 * Our stores page (thirty bees' store locator): opening hours and map markers of the physical stores.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure helpers; StorefrontPages::stores() reads the rows and settings.
 */
final class StoreLocator {

	/** Days of a week of opening hours. */
	private const DAYS = 7;

	/**
	 * Opening hours, Monday first: typed one line per day, or the JSON list a thirty bees import brings.
	 *
	 * @param string $hours Store hours column.
	 * @return array<int,array{day:string,hours:string}> Seven rows; none when no day has hours.
	 */
	public static function hours( string $hours ): array {
		$decoded = json_decode( $hours, true );
		$lines   = is_array( $decoded ) ? array_values( $decoded ) : preg_split( '/\r\n|\r|\n/', $hours );
		$lines   = array_map( static fn( $line ): string => is_scalar( $line ) ? trim( (string) $line ) : '', (array) $lines );
		if ( array() === array_filter( $lines, static fn( string $line ): bool => '' !== $line ) ) {
			return array();
		}
		$names = array(
			__( 'Monday', 'bs-store' ),
			__( 'Tuesday', 'bs-store' ),
			__( 'Wednesday', 'bs-store' ),
			__( 'Thursday', 'bs-store' ),
			__( 'Friday', 'bs-store' ),
			__( 'Saturday', 'bs-store' ),
			__( 'Sunday', 'bs-store' ),
		);
		$rows  = array();
		for ( $day = 0; $day < self::DAYS; $day++ ) {
			$rows[] = array(
				'day'   => $names[ $day ],
				'hours' => '' !== ( $lines[ $day ] ?? '' ) ? $lines[ $day ] : __( 'Closed', 'bs-store' ),
			);
		}

		return $rows;
	}

	/**
	 * Map markers of the stores that have a real position.
	 *
	 * @param array<int,array{name:string,latitude:string|float,longitude:string|float,address:string}> $stores Stores.
	 * @return array<int,array{name:string,lat:float,lng:float,address:string}>
	 */
	public static function markers( array $stores ): array {
		$markers = array();
		foreach ( $stores as $store ) {
			$lat = (float) $store['latitude'];
			$lng = (float) $store['longitude'];
			if ( ( 0.0 === $lat && 0.0 === $lng ) || abs( $lat ) > 90 || abs( $lng ) > 180 ) {
				continue;
			}
			$markers[] = array(
				'name'    => (string) $store['name'],
				'lat'     => $lat,
				'lng'     => $lng,
				'address' => (string) $store['address'],
			);
		}

		return $markers;
	}
}
