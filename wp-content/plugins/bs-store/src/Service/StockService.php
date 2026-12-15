<?php
/**
 * Quantities a shop can sell (the stock_available table): what the cart, the orders and the product editor read and change.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\StockAvailable;
use wpdb;

/**
 * One row per product and combination; the row with combination 0 holds the product total, kept as the sum of its combinations.
 * With shared stock in a shop group the rows are keyed by the group (id_shop 0), otherwise by the shop (id_shop_group 0).
 * A product that "depends on stock" takes its quantities from the warehouses (advanced stock management) through synchronize().
 */
final class StockService {

	public const OUT_OF_STOCK_DENY    = 0;
	public const OUT_OF_STOCK_ALLOW   = 1;
	public const OUT_OF_STOCK_DEFAULT = 2;

	/** Pack stock types, as in the product's pack_stock_type column. */
	public const PACK_ONLY     = 0;
	public const PACK_PRODUCTS = 1;
	public const PACK_BOTH     = 2;
	public const PACK_DEFAULT  = 3;

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db      WordPress database object.
	 * @param Configuration     $config  Store settings.
	 * @param ShopContext       $shop    Current shop and whether its group shares stock.
	 * @param StockManager|null $manager Warehouse stock, needed by synchronize() only.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly ShopContext $shop,
		private readonly ?StockManager $manager = null
	) {}

	/**
	 * Which shop columns a stock row is keyed by.
	 *
	 * @param bool $share_stock   Whether the shops of the group share stock.
	 * @param int  $shop_id       Shop.
	 * @param int  $shop_group_id Its group.
	 * @return array{id_shop:int,id_shop_group:int}
	 */
	public static function scope( bool $share_stock, int $shop_id, int $shop_group_id ): array {
		return array(
			'id_shop'       => $share_stock ? 0 : $shop_id,
			'id_shop_group' => $share_stock ? $shop_group_id : 0,
		);
	}

	/**
	 * Whether a product with this policy may be ordered when out of stock.
	 *
	 * @param int  $policy        OUT_OF_STOCK_* of the product.
	 * @param bool $store_default BS_ORDER_OUT_OF_STOCK.
	 */
	public static function allows_backorders( int $policy, bool $store_default ): bool {
		return match ( $policy ) {
			self::OUT_OF_STOCK_DENY  => false,
			self::OUT_OF_STOCK_ALLOW => true,
			default                  => $store_default,
		};
	}

	/**
	 * Whether a quantity can be ordered.
	 *
	 * @param bool $management On when the store tracks stock (BS_STOCK_MANAGEMENT).
	 * @param int  $in_stock   Quantity available.
	 * @param int  $wanted     Quantity asked for.
	 * @param bool $backorders Whether the product may be ordered when out of stock.
	 */
	public static function can_order( bool $management, int $in_stock, int $wanted, bool $backorders ): bool {
		if ( $wanted <= 0 ) {
			return ! $management;
		}

		return ! $management || $wanted <= $in_stock || $backorders;
	}

	/**
	 * What selling a pack lowers, with "store default" resolved.
	 *
	 * @param int $product_type PACK_* of the product.
	 * @param int $store_type   BS_PACK_STOCK_TYPE.
	 */
	public static function pack_stock_type( int $product_type, int $store_type ): int {
		$valid = array( self::PACK_ONLY, self::PACK_PRODUCTS, self::PACK_BOTH );
		if ( in_array( $product_type, $valid, true ) ) {
			return $product_type;
		}

		return in_array( $store_type, $valid, true ) ? $store_type : self::PACK_ONLY;
	}

	/**
	 * Quantity changes caused by a change of a pack's quantity.
	 *
	 * @param int                           $type  Resolved PACK_* type.
	 * @param int                           $delta Change of the pack quantity.
	 * @param array<int,array{0:int,1:int,2:int}> $items Products in the pack: product, combination, quantity per pack.
	 * @return array{pack:int,items:array<int,array{0:int,1:int,2:int}>} Change of the pack row; product, combination, change of each item.
	 */
	public static function pack_changes( int $type, int $delta, array $items ): array {
		$changes = array();
		if ( self::PACK_ONLY !== $type ) {
			foreach ( $items as $item ) {
				$changes[] = array( $item[0], $item[1], $delta * $item[2] );
			}
		}

		return array(
			'pack'  => self::PACK_PRODUCTS === $type ? 0 : $delta,
			'items' => $changes,
		);
	}

	/**
	 * How many packs the remaining quantity of one of their products still makes.
	 *
	 * @param int $item_quantity Quantity of the product left.
	 * @param int $per_pack      Quantity of the product in one pack.
	 */
	public static function packs_possible( int $item_quantity, int $per_pack ): int {
		return $per_pack > 0 ? max( 0, intdiv( $item_quantity, $per_pack ) ) : 0;
	}

	/**
	 * Quantity available in the current shop.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination, 0 for the product total.
	 */
	public function quantity( int $id_product, int $id_product_attribute = 0 ): int {
		return (int) $this->column( 'quantity', $id_product, $id_product_attribute );
	}

	/**
	 * Out-of-stock policy of a product: OUT_OF_STOCK_DENY, _ALLOW or _DEFAULT (use BS_ORDER_OUT_OF_STOCK).
	 *
	 * @param int $id_product Product.
	 */
	public function out_of_stock_policy( int $id_product ): int {
		$value = $this->column( 'out_of_stock', $id_product, 0 );

		return null === $value ? self::OUT_OF_STOCK_DEFAULT : (int) $value;
	}

	/**
	 * Whether the quantities of a product come from the warehouses.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	public function depends_on_stock( int $id_product, int $id_product_attribute = 0 ): bool {
		return 1 === (int) $this->column( 'depends_on_stock', $id_product, $id_product_attribute );
	}

	/**
	 * Whether a quantity of a product can be ordered now.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @param int $wanted_quantity      Quantity asked for.
	 */
	public function is_available( int $id_product, int $id_product_attribute, int $wanted_quantity ): bool {
		/**
		 * Lets a store extension decide for its own products (BS Booking: availability times replace the stock).
		 *
		 * @param bool|null $available Null to let the stock decide.
		 */
		$decided = apply_filters( 'bs_store_stock_is_available', null, $id_product, $id_product_attribute, $wanted_quantity );
		if ( is_bool( $decided ) ) {
			return $decided;
		}
		$management = '1' === $this->config->get( 'BS_STOCK_MANAGEMENT', '1' );
		if ( ! $management ) {
			return $wanted_quantity > 0;
		}
		$in_stock = $this->quantity( $id_product, $id_product_attribute );
		$policy   = $this->out_of_stock_policy( $id_product );

		return self::can_order( true, $in_stock, $wanted_quantity, self::allows_backorders( $policy, '1' === $this->config->get( 'BS_ORDER_OUT_OF_STOCK', '0' ) ) );
	}

	/**
	 * Sets a quantity typed in by hand. Refused for a product whose quantities come from the warehouses.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination, 0 for a product without combinations.
	 * @param int $quantity             New quantity.
	 */
	public function set_quantity( int $id_product, int $id_product_attribute, int $quantity ): bool {
		if ( $id_product <= 0 || $this->depends_on_stock( $id_product ) ) {
			return false;
		}
		$done = $this->write( $id_product, $id_product_attribute, array( 'quantity' => $quantity ) );

		return $id_product_attribute > 0 ? $this->refresh_total( $id_product ) && $done : $done;
	}

	/**
	 * Adds a change (negative for a sale) in one statement, so two orders at the same moment both count.
	 * A pack follows the pack stock type; a product sold alone also caps the packs it is in under "both".
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @param int $delta                Change.
	 */
	public function update_quantity( int $id_product, int $id_product_attribute, int $delta ): bool {
		if ( $id_product <= 0 ) {
			return false;
		}
		if ( 0 === $delta ) {
			return true;
		}
		$pack_type = $this->pack_type_of( $id_product );
		if ( null !== $pack_type ) {
			$changes = self::pack_changes( $pack_type, $delta, $this->pack_items( $id_product ) );
			$done    = 0 === $changes['pack'] || $this->add( $id_product, $id_product_attribute, $changes['pack'] );
			foreach ( $changes['items'] as $item ) {
				$done = $this->add( $item[0], $item[1], $item[2] ) && $done;
			}

			return $done;
		}
		$done = $this->add( $id_product, $id_product_attribute, $delta );
		if ( $delta < 0 ) {
			$done = $this->cap_packs_containing( $id_product, $id_product_attribute ) && $done;
		}

		return $done;
	}

	/**
	 * Recomputes the quantities of a product that uses warehouses: per combination, the real quantity
	 * (usable stock − customer orders not shipped + supply orders on the way) in the warehouses that store it for this shop.
	 *
	 * @param int $id_product Product.
	 */
	public function synchronize( int $id_product ): bool {
		if ( $id_product <= 0 || null === $this->manager || ! $this->depends_on_stock( $id_product ) ) {
			return false;
		}
		$combinations = $this->combination_ids( $id_product );
		$done         = true;
		$total        = 0;
		foreach ( array() === $combinations ? array( 0 ) : $combinations as $combination_id ) {
			$warehouses = $this->warehouses_for( $id_product, $combination_id );
			$quantity   = array() === $warehouses ? 0 : $this->manager->real_quantity( $id_product, $combination_id, $warehouses, true );
			$total     += $quantity;
			if ( $combination_id > 0 ) {
				$done = $this->write( $id_product, $combination_id, array( 'quantity' => $quantity ) ) && $done;
			}
		}

		return $this->write( $id_product, 0, array( 'quantity' => $total ) ) && $done;
	}

	/**
	 * Switches between quantities from the warehouses and quantities typed in by hand.
	 *
	 * @param int  $id_product Product.
	 * @param bool $depends    True: from the warehouses.
	 */
	public function set_depends_on_stock( int $id_product, bool $depends ): bool {
		$done = true;
		foreach ( array_merge( array( 0 ), $this->combination_ids( $id_product ) ) as $combination_id ) {
			$done = $this->write( $id_product, $combination_id, array( 'depends_on_stock' => $depends ? 1 : 0 ) ) && $done;
		}

		return $depends ? $this->synchronize( $id_product ) && $done : $done;
	}

	/**
	 * Sets the out-of-stock policy of a product.
	 *
	 * @param int $id_product Product.
	 * @param int $policy     OUT_OF_STOCK_*.
	 */
	public function set_out_of_stock( int $id_product, int $policy ): bool {
		$policy = in_array( $policy, array( self::OUT_OF_STOCK_DENY, self::OUT_OF_STOCK_ALLOW ), true ) ? $policy : self::OUT_OF_STOCK_DEFAULT;

		return $this->write( $id_product, 0, array( 'out_of_stock' => $policy ) );
	}

	/**
	 * Shop columns of the current scope.
	 *
	 * @return array{id_shop:int,id_shop_group:int}
	 */
	private function current_scope(): array {
		return self::scope( $this->shop->share_stock(), $this->shop->shop_id(), $this->shop->shop_group_id() );
	}

	/**
	 * One column of a stock row in the current scope; null when there is no row.
	 *
	 * @param string $column               Column.
	 * @param int    $id_product           Product.
	 * @param int    $id_product_attribute Combination.
	 */
	private function column( string $column, int $id_product, int $id_product_attribute ): ?string {
		$scope = $this->current_scope();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; quantities must be fresh.
		$value = $this->db->get_var( $this->db->prepare( 'SELECT %i FROM %i WHERE id_product = %d AND id_product_attribute = %d AND id_shop = %d AND id_shop_group = %d', $column, StockAvailable::table(), $id_product, $id_product_attribute, $scope['id_shop'], $scope['id_shop_group'] ) );

		return null === $value ? null : (string) $value;
	}

	/**
	 * Writes columns of a stock row in the current scope, creating the row when there is none.
	 *
	 * @param int                $id_product           Product.
	 * @param int                $id_product_attribute Combination.
	 * @param array<string,int>  $values               Column => value (quantity, depends_on_stock, out_of_stock).
	 */
	private function write( int $id_product, int $id_product_attribute, array $values ): bool {
		$row = array(
			'id_product'           => $id_product,
			'id_product_attribute' => $id_product_attribute,
			'out_of_stock'         => self::OUT_OF_STOCK_DEFAULT,
		) + $this->current_scope();
		$row = $values + $row;
		$set = array();
		foreach ( array_keys( $values ) as $column ) {
			$set[] = $this->db->prepare( '%i = VALUES(%i)', $column, $column );
		}
		// One statement: the unique key product / combination / shop / group decides between insert and update.
		$sql = 'INSERT INTO %i (' . implode( ', ', array_fill( 0, count( $row ), '%i' ) ) . ') VALUES (' . implode( ', ', array_fill( 0, count( $row ), '%d' ) ) . ') ON DUPLICATE KEY UPDATE ' . implode( ', ', $set );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $sql holds only placeholders and prepared fragments.
		$done = false !== $this->db->query( $this->db->prepare( $sql, StockAvailable::table(), ...array_keys( $row ), ...array_values( $row ) ) );

		return $this->logged( $done, 'Writing stock of product ' . $id_product );
	}

	/**
	 * Adds a change to one row in a single statement (creating the row first when it is missing).
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @param int $delta                Change.
	 */
	private function add( int $id_product, int $id_product_attribute, int $delta ): bool {
		$scope = $this->current_scope();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; atomic change.
		$done = false !== $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_product, id_product_attribute, id_shop, id_shop_group, quantity, out_of_stock) VALUES (%d, %d, %d, %d, %d, %d) ON DUPLICATE KEY UPDATE quantity = quantity + %d', StockAvailable::table(), $id_product, $id_product_attribute, $scope['id_shop'], $scope['id_shop_group'], $delta, self::OUT_OF_STOCK_DEFAULT, $delta ) );
		$done = $this->logged( $done, 'Changing stock of product ' . $id_product );

		return $id_product_attribute > 0 ? $this->refresh_total( $id_product ) && $done : $done;
	}

	/**
	 * Sets the product total (combination 0) to the sum of its combinations.
	 *
	 * @param int $id_product Product.
	 */
	private function refresh_total( int $id_product ): bool {
		$scope = $this->current_scope();
		$table = StockAvailable::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$sum = (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(SUM(quantity), 0) FROM %i WHERE id_product = %d AND id_product_attribute > 0 AND id_shop = %d AND id_shop_group = %d', $table, $id_product, $scope['id_shop'], $scope['id_shop_group'] ) );

		return $this->write( $id_product, 0, array( 'quantity' => $sum ) );
	}

	/**
	 * Resolved pack stock type of a product, null when it is not a pack.
	 *
	 * @param int $id_product Product.
	 */
	private function pack_type_of( int $id_product ): ?int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$type = $this->db->get_var( $this->db->prepare( 'SELECT p.pack_stock_type FROM %i p WHERE p.id_product = %d AND EXISTS (SELECT 1 FROM %i k WHERE k.id_product_pack = p.id_product)', $this->db->prefix . 'bs_store_product', $id_product, $this->db->prefix . 'bs_store_pack' ) );

		return null === $type ? null : self::pack_stock_type( (int) $type, (int) $this->config->get( 'BS_PACK_STOCK_TYPE', '0' ) );
	}

	/**
	 * Products in a pack.
	 *
	 * @param int $id_product Pack.
	 * @return array<int,array{0:int,1:int,2:int}> Product, combination, quantity per pack.
	 */
	private function pack_items( int $id_product ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_product_item, id_product_attribute_item, quantity FROM %i WHERE id_product_pack = %d', $this->db->prefix . 'bs_store_pack', $id_product ), ARRAY_A );

		return array_map( static fn( array $r ): array => array( (int) $r['id_product_item'], (int) $r['id_product_attribute_item'], (int) $r['quantity'] ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * After a product sold on its own: packs of type "both" holding it keep no more than its remaining stock makes.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	private function cap_packs_containing( int $id_product, int $id_product_attribute ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT k.id_product_pack, k.quantity, p.pack_stock_type FROM %i k JOIN %i p ON p.id_product = k.id_product_pack WHERE k.id_product_item = %d AND k.id_product_attribute_item = %d', $this->db->prefix . 'bs_store_pack', $this->db->prefix . 'bs_store_product', $id_product, $id_product_attribute ), ARRAY_A );
		$done = true;
		$left = null;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( self::PACK_BOTH !== self::pack_stock_type( (int) $row['pack_stock_type'], (int) $this->config->get( 'BS_PACK_STOCK_TYPE', '0' ) ) ) {
				continue;
			}
			$left = $left ?? $this->quantity( $id_product, $id_product_attribute );
			$max  = self::packs_possible( $left, (int) $row['quantity'] );
			if ( $this->quantity( (int) $row['id_product_pack'] ) > $max ) {
				$done = $this->write( (int) $row['id_product_pack'], 0, array( 'quantity' => $max ) ) && $done;
			}
		}

		return $done;
	}

	/**
	 * Combinations of a product.
	 *
	 * @param int $id_product Product.
	 * @return int[]
	 */
	private function combination_ids( int $id_product ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT id_product_attribute FROM %i WHERE id_product = %d', $this->db->prefix . 'bs_store_product_attribute', $id_product ) );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Warehouses that store a product or combination and serve the current shop (all shops of the group with shared stock).
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @return int[]
	 */
	private function warehouses_for( int $id_product, int $id_product_attribute ): array {
		$p = $this->db->prefix . 'bs_store_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$ids = $this->db->get_col(
			$this->db->prepare(
				'SELECT DISTINCT l.id_warehouse FROM %i l JOIN %i w ON w.id_warehouse = l.id_warehouse AND w.deleted = 0 JOIN %i ws ON ws.id_warehouse = l.id_warehouse JOIN %i s ON s.id_shop = ws.id_shop WHERE l.id_product = %d AND l.id_product_attribute = %d AND ( ws.id_shop = %d OR ( %d = 1 AND s.id_shop_group = %d ) )',
				$p . 'warehouse_product_location',
				$p . 'warehouse',
				$p . 'warehouse_shop',
				$p . 'shop',
				$id_product,
				$id_product_attribute,
				$this->shop->shop_id(),
				$this->shop->share_stock() ? 1 : 0,
				$this->shop->shop_group_id()
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Logs a failed write.
	 *
	 * @param bool   $done Whether it worked.
	 * @param string $what What was tried.
	 */
	private function logged( bool $done, string $what ): bool {
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] ' . $what . ' failed: ' . $this->db->last_error );
		}

		return $done;
	}
}
