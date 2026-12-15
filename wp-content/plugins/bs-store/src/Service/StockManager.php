<?php
/**
 * Advanced stock management: physical stock per warehouse, valued by weighted average (WA), FIFO or LIFO.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Stock;
use BlazingSun\Store\Model\StockMvt;
use BlazingSun\Store\Model\StockMvtReason;
use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Model\WarehouseProductLocation;
use Closure;
use wpdb;

/**
 * Every change writes a stock_mvt row. A warehouse using WA keeps one stock row per product with the average price;
 * FIFO / LIFO keep one stock row per purchase price, and each removal points (referer) at the delivery it takes from.
 */
final class StockManager {

	public const TYPES = array( 'WA', 'FIFO', 'LIFO' );

	/**
	 * Quantity ordered by customers and not shipped yet: fn( product, combination, warehouse ids ): int.
	 *
	 * @var Closure
	 */
	private Closure $client_orders;

	/**
	 * Where a product is stored: warehouse id => combination id => location in the warehouse.
	 *
	 * @param int $id_product Product.
	 * @return array<int,array<int,string>>
	 */
	public function locations( int $id_product ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_warehouse, id_product_attribute, location FROM %i WHERE id_product = %d', WarehouseProductLocation::table(), $id_product ), ARRAY_A );
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$list[ (int) $row['id_warehouse'] ][ (int) $row['id_product_attribute'] ] = (string) $row['location'];
		}

