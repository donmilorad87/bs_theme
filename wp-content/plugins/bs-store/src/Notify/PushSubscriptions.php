<?php
/**
 * Browser subscriptions (Web Push) and app device tokens (FCM) of visitors and customers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use wpdb;

/**
 * One row per endpoint (unique by its SHA-256); a subscription made as a visitor follows the customer once the cart
 * gets one (attach()).
 */
final class PushSubscriptions {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Table name.
	 */
	public function table(): string {
		return $this->db->prefix . 'bs_store_push_subscription';
	}

	/**
	 * Whether a Web Push subscription from a browser is well-formed: an https endpoint and the two keys.
	 *
	 * @param string $endpoint Endpoint.
	 * @param string $p256dh   Public key (base64url, 65 bytes).
	 * @param string $auth     Auth secret (base64url, 16 bytes).
	 */
	public static function valid_webpush( string $endpoint, string $p256dh, string $auth ): bool {
		return 1 === preg_match( '#^https://[a-z0-9.-]+(:\d+)?/\S{1,2000}$#i', $endpoint )
			&& 65 === strlen( Token::unb64( $p256dh ) )
			&& 16 === strlen( Token::unb64( $auth ) );
	}

	/**
	 * Whether an FCM registration token looks right.
	 *
	 * @param string $token Token.
	 */
	public static function valid_fcm( string $token ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9:_\-]{20,4096}$/', $token );
	}

	/**
	 * Saves (or refreshes) a subscription.
	 *
	 * @param array{type:string,endpoint:string,p256dh?:string,auth?:string,id_customer:int,id_cart:int,user_agent?:string} $sub Subscription.
	 * @return int Row id, 0 on failure.
	 */
	public function save( array $sub ): int {
		$hash = hash( 'sha256', $sub['endpoint'] );
		$row  = array(
			'type'          => 'fcm' === $sub['type'] ? 'fcm' : 'webpush',
			'endpoint'      => $sub['endpoint'],
			'endpoint_hash' => $hash,
			'p256dh'        => (string) ( $sub['p256dh'] ?? '' ),
			'auth'          => (string) ( $sub['auth'] ?? '' ),
			'id_customer'   => $sub['id_customer'],
			'id_cart'       => $sub['id_cart'],
			'user_agent'    => mb_substr( (string) ( $sub['user_agent'] ?? '' ), 0, 255 ),
			'active'        => 1,
			'date_upd'      => current_time( 'mysql', true ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$id = (int) $this->db->get_var( $this->db->prepare( 'SELECT id_push_subscription FROM %i WHERE endpoint_hash = %s', $this->table(), $hash ) );
		if ( $id > 0 ) {
			// A visitor's cart id or customer is never cleared by a later save without one.
			$row = array_filter( $row, static fn( $value, string $key ): bool => ! in_array( $key, array( 'id_customer', 'id_cart' ), true ) || (int) $value > 0, ARRAY_FILTER_USE_BOTH );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			return false === $this->db->update( $this->table(), $row, array( 'id_push_subscription' => $id ) ) ? 0 : $id;
		}
		$row['date_add'] = $row['date_upd'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( false === $this->db->insert( $this->table(), $row ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost subscription must leave a trace.
			error_log( '[bs-store] Saving a push subscription failed: ' . $this->db->last_error );
			return 0;
		}

		return (int) $this->db->insert_id;
	}

	/**
	 * Active subscriptions of a customer or a cart.
	 *
	 * @param int $id_customer Customer (0 = none).
	 * @param int $id_cart     Cart (0 = none).
	 * @return array<int,array<string,mixed>> Rows with id, type, endpoint, p256dh, auth.
	 */
	public function of( int $id_customer, int $id_cart ): array {
		if ( $id_customer <= 0 && $id_cart <= 0 ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_push_subscription AS id, type, endpoint, p256dh, auth FROM %i WHERE active = 1 AND ((id_customer > 0 AND id_customer = %d) OR (id_cart > 0 AND id_cart = %d)) ORDER BY id_push_subscription DESC LIMIT 10', $this->table(), $id_customer, $id_cart ), ARRAY_A );

		return is_array( $rows ) ? array_map( static fn( array $r ): array => array( 'id' => (int) $r['id'] ) + $r, $rows ) : array();
	}

	/**
	 * Marks subscriptions dead.
	 *
	 * @param int[] $ids Ids.
	 */
	public function deactivate( array $ids ): void {
		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$this->db->update( $this->table(), array( 'active' => 0 ), array( 'id_push_subscription' => $id ) );
		}
	}

	/**
	 * Ends a subscription by its endpoint (the browser unsubscribed).
	 *
	 * @param string $endpoint Endpoint or FCM token.
	 */
	public function remove( string $endpoint ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return false !== $this->db->delete( $this->table(), array( 'endpoint_hash' => hash( 'sha256', $endpoint ) ) );
	}

	/**
	 * Gives a cart's subscriptions to its customer (after a guest step or a login).
	 *
	 * @param int $id_cart     Cart.
	 * @param int $id_customer Customer.
	 */
	public function attach( int $id_cart, int $id_customer ): void {
		if ( $id_cart > 0 && $id_customer > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$this->db->query( $this->db->prepare( 'UPDATE %i SET id_customer = %d WHERE id_cart = %d AND id_customer = 0', $this->table(), $id_customer, $id_cart ) );
		}
	}

	/**
	 * Ends every subscription of a customer (unsubscribe link, privacy erase).
	 *
	 * @param int $id_customer Customer.
	 * @param int $id_cart     Cart.
	 */
	public function remove_all( int $id_customer, int $id_cart = 0 ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE (id_customer > 0 AND id_customer = %d) OR (id_cart > 0 AND id_cart = %d)', $this->table(), $id_customer, $id_cart ) );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * Count of a customer's subscriptions (privacy export lists them without the keys).
	 *
	 * @param int $id_customer Customer.
	 * @return array<int,array<string,mixed>>
	 */
	public function export( int $id_customer ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT type, user_agent, active, date_add FROM %i WHERE id_customer = %d LIMIT 50', $this->table(), $id_customer ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}
}
