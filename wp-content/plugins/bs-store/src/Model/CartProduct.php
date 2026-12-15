<?php
/**
 * Lines of a cart (the bs_store_cart_product table).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * The table has a key made of four columns (cart, product, combination, delivery address), so it is not an ObjectModel:
 * these static methods read and write it. Each write is one statement, so two requests at the same moment both count.
 */
final class CartProduct {

	/**
	 * Full table name.
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bs_store_cart_product';
	}

	/**
	 * Lines of a cart in the order they were added.
	 *
	 * @param int $id_cart Cart.
	 * @return array<int,array{id_product:int,id_product_attribute:int,id_address_delivery:int,quantity:int}>
	 */
	public static function lines( int $id_cart ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; a cart must be read fresh.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id_product, id_product_attribute, id_address_delivery, quantity FROM %i WHERE id_cart = %d ORDER BY date_add, id_product, id_product_attribute', self::table(), $id_cart ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array_map( 'intval', $row ),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Quantity of a product / combination in a cart (every delivery address together).
	 *
	 * @param int $id_cart              Cart.
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	public static function quantity( int $id_cart, int $id_product, int $id_product_attribute ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; a cart must be read fresh.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(quantity), 0) FROM %i WHERE id_cart = %d AND id_product = %d AND id_product_attribute = %d', self::table(), $id_cart, $id_product, $id_product_attribute ) );
	}

	/**
	 * Sets the quantity of a line, adding the line when it is new; 0 removes it.
	 *
	 * @param Cart $cart                 Cart (its shop and delivery address are stored on the line).
	 * @param int  $id_product           Product.
	 * @param int  $id_product_attribute Combination.
	 * @param int  $quantity             New quantity.
	 */
	public static function set( Cart $cart, int $id_product, int $id_product_attribute, int $quantity ): bool {
		if ( $quantity <= 0 ) {
			return self::remove( $cart->id(), $id_product, $id_product_attribute );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one statement decides between insert and update.
		$done = false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (id_cart, id_product, id_address_delivery, id_shop, id_product_attribute, quantity, date_add) VALUES (%d, %d, %d, %d, %d, %d, %s) ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)', self::table(), $cart->id(), $id_product, (int) $cart->get( 'id_address_delivery' ), (int) $cart->get( 'id_shop' ), $id_product_attribute, $quantity, current_time( 'mysql' ) ) );

		return self::logged( $done, 'Saving a line of cart ' . $cart->id() );
	}

	/**
	 * Removes a line.
	 *
	 * @param int $id_cart              Cart.
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	public static function remove( int $id_cart, int $id_product, int $id_product_attribute ): bool {
		global $wpdb;
		$where = array(
			'id_cart'              => $id_cart,
			'id_product'           => $id_product,
			'id_product_attribute' => $id_product_attribute,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->delete( self::table(), $where, array( '%d', '%d', '%d' ) );

		return self::logged( $done, 'Removing a line of cart ' . $id_cart );
	}

	/**
	 * Moves every line of one cart into another; quantities of the same line add up (a guest cart joining the
	 * customer's cart at login).
	 *
	 * @param int  $from_cart Cart emptied.
	 * @param Cart $to_cart   Cart receiving the lines.
	 */
	public static function merge( int $from_cart, Cart $to_cart ): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one statement adds up the quantities.
		$done = false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (id_cart, id_product, id_address_delivery, id_shop, id_product_attribute, quantity, date_add) SELECT %d, id_product, %d, id_shop, id_product_attribute, quantity, date_add FROM %i src WHERE src.id_cart = %d ON DUPLICATE KEY UPDATE quantity = %i.quantity + VALUES(quantity)', $table, $to_cart->id(), (int) $to_cart->get( 'id_address_delivery' ), $table, $from_cart, $table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $done && false !== $wpdb->delete( $table, array( 'id_cart' => $from_cart ), array( '%d' ) );

		return self::logged( $done, 'Merging cart ' . $from_cart . ' into cart ' . $to_cart->id() );
	}

	/**
	 * Points every line of a cart to its delivery address.
	 *
	 * @param Cart $cart Cart.
	 */
	public static function set_address( Cart $cart ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->update( self::table(), array( 'id_address_delivery' => (int) $cart->get( 'id_address_delivery' ) ), array( 'id_cart' => $cart->id() ), array( '%d' ), array( '%d' ) );

		return self::logged( $done, 'Changing the delivery address of cart ' . $cart->id() );
	}

	/**
	 * Logs a failed write.
	 *
	 * @param bool   $done Whether it worked.
	 * @param string $what What was written.
	 */
	private static function logged( bool $done, string $what ): bool {
		if ( ! $done ) {
			global $wpdb;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] ' . $what . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