		return $list;
	}

	/**
	 * Stores a product (or combination) in a warehouse at a location, or takes it out of the warehouse.
	 * Taking it out is refused while the warehouse still holds some of it.
	 *
	 * @param int         $id_product           Product.
	 * @param int         $id_product_attribute Combination.
	 * @param int         $id_warehouse         Warehouse.
	 * @param string|null $location             Location (shelf, aisle); null takes the product out of the warehouse.
	 */
	public function set_location( int $id_product, int $id_product_attribute, int $id_warehouse, ?string $location ): bool {
		$table = WarehouseProductLocation::table();
		if ( null === $location ) {
			// Combination 0 counts every combination, which for a product without combinations is the product itself.
			if ( $this->physical_quantity( $id_product, $id_product_attribute, array( $id_warehouse ) ) > 0 ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			return false !== $this->db->delete(
				$table,
				array(
					'id_product'           => $id_product,
					'id_product_attribute' => $id_product_attribute,
					'id_warehouse'         => $id_warehouse,
				),
				array( '%d', '%d', '%d' )
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return false !== $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_product, id_product_attribute, id_warehouse, location) VALUES (%d, %d, %d, %s) ON DUPLICATE KEY UPDATE location = VALUES(location)', $table, $id_product, $id_product_attribute, $id_warehouse, mb_substr( $location, 0, 64 ) ) );
	}

	/**
	 * Quantity on supply orders waiting for receipt: fn( product, combination, warehouse ids ): int.
	 *
	 * @var Closure
	 */
	private Closure $pending_supply;

	/**
	 * Nesting of transaction(); only the outer level starts and ends one (a transfer is a removal plus an addition).
	 *
	 * @var int
	 */
	private int $depth = 0;

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db             WordPress database object.
	 * @param Configuration $config         Store settings (default movement reasons).
	 * @param callable|null $client_orders  Customer orders not shipped; 0 until the orders exist.
	 * @param callable|null $pending_supply Supply orders waiting for receipt; reads the supply order tables by default.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		?callable $client_orders = null,
		?callable $pending_supply = null
	) {
		// shortcut: no customer orders yet; the orders section passes its own callable once order_detail exists.
		$this->client_orders  = null === $client_orders ? static fn(): int => 0 : Closure::fromCallable( $client_orders );
		$this->pending_supply = null === $pending_supply ? Closure::fromCallable( array( $this, 'supply_orders_pending' ) ) : Closure::fromCallable( $pending_supply );
	}

	/**
	 * Weighted average unit price after a delivery, with six decimals like the money columns.
	 *
	 * @param int   $quantity_in_stock Quantity already in stock.
	 * @param float $price_in_stock    Its average price.
	 * @param int   $quantity_added    Quantity delivered.
	 * @param float $price_added       Unit price of the delivery.
	 */
	public static function weighted_average( int $quantity_in_stock, float $price_in_stock, int $quantity_added, float $price_added ): float {
		$total = $quantity_in_stock + $quantity_added;
		if ( $total <= 0 || $quantity_in_stock <= 0 ) {
			return round( $price_added, 6 );
		}

		return round( ( $quantity_in_stock * $price_in_stock + $quantity_added * $price_added ) / $total, 6 );
	}

	/**
	 * Which deliveries a removal takes from: oldest first (FIFO) or newest first (LIFO).
	 *
	 * @param array<int,array{id_stock:int,id_stock_mvt:int,date_add:string,quantity:int}> $lots     Deliveries with the quantity still left of each.
	 * @param int                                                                         $quantity Quantity to remove.
	 * @param string                                                                      $type     FIFO or LIFO.
	 * @return array<int,array{id_stock:int,id_stock_mvt:int,quantity:int}> Empty when the deliveries do not hold enough.
	 */
	public static function allocate( array $lots, int $quantity, string $type ): array {
		$lots = array_values( array_filter( $lots, static fn( array $lot ): bool => (int) $lot['quantity'] > 0 ) );
		if ( $quantity <= 0 || array_sum( array_column( $lots, 'quantity' ) ) < $quantity ) {
			return array();
		}
		usort( $lots, static fn( array $a, array $b ): int => array( $a['date_add'], (int) $a['id_stock_mvt'] ) <=> array( $b['date_add'], (int) $b['id_stock_mvt'] ) );
		if ( 'LIFO' === $type ) {
			$lots = array_reverse( $lots );
		}
		$taken = array();
		foreach ( $lots as $lot ) {
			$take      = min( $quantity, (int) $lot['quantity'] );
			$taken[]   = array(
				'id_stock'     => (int) $lot['id_stock'],
				'id_stock_mvt' => (int) $lot['id_stock_mvt'],
				'quantity'     => $take,
			);
			$quantity -= $take;
			if ( 0 === $quantity ) {
				break;
			}
		}

		return $taken;
	}

	/**
	 * Days the stock lasts at the pace of past sales; -1 when nothing was sold (unknown).
	 *
	 * @param int $quantity Usable quantity in stock.
	 * @param int $sold     Quantity sold in the period.
	 * @param int $days     Length of the period in days.
	 */
	public static function days_left( int $quantity, int $sold, int $days ): int {
		if ( $sold <= 0 || $days <= 0 ) {
			return -1;
		}

		return (int) round( max( 0, $quantity ) / ( $sold / $days ) );
	}

	/**
	 * Quantity in the warehouses. Combination 0 counts every combination of the product.
	 *
	 * @param int   $id_product           Product.
	 * @param int   $id_product_attribute Combination.
	 * @param int[] $warehouse_ids        Warehouses; empty for all.
	 * @param bool  $usable               Usable quantity instead of physical.
	 */
	public function physical_quantity( int $id_product, int $id_product_attribute = 0, array $warehouse_ids = array(), bool $usable = false ): int {
		$where  = 'id_product = %d';
		$params = array( $id_product );
		if ( 0 !== $id_product_attribute ) {
			$where   .= ' AND id_product_attribute = %d';
			$params[] = $id_product_attribute;
		}
		$warehouse_ids = array_map( 'intval', $warehouse_ids );
		if ( array() !== $warehouse_ids ) {
			$where .= ' AND id_warehouse IN (' . implode( ', ', array_fill( 0, count( $warehouse_ids ), '%d' ) ) . ')';
			$params = array_merge( $params, $warehouse_ids );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $where holds only placeholders.
		return (int) $this->db->get_var( $this->db->prepare( "SELECT COALESCE(SUM(%i), 0) FROM %i WHERE {$where}", $usable ? 'usable_quantity' : 'physical_quantity', Stock::table(), ...$params ) );
	}

	/**
	 * Quantity that can be promised: in stock − ordered by customers and not shipped + on supply orders waiting for receipt.
	 *
	 * @param int   $id_product           Product.
	 * @param int   $id_product_attribute Combination.
	 * @param int[] $warehouse_ids        Warehouses; empty for all.
	 * @param bool  $usable               Start from the usable quantity instead of the physical one.
	 */
	public function real_quantity( int $id_product, int $id_product_attribute = 0, array $warehouse_ids = array(), bool $usable = false ): int {
		$in_stock = $this->physical_quantity( $id_product, $id_product_attribute, $warehouse_ids, $usable );

		return $in_stock - (int) ( $this->client_orders )( $id_product, $id_product_attribute, $warehouse_ids ) + (int) ( $this->pending_supply )( $id_product, $id_product_attribute, $warehouse_ids );
	}

	/**
	 * Puts a quantity into a warehouse.
	 *
	 * @param int       $id_product           Product.
	 * @param int       $id_product_attribute Combination.
	 * @param Warehouse $warehouse            Warehouse.
	 * @param int       $quantity             Quantity, above 0.
	 * @param int       $reason_id            Movement reason; an unknown one becomes BS_STOCK_MVT_INC_REASON_DEFAULT.
	 * @param float     $price_te             Unit price without tax, in the warehouse's currency.
	 * @param bool      $usable               Whether the quantity can be sold (false for goods put aside).
	 * @param int       $id_supply_order      Supply order it arrived with.
	 */
	public function add_product( int $id_product, int $id_product_attribute, Warehouse $warehouse, int $quantity, int $reason_id, float $price_te, bool $usable = true, int $id_supply_order = 0 ): bool {
		$price_te = round( $price_te, 6 );
		$type     = (string) $warehouse->get( 'management_type' );
		if ( $id_product <= 0 || $quantity <= 0 || $warehouse->id() <= 0 || $price_te < 0.0 || ! in_array( $type, self::TYPES, true ) ) {
			return false;
		}
		$movement = array(
			'physical_quantity'   => $quantity,
			'id_stock_mvt_reason' => $this->reason( $reason_id, 'BS_STOCK_MVT_INC_REASON_DEFAULT' ),
			'id_supply_order'     => $id_supply_order,
			'price_te'            => $price_te,
			'sign'                => 1,
		);

		return (bool) $this->transaction(
			function () use ( $id_product, $id_product_attribute, $warehouse, $quantity, $price_te, $usable, $type, $movement ): bool {
				$stock = $this->stock_rows( $id_product, $id_product_attribute, $warehouse->id(), 'WA' === $type ? null : $price_te )[0] ?? null;
				if ( null === $stock ) {
					// shortcut: reference / EAN / UPC of the stock row stay empty; the screens read them from the product.
					$stock     = new Stock(
						array(
							'id_warehouse'         => $warehouse->id(),
							'id_product'           => $id_product,
							'id_product_attribute' => $id_product_attribute,
							'price_te'             => $price_te,
						)
					);
					$movement += array(
						'last_wa'    => 0,
						'current_wa' => $price_te,
					);
				} elseif ( 'WA' === $type ) {
					$average   = self::weighted_average( (int) $stock->get( 'physical_quantity' ), (float) $stock->get( 'price_te' ), $quantity, $price_te );
					$movement += array(
						'last_wa'    => (float) $stock->get( 'price_te' ),
						'current_wa' => $average,
					);
					$stock->set( 'price_te', $average );
				}
				$stock->set( 'physical_quantity', (int) $stock->get( 'physical_quantity' ) + $quantity );
				$stock->set( 'usable_quantity', (int) $stock->get( 'usable_quantity' ) + ( $usable ? $quantity : 0 ) );

				return $stock->save() && $this->movement( $stock->id(), $movement ) && $this->store_in( $warehouse->id(), $id_product, $id_product_attribute );
			}
		);
	}

	/**
	 * Takes a quantity out of a warehouse.
	 *
	 * @param int       $id_product           Product.
	 * @param int       $id_product_attribute Combination.
	 * @param Warehouse $warehouse            Warehouse.
	 * @param int       $quantity             Quantity, above 0.
	 * @param int       $reason_id            Movement reason; an unknown one becomes BS_STOCK_MVT_DEC_REASON_DEFAULT.
	 * @param bool      $usable               Take from the usable quantity (and lower it); false takes from goods put aside.
	 * @param int       $id_order             Customer order it left with.
	 * @return array<int,array{quantity:int,price_te:float}> Per stock row: quantity taken and its unit price. Empty when nothing was taken.
	 */
	public function remove_product( int $id_product, int $id_product_attribute, Warehouse $warehouse, int $quantity, int $reason_id, bool $usable = true, int $id_order = 0 ): array {
		$type = (string) $warehouse->get( 'management_type' );
		if ( $id_product <= 0 || $quantity <= 0 || $warehouse->id() <= 0 || ! in_array( $type, self::TYPES, true ) ) {
			return array();
		}
		$movement = array(
			'id_stock_mvt_reason' => $this->reason( $reason_id, 'BS_STOCK_MVT_DEC_REASON_DEFAULT' ),
			'id_order'            => $id_order,
			'sign'                => -1,
		);

		$removed = $this->transaction(
			function () use ( $id_product, $id_product_attribute, $warehouse, $quantity, $usable, $type, $movement ): array {
				$stocks = $this->stock_rows( $id_product, $id_product_attribute, $warehouse->id(), null );
				$column = $usable ? 'usable_quantity' : 'physical_quantity';
				$held   = array_sum( array_map( static fn( Stock $s ): int => (int) $s->get( $column ), $stocks ) );
				if ( $held < $quantity ) {
					return array();
				}
				$taken = 'WA' === $type
					? array( $stocks[0]->id() => array( 0 => $quantity ) )
					: $this->taken_by_stock( $stocks, $quantity, $type );

				return $this->write_removal( $stocks, $taken, $movement, $usable );
			}
		);

		return is_array( $removed ) ? $removed : array();
	}

	/**
	 * Moves a quantity from one warehouse to another (or between usable and put aside in one warehouse), keeping its value.
	 *
	 * @param int  $id_product           Product.
	 * @param int  $id_product_attribute Combination.
	 * @param int  $quantity             Quantity.
	 * @param int  $warehouse_from       Source warehouse.
	 * @param int  $warehouse_to         Target warehouse.
	 * @param bool $usable_from          Take from the usable quantity.
	 * @param bool $usable_to            Put into the usable quantity.
	 */
	public function transfer_between_warehouses( int $id_product, int $id_product_attribute, int $quantity, int $warehouse_from, int $warehouse_to, bool $usable_from = true, bool $usable_to = true ): bool {
		$from = Warehouse::find( $warehouse_from );
		$to   = Warehouse::find( $warehouse_to );
		if ( null === $from || null === $to || $quantity <= 0 || ( $warehouse_from === $warehouse_to && $usable_from === $usable_to ) ) {
			return false;
		}

		return (bool) $this->transaction(
			function () use ( $id_product, $id_product_attribute, $quantity, $from, $to, $usable_from, $usable_to ): bool {
				$removed = $this->remove_product( $id_product, $id_product_attribute, $from, $quantity, (int) $this->config->get( 'BS_STOCK_MVT_TRANSFER_FROM', '6' ), $usable_from );
				$done    = array() !== $removed;
				foreach ( $removed as $part ) {
					$price = self::convert_price( $part['price_te'], (int) $from->get( 'id_currency' ), (int) $to->get( 'id_currency' ) );
					$done  = $done && $this->add_product( $id_product, $id_product_attribute, $to, $part['quantity'], (int) $this->config->get( 'BS_STOCK_MVT_TRANSFER_TO', '7' ), $price, $usable_to );
				}

				return $done;
			}
		);
	}

	/**
	 * Quantity on supply orders waiting for receipt (state with pending_receipt), not received yet.
	 *
	 * @param int   $id_product           Product.
	 * @param int   $id_product_attribute Combination.
	 * @param int[] $warehouse_ids        Warehouses; empty for all.
	 */
	public function supply_orders_pending( int $id_product, int $id_product_attribute, array $warehouse_ids ): int {
		$p             = $this->db->prefix . 'bs_store_';
		$where         = '';
		$params        = array( $p . 'supply_order_detail', $p . 'supply_order', $p . 'supply_order_state', $id_product, $id_product_attribute );
		$warehouse_ids = array_map( 'intval', $warehouse_ids );
		if ( array() !== $warehouse_ids ) {
			$where  = ' AND o.id_warehouse IN (' . implode( ', ', array_fill( 0, count( $warehouse_ids ), '%d' ) ) . ')';
			$params = array_merge( $params, $warehouse_ids );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $where holds only placeholders.
		return (int) $this->db->get_var( $this->db->prepare( "SELECT COALESCE(SUM(GREATEST(d.quantity_expected - d.quantity_received, 0)), 0) FROM %i d JOIN %i o ON o.id_supply_order = d.id_supply_order JOIN %i s ON s.id_supply_order_state = o.id_supply_order_state WHERE s.pending_receipt = 1 AND d.id_product = %d AND d.id_product_attribute = %d{$where}", ...$params ) );
	}

	/**
	 * Splits a FIFO / LIFO removal over the deliveries still holding stock.
	 *
	 * @param Stock[] $stocks   Stock rows of the product in the warehouse.
	 * @param int     $quantity Quantity to remove.
	 * @param string  $type     FIFO or LIFO.
	 * @return array<int,array<int,int>> Stock id => delivery movement id => quantity.
	 */
	private function taken_by_stock( array $stocks, int $quantity, string $type ): array {
		$ids = array_map( static fn( Stock $s ): int => $s->id(), $stocks );
		$in  = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only placeholders.
		$lots  = $this->db->get_results( $this->db->prepare( "SELECT m.id_stock, m.id_stock_mvt, m.date_add, m.physical_quantity - COALESCE(SUM(r.physical_quantity), 0) AS quantity FROM %i m LEFT JOIN %i r ON r.referer = m.id_stock_mvt AND r.sign = -1 WHERE m.sign = 1 AND m.id_stock IN ({$in}) GROUP BY m.id_stock_mvt", StockMvt::table(), StockMvt::table(), ...$ids ), ARRAY_A );
		$taken = array();
		foreach ( self::allocate( is_array( $lots ) ? $lots : array(), $quantity, $type ) as $part ) {
			$taken[ $part['id_stock'] ][ $part['id_stock_mvt'] ] = $part['quantity'];
		}
		if ( array() === $taken ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- stock rows and their movements disagree; nothing is removed.
			error_log( '[bs-store] Stock movements of stock rows ' . implode( ',', $ids ) . ' hold less than their quantity; nothing removed.' );
		}

		return $taken;
	}

	/**
	 * Lowers the stock rows and writes one movement per delivery taken from.
	 *
	 * @param Stock[]                   $stocks   Stock rows.
	 * @param array<int,array<int,int>> $taken    Stock id => delivery movement id (0 for WA) => quantity.
	 * @param array<string,int>         $movement Common movement columns.
	 * @param bool                      $usable   Lower the usable quantity too.
	 * @return array<int,array{quantity:int,price_te:float}>
	 */
	private function write_removal( array $stocks, array $taken, array $movement, bool $usable ): array {
		$removed = array();
		foreach ( $stocks as $stock ) {
			$parts = $taken[ $stock->id() ] ?? array();
			$price = (float) $stock->get( 'price_te' );
			$sum   = 0;
			foreach ( $parts as $referer => $part ) {
				$row = $movement + array(
					'physical_quantity' => $part,
					'price_te'          => $price,
					'referer'           => $referer,
					'last_wa'           => $price,
					'current_wa'        => $price,
				);
				if ( ! $this->movement( $stock->id(), $row ) ) {
					return array();
				}
				$sum += $part;
			}
			if ( 0 === $sum ) {
				continue;
			}
			$stock->set( 'physical_quantity', (int) $stock->get( 'physical_quantity' ) - $sum );
			$stock->set( 'usable_quantity', (int) $stock->get( 'usable_quantity' ) - ( $usable ? $sum : 0 ) );
			if ( ! $stock->save() ) {
				return array();
			}
			$removed[ $stock->id() ] = array(
				'quantity' => $sum,
				'price_te' => $price,
			);
		}

		return $removed;
	}

	/**
	 * Stock rows of a product in a warehouse, locked until the transaction ends.
	 *
	 * @param int        $id_product           Product.
	 * @param int        $id_product_attribute Combination.
	 * @param int        $id_warehouse         Warehouse.
	 * @param float|null $price_te             Only the row at this price (FIFO / LIFO additions).
	 * @return Stock[]
	 */
	private function stock_rows( int $id_product, int $id_product_attribute, int $id_warehouse, ?float $price_te ): array {
		$sql    = 'SELECT * FROM %i WHERE id_product = %d AND id_product_attribute = %d AND id_warehouse = %d';
		$params = array( Stock::table(), $id_product, $id_product_attribute, $id_warehouse );
		if ( null !== $price_te ) {
			$sql     .= ' AND price_te = %f';
			$params[] = $price_te;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table; $sql holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( $sql . ' ORDER BY id_stock FOR UPDATE', ...$params ), ARRAY_A );

		return array_map( static fn( array $r ): Stock => new Stock( $r ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Records that the warehouse stores the product (its location stays as it was), so synchronize() counts this stock.
	 *
	 * @param int $id_warehouse         Warehouse.
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	private function store_in( int $id_warehouse, int $id_product, int $id_product_attribute ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return false !== $this->db->query( $this->db->prepare( 'INSERT IGNORE INTO %i (id_product, id_product_attribute, id_warehouse, location) VALUES (%d, %d, %d, %s)', WarehouseProductLocation::table(), $id_product, $id_product_attribute, $id_warehouse, '' ) );
	}

	/**
	 * Writes one movement row.
	 *
	 * @param int                     $id_stock Stock row.
	 * @param array<string,int|float> $columns  Movement columns.
	 */
	private function movement( int $id_stock, array $columns ): bool {
		$movement = new StockMvt( $columns + array( 'id_employee' => get_current_user_id() ) );
		$movement->set( 'id_stock', $id_stock );

		return $movement->save();
	}

	/**
	 * A movement reason that exists, or the default from a setting.
	 *
	 * @param int    $reason_id Reason asked for.
	 * @param string $setting   Setting holding the default.
	 */
	private function reason( int $reason_id, string $setting ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$exists = $reason_id > 0 && null !== $this->db->get_var( $this->db->prepare( 'SELECT 1 FROM %i WHERE id_stock_mvt_reason = %d AND deleted = 0', StockMvtReason::table(), $reason_id ) );

		return $exists ? $reason_id : (int) $this->config->get( $setting, '0' );
	}

	/**
	 * Converts a unit price between two currencies (warehouse ↔ warehouse, supply order → warehouse).
	 *
	 * @param float $price         Price.
	 * @param int   $currency_from Source currency.
	 * @param int   $currency_to   Target currency.
	 */
	public static function convert_price( float $price, int $currency_from, int $currency_to ): float {
		if ( $currency_from === $currency_to ) {
			return $price;
		}
		$from = Currency::find( $currency_from );
		$to   = Currency::find( $currency_to );

		return null === $from || null === $to ? $price : round( Money::convert( $price, (float) $from->get( 'conversion_rate' ), (float) $to->get( 'conversion_rate' ) ), 6 );
	}

	/**
	 * Runs work in one database transaction; rolled back when it returns false or an empty list.
	 *
	 * @param callable $work Work.
	 * @return mixed What the work returned.
	 */
	private function transaction( callable $work ) {
		if ( 0 === $this->depth ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
			$this->db->query( 'START TRANSACTION' );
		}
		++$this->depth;
		$result = $work();
		--$this->depth;
		$ok = false !== $result && array() !== $result;
		if ( 0 === $this->depth ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
			$this->db->query( $ok ? 'COMMIT' : 'ROLLBACK' );
		}
		if ( ! $ok && 0 === $this->depth && '' !== $this->db->last_error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed stock change must leave a trace.
			error_log( '[bs-store] Stock change rolled back: ' . $this->db->last_error );
		}

		return $result;
	}
}
