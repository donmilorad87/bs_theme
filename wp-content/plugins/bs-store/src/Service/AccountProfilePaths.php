<?php
/**
 * "My account" pages as sections of the theme's profile page: /profile/orders/12/ <-> my-account/order?id_order=12.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure mapping both ways. Personal information ("identity") is the theme's own profile section; the store adds its
 * fields to it, so it has no store route here.
 */
final class AccountProfilePaths {

	/** Profile section => route of its list page, icon (theme's ProfileSections::ICONS), position. */
	public const SECTIONS = array(
		'orders'       => array( 'account_orders', 'box', 20 ),
		'addresses'    => array( 'account_addresses', 'map-pin', 30 ),
		'credit-slips' => array( 'account_slips', 'receipt', 40 ),
		'returns'      => array( 'account_returns', 'return', 45 ),
		'vouchers'     => array( 'account_vouchers', 'tag', 50 ),
	);

	/**
	 * Profile path and remaining query arguments of a store account page.
	 *
	 * @param string               $section AccountPages section ('', orders, order, addresses, address, identity, …).
	 * @param array<string,scalar> $args    Query arguments (id_order, id_address, back, bs_store_notice, …).
	 * @return array{0:string,1:array<string,scalar>}
	 */
	public static function to_profile( string $section, array $args ): array {
		$id_order   = absint( $args['id_order'] ?? 0 );
		$id_address = absint( $args['id_address'] ?? 0 );
		unset( $args['id_order'], $args['id_address'] );

		$path = match ( $section ) {
			'order'   => 'orders' . ( $id_order > 0 ? '/' . $id_order : '' ),
			'address' => 'addresses/' . ( $id_address > 0 ? (string) $id_address : 'new' ),
			default   => $section,
		};

		return array( $path, $args );
	}

	/**
	 * Store route and ids of a profile section path; null when the store has no such page.
	 *
	 * @param string            $section Profile section.
	 * @param array<int,string> $rest    Path segments after the section.
	 * @return array{0:string,1:int,2:int}|null Route, id_order, id_address.
	 */
	public static function from_profile( string $section, array $rest ): ?array {
		if ( ! isset( self::SECTIONS[ $section ] ) || count( $rest ) > 1 ) {
			return null;
		}
		$list = self::SECTIONS[ $section ][0];
		if ( array() === $rest ) {
			return array( $list, 0, 0 );
		}
		$id = 1 === preg_match( '/^[1-9][0-9]{0,9}$/', $rest[0] ) ? (int) $rest[0] : 0;

		return match ( true ) {
			'orders' === $section && $id > 0                              => array( 'account_order', $id, 0 ),
			'addresses' === $section && ( $id > 0 || 'new' === $rest[0] ) => array( 'account_address', 0, $id ),
			default                                                       => null,
		};
	}
}
