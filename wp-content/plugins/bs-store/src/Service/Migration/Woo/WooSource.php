<?php
/**
 * Reads a WooCommerce site's database (read-only): posts and their meta, terms, users, options, orders.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

use BlazingSun\Store\Service\Migration\SourceDatabase;

/**
 * Table and meta names are WooCommerce's (includes/data-stores/*, src/Internal/DataStores/Orders/*). Orders are read
 * from the order tables when "High-performance order storage" is on (woocommerce_custom_orders_table_enabled),
 * from posts otherwise; both come out as WooOrderData.
 */
final class WooSource {

	/** Product statuses copied (trash and auto-drafts are not). */
	public const PRODUCT_STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/** Order statuses that are not orders. */
	private const NOT_ORDERS = array( 'trash', 'auto-draft', 'wc-checkout-draft', 'checkout-draft', 'draft' );

	/**
	 * Constructor.
	 *
	 * @param SourceDatabase $db Source database.
	 */
	public function __construct( private readonly SourceDatabase $db ) {}

	/**
	 * Full table name.
	 *
	 * @param string $table Table name without prefix.
	 */
	private function t( string $table ): string {
		return $this->db->table( $table );
	}

	/**
	 * "%d,%d,…" for a list of ids.
	 *
	 * @param int[] $ids Ids.
	 */
	private static function in( array $ids ): string {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * Rows of a query with an id list; empty list = no rows.
	 *
	 * @param string             $sql  Query with %s where the id list goes and placeholders before it.
	 * @param array<int,mixed>   $args Arguments before the ids.
	 * @param int[]              $ids  Ids.
	 * @param array<int,mixed>   $tail Arguments after the ids.
	 * @return array<int,array<string,mixed>>
	 */
	private function with_ids( string $sql, array $args, array $ids, array $tail = array() ): array {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( array() === $ids ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- built from placeholders only.
		return $this->db->rows( $this->db->prepare( sprintf( $sql, self::in( $ids ) ), ...array_merge( $args, $ids, $tail ) ) );
	}

	/**
	 * An option's value ('' when missing).
	 *
	 * @param string $name Option name.
	 */
	public function option( string $name ): string {
		$rows = $this->db->rows( $this->db->prepare( 'SELECT option_value FROM %i WHERE option_name = %s LIMIT 1', $this->t( 'options' ), $name ) );

		return (string) ( $rows[0]['option_value'] ?? '' );
	}

	/**
	 * True when orders live in the order tables (HPOS).
	 */
	public function hpos(): bool {
		return 'yes' === $this->option( 'woocommerce_custom_orders_table_enabled' );
	}

	/**
	 * Number of posts of a type (not in the trash).
	 *
	 * @param string $type Post type.
	 */
	public function count_posts( string $type ): int {
		$rows = $this->db->rows( $this->db->prepare( "SELECT COUNT(*) AS n FROM %i WHERE post_type = %s AND post_status NOT IN ('trash','auto-draft')", $this->t( 'posts' ), $type ) );

		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/**
	 * Number of terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function count_terms( string $taxonomy ): int {
		$rows = $this->db->rows( $this->db->prepare( 'SELECT COUNT(*) AS n FROM %i WHERE taxonomy = %s', $this->t( 'term_taxonomy' ), $taxonomy ) );

		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/**
	 * Number of product reviews.
	 */
	public function count_reviews(): int {
		$rows = $this->db->rows( $this->db->prepare( "SELECT COUNT(*) AS n FROM %i c JOIN %i p ON p.ID = c.comment_post_ID WHERE p.post_type = 'product' AND c.comment_type IN ('review','comment','')", $this->t( 'comments' ), $this->t( 'posts' ) ) );

		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/**
	 * Posts of a type, oldest id first.
	 *
	 * @param string   $type     Post type.
	 * @param string[] $statuses Statuses.
	 * @param int      $limit    Rows.
	 * @param int      $offset   Offset.
	 * @return array<int,array<string,mixed>>
	 */
	public function posts( string $type, array $statuses, int $limit, int $offset ): array {
		$sql = 'SELECT ID, post_title, post_content, post_excerpt, post_status, post_name, post_parent, menu_order, post_date_gmt, post_modified_gmt, post_password FROM %i WHERE post_type = %s AND post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ') ORDER BY ID LIMIT %d OFFSET %d';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.
		return $this->db->rows( $this->db->prepare( $sql, $this->t( 'posts' ), $type, ...array_merge( $statuses, array( $limit, $offset ) ) ) );
	}

	/**
	 * Children of posts (variations of products), by parent, in menu order.
	 *
	 * @param int[]  $parents Parent ids.
	 * @param string $type    Post type of the children.
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public function children( array $parents, string $type ): array {
		$rows = $this->with_ids( "SELECT ID, post_parent, post_status, post_title, menu_order, post_excerpt FROM %%i WHERE post_type = %%s AND post_status NOT IN ('trash','auto-draft') AND post_parent IN (%s) ORDER BY post_parent, menu_order, ID", array( $this->t( 'posts' ), $type ), $parents );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['post_parent'] ][] = $row;
		}

		return $out;
	}

	/**
	 * One meta key of every post of a type: post id => value.
	 *
	 * @param string $key  Meta key.
	 * @param string $type Post type.
	 * @return array<int,string>
	 */
	public function meta_by_key( string $key, string $type ): array {
		$rows = $this->db->rows( $this->db->prepare( "SELECT m.post_id, m.meta_value FROM %i m JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft') ORDER BY m.post_id", $this->t( 'postmeta' ), $this->t( 'posts' ), $key, $type ) );

		return array_map( 'strval', array_column( $rows, 'meta_value', 'post_id' ) );
	}

	/**
	 * Meta of objects: id => key => value (the first value of a key).
	 *
	 * @param string $table  postmeta, termmeta, usermeta or commentmeta.
	 * @param string $column post_id, term_id, user_id or comment_id.
	 * @param int[]  $ids    Object ids.
	 * @return array<int,array<string,string>>
	 */
	public function meta( string $table, string $column, array $ids ): array {
		$rows = $this->with_ids( 'SELECT %%i AS id, meta_key, meta_value FROM %%i WHERE %%i IN (%s) ORDER BY 1, 2', array( $column, $this->t( $table ), $column ), $ids );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['id'] ][ (string) $row['meta_key'] ] ??= (string) $row['meta_value'];
		}

		return $out;
	}

	/**
	 * Terms of objects: object id => taxonomy => term ids (in the order they were given).
	 *
	 * @param int[]    $ids        Object ids.
	 * @param string[] $taxonomies Taxonomies.
	 * @return array<int,array<string,int[]>>
	 */
	public function object_terms( array $ids, array $taxonomies ): array {
		$sql  = 'SELECT r.object_id, tt.taxonomy, tt.term_id FROM %%i r JOIN %%i tt ON tt.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id IN (%s) AND tt.taxonomy IN (' . implode( ',', array_fill( 0, count( $taxonomies ), '%%s' ) ) . ') ORDER BY r.object_id, r.term_order, tt.term_id';
		$rows = $this->with_ids( $sql, array( $this->t( 'term_relationships' ), $this->t( 'term_taxonomy' ) ), $ids, $taxonomies );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['object_id'] ][ (string) $row['taxonomy'] ][] = (int) $row['term_id'];
		}

