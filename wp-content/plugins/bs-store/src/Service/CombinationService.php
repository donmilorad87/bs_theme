<?php
/**
 * Product combinations (thirty bees Combination and the combination parts of Product): create, update, delete, default.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Image;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\ProductSupplier;
use BlazingSun\Store\Model\SpecificPrice;
use BlazingSun\Store\Model\StockAvailable;
use wpdb;

/**
 * Rules kept on every write: one attribute value per group, no two combinations of a product with the same values,
 * exactly one default combination while the product has any (default_on and product.cache_default_attribute agree),
 * and the product's stock total (combination 0) is the sum of its combinations.
 */
final class CombinationService {

	/**
	 * Constructor.
	 *
	 * @param wpdb         $db    WordPress database object.
	 * @param StockService $stock Quantities.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly StockService $stock
	) {}

	/**
	 * What is wrong with a set of attribute values, '' when nothing is.
	 *
	 * @param int[]           $attribute_ids Value ids.
	 * @param array<int,int>  $group_of      Value id => its group, for the values that exist.
	 * @return string '' | no_attributes | unknown_attribute | one_per_group.
	 */
	public static function attribute_problem( array $attribute_ids, array $group_of ): string {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $attribute_ids ) ) ) );
		if ( array() === $ids ) {
			return 'no_attributes';
		}
		$groups = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $group_of[ $id ] ) ) {
				return 'unknown_attribute';
			}
			$groups[] = $group_of[ $id ];
		}

		return count( $groups ) === count( array_unique( $groups ) ) ? '' : 'one_per_group';
	}

	/**
	 * The combination that already has exactly these values, 0 when none (the one being saved does not count).
	 *
	 * @param int[]            $attribute_ids Value ids.
	 * @param array<int,int[]> $existing      Combination id => value ids.
	 * @param int              $self_id       Combination being saved, 0 for a new one.
	 */
	public static function duplicate_of( array $attribute_ids, array $existing, int $self_id ): int {
		$key = CombinationGenerator::key( $attribute_ids );
		foreach ( $existing as $id => $ids ) {
			if ( (int) $id !== $self_id && CombinationGenerator::key( $ids ) === $key ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Which combination should be the default: the wanted one, else the oldest marked one, else the oldest; 0 when none.
	 *
	 * @param array<int,int> $flags  Combination id => default_on.
	 * @param int            $wanted Combination asked for, 0 for none.
	 */
	public static function next_default( array $flags, int $wanted ): int {
		if ( $wanted > 0 && isset( $flags[ $wanted ] ) ) {
			return $wanted;
		}
		ksort( $flags );
		$marked = array_keys( array_filter( $flags ) );

		return (int) ( $marked[0] ?? array_key_first( $flags ) ?? 0 );
	}

	/**
	 * Signed price impact.
	 *
	 * @param string $type   none | increase | reduction.
	 * @param float  $amount Amount without tax.
	 */
	public static function price_impact( string $type, float $amount ): float {
		return match ( $type ) {
			'increase'  => abs( $amount ),
			'reduction' => -abs( $amount ),
			default     => 0.0,
		};
	}

	/**
	 * References for generated combinations: base_N counting on from the highest N in use; '' for every one without a base.
	 *
	 * @param string   $base  Base reference.
	 * @param string[] $taken References in use.
	 * @param int      $count How many.
	 * @return string[]
	 */
	public static function references( string $base, array $taken, int $count ): array {
		$references = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$next         = ProductDuplicator::next_reference( $base, $taken );
			$taken[]      = $next;
			$references[] = $next;
		}

		return $references;
	}

	/**
	 * Saves a combination with its values, images and quantity.
	 *
	 * @param Combination $combination   Combination with its columns set (id 0 for a new one); id_product is set here.
	 * @param int         $id_product    Product.
	 * @param int[]       $attribute_ids Value ids.
	 * @param int[]       $image_ids     Images of the product that show it.
	 * @param int|null    $quantity      New quantity, null to leave it.
	 * @param bool        $make_default  Make it the default combination.
	 * @return string '' when saved, else an attribute_problem() code, exists or failed.
	 */
	public function save( Combination $combination, int $id_product, array $attribute_ids, array $image_ids, ?int $quantity, bool $make_default ): string {
		$attribute_ids = array_values( array_unique( array_filter( array_map( 'intval', $attribute_ids ) ) ) );
		$problem       = self::attribute_problem( $attribute_ids, $this->attribute_groups( $attribute_ids ) );
		if ( '' !== $problem ) {
			return $problem;
		}
		if ( 0 !== self::duplicate_of( $attribute_ids, $this->existing( $id_product ), $combination->id() ) ) {
			return 'exists';
		}
		$is_new = 0 === $combination->id();
		$combination->set( 'id_product', $id_product );
		if ( ! $combination->save() ) {
			return 'failed';
		}
		$id   = $combination->id();
		$done = Association::replace( 'product_attribute_combination', 'id_product_attribute', $id, 'id_attribute', $attribute_ids );
		$done = Association::replace( 'product_attribute_image', 'id_product_attribute', $id, 'id_image', array_intersect( array_map( 'intval', $image_ids ), $this->image_ids( $id_product ) ) ) && $done;
		if ( ( null !== $quantity || $is_new ) && ! $this->stock->depends_on_stock( $id_product ) ) {
			$done = $this->stock->set_quantity( $id_product, $id, (int) $quantity ) && $done;
		}
		$done = $this->sync_default( $id_product, $make_default ? $id : 0 ) && $done;

		return $done ? '' : 'failed';
	}

	/**
	 * Deletes a combination of a product with its links, stock row, supplier rows and specific prices.
	 *
	 * @param int $id_product Product.
	 * @param int $id         Combination.
	 */
	public function delete( int $id_product, int $id ): bool {
		$combination = Combination::find( $id );
		if ( null === $combination || (int) $combination->get( 'id_product' ) !== $id_product ) {
			return false;
		}
		$done  = $combination->delete();
		$where = array( 'id_product_attribute' => $id );
		foreach ( array( $this->table( 'product_attribute_combination' ), $this->table( 'product_attribute_image' ), StockAvailable::table(), ProductSupplier::table(), SpecificPrice::table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
			$done = false !== $this->db->delete( $table, $where, array( '%d' ) ) && $done;
		}
		$left = $this->stock->depends_on_stock( $id_product ) ? null : array_keys( $this->existing( $id_product ) );
		// Quantities from the warehouses are left to StockService::synchronize(). Re-setting a remaining combination's own quantity makes StockService sum the combinations into the total again.
		if ( null !== $left ) {
			$done = ( array() === $left
				? $this->stock->set_quantity( $id_product, 0, 0 )
				: $this->stock->set_quantity( $id_product, (int) $left[0], $this->stock->quantity( $id_product, (int) $left[0] ) ) ) && $done;
		}
		$done = $this->sync_default( $id_product, 0 ) && $done;

		return $this->logged( $done, 'Deleting combination ' . $id );
	}

	/**
	 * Makes one combination the default of its product (or repairs the default when $wanted is 0).
	 *
	 * @param int $id_product Product.
	 * @param int $wanted     Combination to make the default, 0 to keep or pick one.
	 */
	public function sync_default( int $id_product, int $wanted ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$rows  = $this->db->get_results( $this->db->prepare( 'SELECT id_product_attribute, default_on FROM %i WHERE id_product = %d', Combination::table(), $id_product ), ARRAY_A );
		$flags = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$flags[ (int) $row['id_product_attribute'] ] = (int) $row['default_on'];
		}
		$default = self::next_default( $flags, $wanted );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$done = 0 === $default || false !== $this->db->query( $this->db->prepare( 'UPDATE %i SET default_on = IF(id_product_attribute = %d, 1, 0) WHERE id_product = %d', Combination::table(), $default, $id_product ) );
		$done = false !== $this->db->update( Product::table(), array( 'cache_default_attribute' => $default ), array( 'id_product' => $id_product ), array( '%d' ), array( '%d' ) ) && $done;
		// phpcs:enable

		return $this->logged( $done, 'Setting the default combination of product ' . $id_product );
	}

	/**
	 * Creates the combinations the generator finds for the chosen values.
	 *
	 * @param int                                       $id_product Product.
	 * @param array<int,int[]>                          $groups     Attribute group => chosen value ids.
	 * @param array<int,array{price:float,weight:float}> $impacts    Value id => impacts added to each combination holding it.
	 * @param int                                       $quantity   Quantity of each new combination.
	 * @param string                                    $reference  Base reference ('' for none).
	 * @return array{created:int,truncated:bool,failed:int}
	 */
	public function generate( int $id_product, array $groups, array $impacts, int $quantity, string $reference ): array {
		$found  = CombinationGenerator::generate( $groups, $this->existing( $id_product ) );
		$refs   = self::references( $reference, '' === $reference ? array() : $this->references_like( $reference ), count( $found['sets'] ) );
		$result = array(
			'created'   => 0,
			'truncated' => $found['truncated'],
			'failed'    => 0,
		);
		foreach ( $found['sets'] as $index => $set ) {
			$combination = new Combination(
				array(
					'reference' => $refs[ $index ],
					'price'     => array_sum( array_map( static fn( int $id ): float => $impacts[ $id ]['price'] ?? 0.0, $set ) ),
					'weight'    => array_sum( array_map( static fn( int $id ): float => $impacts[ $id ]['weight'] ?? 0.0, $set ) ),
				)
			);
			'' === $this->save( $combination, $id_product, $set, array(), $quantity, false ) ? ++$result['created'] : ++$result['failed'];
		}

		return $result;
	}

	/**
	 * Combinations of a product with their value ids.
	 *
	 * @param int $id_product Product.
	 * @return array<int,int[]> Combination id => value ids.
	 */
	public function existing( int $id_product ): array {
		$sets = array();
		foreach ( ( new ProductRepository( $this->db ) )->combinations( $id_product ) as $row ) {
			$sets[ (int) $row['id_product_attribute'] ] = $row['attributes'];
		}

		return $sets;
	}

	/**
	 * Group of each attribute value that exists.
	 *
	 * @param int[] $attribute_ids Value ids.
	 * @return array<int,int> Value id => group id.
	 */
	private function attribute_groups( array $attribute_ids ): array {
		if ( array() === $attribute_ids ) {
			return array();
		}
		$in = implode( ', ', array_fill( 0, count( $attribute_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only %d placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT id_attribute, id_attribute_group FROM %i WHERE id_attribute IN ({$in})", $this->table( 'attribute' ), ...$attribute_ids ), ARRAY_A );

		return array_column( is_array( $rows ) ? $rows : array(), 'id_attribute_group', 'id_attribute' );
	}

	/**
	 * Images of a product.
	 *
	 * @param int $id_product Product.
	 * @return int[]
	 */
	private function image_ids( int $id_product ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT id_image FROM %i WHERE id_product = %d', Image::table(), $id_product ) );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Combination references of the shop that start with base_.
	 *
	 * @param string $base Base reference.
	 * @return string[]
	 */
	private function references_like( string $base ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$refs = $this->db->get_col( $this->db->prepare( 'SELECT reference FROM %i WHERE reference LIKE %s', Combination::table(), $this->db->esc_like( $base . '_' ) . '%' ) );

		return is_array( $refs ) ? array_map( 'strval', $refs ) : array();
	}

	/**
	 * Full name of a store table.
	 *
	 * @param string $table Table without prefix.
	 */
	private function table( string $table ): string {
		return $this->db->prefix . 'bs_store_' . $table;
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
