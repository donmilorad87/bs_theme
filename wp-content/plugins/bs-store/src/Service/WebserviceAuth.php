<?php
/**
 * Webservice keys: creating them, reading them from a request and deciding what a key may do.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\WebserviceAccount;
use BlazingSun\Store\Model\WebservicePermission;

/**
 * A key is 32 random characters; only its SHA-256 hash is stored. A random key that long needs no salt or slow hash.
 */
final class WebserviceAuth {

	/**
	 * A new key.
	 */
	public static function generate_key(): string {
		return strtoupper( bin2hex( random_bytes( 16 ) ) );
	}

	/**
	 * Stored form of a key.
	 *
	 * @param string $key Key.
	 */
	public static function hash_key( string $key ): string {
		return hash( 'sha256', $key );
	}

	/**
	 * The key a request sent: the user name of HTTP Basic (as thirty bees clients send it), else the X-BS-Store-Key header.
	 *
	 * @param string $authorization Authorization header.
	 * @param string $key_header    X-BS-Store-Key header.
	 */
	public static function key_from_headers( string $authorization, string $key_header ): string {
		if ( 1 === preg_match( '/^Basic\s+([A-Za-z0-9+\/=]+)\s*$/i', $authorization, $found ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic is base64 by definition.
			$pair = base64_decode( $found[1], true );

			return false === $pair ? '' : trim( explode( ':', $pair, 2 )[0] );
		}

		return trim( $key_header );
	}

	/**
	 * The account of a key: whether it is active and what it may do. Null for an unknown key.
	 *
	 * @param string $key Key from the request.
	 * @return array{active:int,permissions:array<string,string[]>}|null
	 */
	public static function account( string $key ): ?array {
		if ( '' === $key ) {
			return null;
		}
		$hash = self::hash_key( $key );
		$rows = WebserviceAccount::paginate(
			array(
				'where'    => array( 'key_hash' => $hash ),
				'per_page' => 1,
			)
		)['rows'];
		// The lookup uses the index; the comparison that decides is constant-time.
		if ( ! isset( $rows[0] ) || ! hash_equals( (string) $rows[0]->get( 'key_hash' ), $hash ) ) {
			return null;
		}

		return array(
			'active'      => (int) $rows[0]->get( 'active' ),
			'permissions' => WebservicePermission::grid( $rows[0]->id() ),
		);
	}

	/**
	 * Whether a request may go ahead.
	 *
	 * @param bool                                                    $enabled  BS_WEBSERVICE is on.
	 * @param string                                                  $key      Key from the request.
	 * @param array{active:int,permissions:array<string,string[]>}|null $account Account of the key.
	 * @param string                                                  $resource_name Resource name.
	 * @param string                                                  $method   HTTP method.
	 * @return string '' when allowed, else disabled | no_key | bad_key | forbidden.
	 */
	public static function decide( bool $enabled, string $key, ?array $account, string $resource_name, string $method ): string {
		$method = strtoupper( $method );
		$method = 'HEAD' === $method ? 'GET' : $method;

		return match ( true ) {
			! $enabled                    => 'disabled',
			'' === $key                   => 'no_key',
			null === $account, 1 !== $account['active'] => 'bad_key',
			! in_array( $method, $account['permissions'][ $resource_name ] ?? array(), true ) => 'forbidden',
			default                       => '',
		};
	}
}