		return $out;
	}

	/**
	 * Terms of a taxonomy: term_id, name, slug, parent, description, order (term meta "order").
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int,array<string,mixed>> by term id
	 */
	public function terms( string $taxonomy ): array {
		$rows = $this->db->rows( $this->db->prepare( 'SELECT t.term_id, t.name, t.slug, tt.parent, tt.description FROM %i t JOIN %i tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY t.term_id', $this->t( 'terms' ), $this->t( 'term_taxonomy' ), $taxonomy ) );
		$out  = array_column( $rows, null, 'term_id' );
		$meta = $this->meta( 'termmeta', 'term_id', array_keys( $out ) );
		foreach ( $out as $id => $term ) {
			$out[ $id ]['meta'] = $meta[ $id ] ?? array();
		}

		return $out;
	}

	/**
	 * Global product attributes (wc_attribute_taxonomies-style rows of woocommerce_attribute_taxonomies).
	 *
	 * @return array<int,array<string,mixed>> by attribute id
	 */
	public function attribute_taxonomies(): array {
		return array_column( $this->db->rows( $this->db->prepare( 'SELECT * FROM %i ORDER BY attribute_id', $this->t( 'woocommerce_attribute_taxonomies' ) ) ), null, 'attribute_id' );
	}

	/**
	 * Media files: attachment id => [path inside the uploads folder, title, alternative text].
	 *
	 * @param int[] $ids Attachment ids.
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	public function attachments( array $ids ): array {
		$posts = array_column( $this->with_ids( 'SELECT ID, post_title FROM %%i WHERE ID IN (%s)', array( $this->t( 'posts' ) ), $ids ), 'post_title', 'ID' );
		$meta  = $this->meta( 'postmeta', 'post_id', array_keys( $posts ) );
		$out   = array();
		foreach ( $posts as $id => $title ) {
			$out[ (int) $id ] = array( (string) ( $meta[ $id ]['_wp_attached_file'] ?? '' ), (string) $title, (string) ( $meta[ $id ]['_wp_attachment_image_alt'] ?? '' ) );
		}

		return $out;
	}

	/**
	 * Shipping zones, in their order.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function zones(): array {
		return $this->db->rows( $this->db->prepare( 'SELECT * FROM %i ORDER BY zone_order, zone_id', $this->t( 'woocommerce_shipping_zones' ) ) );
	}

	/**
	 * Locations of the shipping zones: zone id => list of [code, type].
	 *
	 * @return array<int,array<int,array{0:string,1:string}>>
	 */
	public function zone_locations(): array {
		$out = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT * FROM %i ORDER BY location_id', $this->t( 'woocommerce_shipping_zone_locations' ) ) ) as $row ) {
			$out[ (int) $row['zone_id'] ][] = array( (string) $row['location_code'], (string) $row['location_type'] );
		}

		return $out;
	}

	/**
	 * Shipping methods of every zone (zone 0 = "everywhere else") with their settings.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function zone_methods(): array {
		$rows = $this->db->rows( $this->db->prepare( 'SELECT * FROM %i ORDER BY zone_id, method_order, instance_id', $this->t( 'woocommerce_shipping_zone_methods' ) ) );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['settings'] = WooMap::unserialize( $this->option( 'woocommerce_' . $row['method_id'] . '_' . $row['instance_id'] . '_settings' ) );
		}

		return $rows;
	}

	/**
	 * Tax rates with their postcode and city limits.
	 *
	 * @return array<int,array<string,mixed>> by rate id
	 */
	public function tax_rates(): array {
		$rates = array_column( $this->db->rows( $this->db->prepare( 'SELECT * FROM %i ORDER BY tax_rate_order, tax_rate_id', $this->t( 'woocommerce_tax_rates' ) ) ), null, 'tax_rate_id' );
		foreach ( $rates as $id => $rate ) {
			$rates[ $id ] += array(
				'postcodes' => array(),
				'cities'    => array(),
			);
		}
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT * FROM %i', $this->t( 'woocommerce_tax_rate_locations' ) ) ) as $location ) {
			if ( isset( $rates[ $location['tax_rate_id'] ] ) ) {
				$rates[ $location['tax_rate_id'] ][ 'postcode' === $location['location_type'] ? 'postcodes' : 'cities' ][] = (string) $location['location_code'];
			}
		}

		return $rates;
	}

	/**
	 * Tax classes: slug => name, the standard class first ('' slug).
	 *
	 * @return array<string,string>
	 */
	public function tax_classes(): array {
		$classes = array( '' => __( 'Standard rate', 'bs-store' ) );
		$rows    = $this->db->rows( $this->db->prepare( 'SELECT name, slug FROM %i ORDER BY tax_rate_class_id', $this->t( 'wc_tax_rate_classes' ) ) );
		if ( array() === $rows ) {
			// Before WooCommerce 3.7 the classes were an option, one name per line.
			foreach ( array_filter( array_map( 'trim', explode( "\n", $this->option( 'woocommerce_tax_classes' ) ) ) ) as $name ) {
				$rows[] = array(
					'name' => $name,
					'slug' => sanitize_title( $name ),
				);
			}
		}

		return $classes + array_column( $rows, 'name', 'slug' );
	}

	/**
	 * Customers: users with the customer role or with orders, oldest first.
	 *
	 * @param int $limit  Rows (0 = count only).
	 * @param int $offset Offset.
	 * @return array<int,array<string,mixed>>|int
	 */
	public function customers( int $limit, int $offset ): array|int {
		$order = $this->hpos()
			? $this->db->prepare( "SELECT customer_id FROM %i WHERE type = 'shop_order' AND customer_id > 0", $this->t( 'wc_orders' ) )
			: $this->db->prepare( "SELECT CAST(meta_value AS UNSIGNED) FROM %i WHERE meta_key = '_customer_user' AND meta_value > 0", $this->t( 'postmeta' ) );
		$where = $this->db->prepare( ' WHERE ID IN (SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s) OR ID IN (', $this->t( 'usermeta' ), $this->db->source_prefix . 'capabilities', '%"customer"%' ) . $order . ')';
		if ( 0 === $limit ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- both parts are prepared above.
			$rows = $this->db->rows( $this->db->prepare( 'SELECT COUNT(*) AS n FROM %i', $this->t( 'users' ) ) . $where );
			return (int) ( $rows[0]['n'] ?? 0 );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- both parts are prepared.
		return $this->db->rows( $this->db->prepare( 'SELECT ID, user_email, user_registered, display_name FROM %i', $this->t( 'users' ) ) . $where . $this->db->prepare( ' ORDER BY ID LIMIT %d OFFSET %d', $limit, $offset ) );
	}

	/**
	 * Number of customers.
	 */
	public function count_customers(): int {
		return (int) $this->customers( 0, 0 );
	}

	/**
	 * Guests: e-mail addresses of orders without a customer account, with their first order's id.
	 *
	 * @param int $limit  Rows (0 = count only).
	 * @param int $offset Offset.
	 * @return array<int,array{email:string,first:int}>|int
	 */
	public function guests( int $limit, int $offset ): array|int {
		$from = $this->hpos()
			? $this->db->prepare( "FROM %i WHERE type = 'shop_order' AND (customer_id = 0 OR customer_id IS NULL) AND billing_email <> '' AND status NOT IN ('trash','auto-draft','wc-checkout-draft')", $this->t( 'wc_orders' ) )
			: $this->db->prepare( "FROM %i m JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = '_billing_email' AND m.meta_value <> '' AND p.post_type = 'shop_order' AND p.post_status NOT IN ('trash','auto-draft','wc-checkout-draft') AND NOT EXISTS (SELECT 1 FROM %i c WHERE c.post_id = p.ID AND c.meta_key = '_customer_user' AND c.meta_value > 0)", $this->t( 'postmeta' ), $this->t( 'posts' ), $this->t( 'postmeta' ) );
		$cols = $this->hpos() ? 'LOWER(billing_email) AS email, MIN(id) AS first ' : 'LOWER(m.meta_value) AS email, MIN(p.ID) AS first ';
		if ( 0 === $limit ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $from is prepared above.
			$rows = $this->db->rows( 'SELECT COUNT(DISTINCT ' . ( $this->hpos() ? 'LOWER(billing_email)' : 'LOWER(m.meta_value)' ) . ') AS n ' . $from );
			return (int) ( $rows[0]['n'] ?? 0 );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $from is prepared above.
		$rows = $this->db->rows( 'SELECT ' . $cols . $from . $this->db->prepare( ' GROUP BY 1 ORDER BY 1 LIMIT %d OFFSET %d', $limit, $offset ) );

		return array_map(
			static fn( array $row ): array => array(
				'email' => (string) $row['email'],
				'first' => (int) $row['first'],
			),
			$rows
		);
	}

	/**
	 * Number of orders or refunds.
	 *
	 * @param string $type shop_order or shop_order_refund.
	 */
	public function count_orders( string $type ): int {
		$table = $this->hpos() ? 'wc_orders' : 'posts';
		$col   = $this->hpos() ? 'type' : 'post_type';
		$state = $this->hpos() ? 'status' : 'post_status';
		$sql   = 'SELECT COUNT(*) AS n FROM %i WHERE %i = %s AND %i NOT IN (' . implode( ',', array_fill( 0, count( self::NOT_ORDERS ), '%s' ) ) . ')';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.
		$rows = $this->db->rows( $this->db->prepare( $sql, $this->t( $table ), $col, $type, $state, ...self::NOT_ORDERS ) );

		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/**
	 * Orders or refunds, oldest id first, as WooOrderData.
	 *
	 * @param string $type   shop_order or shop_order_refund.
	 * @param int    $limit  Rows.
	 * @param int    $offset Offset.
	 * @return array<int,array<string,mixed>>
	 */
	public function orders( string $type, int $limit, int $offset ): array {
		$not = implode( ',', array_fill( 0, count( self::NOT_ORDERS ), '%s' ) );
		if ( ! $this->hpos() ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.
			$posts = $this->db->rows( $this->db->prepare( 'SELECT ID, post_type, post_status, post_parent, post_date_gmt, post_modified_gmt, post_excerpt FROM %i WHERE post_type = %s AND post_status NOT IN (' . $not . ') ORDER BY ID LIMIT %d OFFSET %d', $this->t( 'posts' ), $type, ...array_merge( self::NOT_ORDERS, array( $limit, $offset ) ) ) );
			$meta  = $this->meta( 'postmeta', 'post_id', array_column( $posts, 'ID' ) );
			return array_map( static fn( array $post ): array => WooOrderData::from_legacy( $post, $meta[ (int) $post['ID'] ] ?? array() ), $posts );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.
		$orders = $this->db->rows( $this->db->prepare( 'SELECT * FROM %i WHERE type = %s AND status NOT IN (' . $not . ') ORDER BY id LIMIT %d OFFSET %d', $this->t( 'wc_orders' ), $type, ...array_merge( self::NOT_ORDERS, array( $limit, $offset ) ) ) );

		return $this->from_hpos( $orders );
	}

	/**
	 * Rows of wc_orders with their addresses, operational data and meta, as WooOrderData.
	 *
	 * @param array<int,array<string,mixed>> $orders Rows of wc_orders.
	 * @return array<int,array<string,mixed>>
	 */
	private function from_hpos( array $orders ): array {
		$ids       = array_map( 'intval', array_column( $orders, 'id' ) );
		$addresses = array();
		foreach ( $this->with_ids( 'SELECT * FROM %%i WHERE order_id IN (%s)', array( $this->t( 'wc_order_addresses' ) ), $ids ) as $row ) {
			$addresses[ (int) $row['order_id'] ][] = $row;
		}
		$operational = array_column( $this->with_ids( 'SELECT * FROM %%i WHERE order_id IN (%s)', array( $this->t( 'wc_order_operational_data' ) ), $ids ), null, 'order_id' );
		$meta        = $this->meta( 'wc_orders_meta', 'order_id', $ids );

		return array_map( static fn( array $order ): array => WooOrderData::from_hpos( $order, $addresses[ (int) $order['id'] ] ?? array(), $operational[ $order['id'] ] ?? array(), $meta[ (int) $order['id'] ] ?? array() ), $orders );
	}

	/**
	 * Refunds of orders: parent id => list of WooOrderData.
	 *
	 * @param int[] $parents Order ids.
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public function refunds_of( array $parents ): array {
		$col  = $this->hpos() ? 'parent_order_id' : 'post_parent';
		$type = $this->hpos() ? 'type' : 'post_type';
		$id   = $this->hpos() ? 'id' : 'ID';
		$ids  = array_column( $this->with_ids( 'SELECT %%i AS id FROM %%i WHERE %%i = %%s AND %%i IN (%s)', array( $id, $this->t( $this->hpos() ? 'wc_orders' : 'posts' ), $type, 'shop_order_refund', $col ), $parents ), 'id' );
		$out  = array();
		foreach ( array() === $ids ? array() : $this->orders_by_ids( 'shop_order_refund', array_map( 'intval', $ids ) ) as $refund ) {
			$out[ $refund['parent'] ][] = $refund;
		}

		return $out;
	}

	/**
	 * Orders of a type among these ids.
	 *
	 * @param string $type Type.
	 * @param int[]  $ids  Ids.
	 * @return array<int,array<string,mixed>>
	 */
	public function orders_by_ids( string $type, array $ids ): array {
		if ( ! $this->hpos() ) {
			$posts = $this->with_ids( 'SELECT ID, post_type, post_status, post_parent, post_date_gmt, post_modified_gmt, post_excerpt FROM %%i WHERE post_type = %%s AND ID IN (%s) ORDER BY ID', array( $this->t( 'posts' ), $type ), $ids );
			$meta  = $this->meta( 'postmeta', 'post_id', array_column( $posts, 'ID' ) );
			return array_map( static fn( array $post ): array => WooOrderData::from_legacy( $post, $meta[ (int) $post['ID'] ] ?? array() ), $posts );
		}

		return $this->from_hpos( $this->with_ids( 'SELECT * FROM %%i WHERE type = %%s AND id IN (%s) ORDER BY id', array( $this->t( 'wc_orders' ), $type ), $ids ) );
	}

	/**
	 * Items of orders (the same tables in both storages): order id => list of [id, name, type, meta].
	 *
	 * @param int[] $orders Order (or refund) ids.
	 * @return array<int,array<int,array{id:int,name:string,type:string,meta:array<string,string>}>>
	 */
	public function items( array $orders ): array {
		$rows = $this->with_ids( 'SELECT order_item_id, order_item_name, order_item_type, order_id FROM %%i WHERE order_id IN (%s) ORDER BY order_item_id', array( $this->t( 'woocommerce_order_items' ) ), $orders );
		$meta = $this->meta( 'woocommerce_order_itemmeta', 'order_item_id', array_column( $rows, 'order_item_id' ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['order_id'] ][] = array(
				'id'   => (int) $row['order_item_id'],
				'name' => (string) $row['order_item_name'],
				'type' => (string) $row['order_item_type'],
				'meta' => $meta[ (int) $row['order_item_id'] ] ?? array(),
			);
		}

		return $out;
	}

	/**
	 * Order notes (comments of type order_note, kept on the order id in both storages).
	 *
	 * @param int[] $orders Order ids.
	 * @return array<int,array<int,array<string,mixed>>> order id => notes
	 */
	public function notes( array $orders ): array {
		$rows = $this->with_ids( "SELECT comment_ID, comment_post_ID, comment_content, comment_date_gmt FROM %%i WHERE comment_type = 'order_note' AND comment_post_ID IN (%s) ORDER BY comment_ID", array( $this->t( 'comments' ) ), $orders );
		$meta = $this->meta( 'commentmeta', 'comment_id', array_column( $rows, 'comment_ID' ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$row['customer']                        = '1' === ( $meta[ (int) $row['comment_ID'] ]['is_customer_note'] ?? '' );
			$out[ (int) $row['comment_post_ID'] ][] = $row;
		}

		return $out;
	}

	/**
	 * Id of the source user with an e-mail address, 0 for none.
	 *
	 * @param string $email E-mail address.
	 */
	public function user_id( string $email ): int {
		$rows = $this->db->rows( $this->db->prepare( 'SELECT ID FROM %i WHERE user_email = %s LIMIT 1', $this->t( 'users' ), $email ) );

		return (int) ( $rows[0]['ID'] ?? 0 );
	}

	/**
	 * Coupon post ids by code (lower case).
	 *
	 * @return array<string,int>
	 */
	public function coupon_ids(): array {
		$rows = $this->db->rows( $this->db->prepare( "SELECT ID, LOWER(post_title) AS code FROM %i WHERE post_type = 'shop_coupon' AND post_status <> 'trash' ORDER BY ID", $this->t( 'posts' ) ) );

		return array_map( 'intval', array_column( $rows, 'ID', 'code' ) );
	}
}
