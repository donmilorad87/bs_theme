<?php
/**
 * Copies a thirty bees / PrestaShop 1.6 shop, a chunk of rows per request.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

use BlazingSun\Store\Service\CategoryTree;
use wpdb;

/**
 * The state is a plain array kept by the admin page between requests: source key, language, keep_ids, dry,
 * tables (source tables found by inspect()), index and offset (where the run is), report (per table: read,
 * created, updated, skipped, problems), deferred (references to rows copied later), done.
 */
final class ShopImport {

	/** Problems kept per table. */
	private const MAX_PROBLEMS = 30;

	/**
	 * Constructor.
	 *
	 * @param wpdb           $db     WordPress database object.
	 * @param SourceDatabase $source Source database.
	 * @param IdMap          $map    Id map.
	 * @param MediaFetcher   $media  File copier.
	 * @param RowWriter      $writer Writer.
	 * @param string[]          $names  Setting names of our settings screens (besides those already saved).
	 * @param SourceReader|null $reader Reader of a shop of another kind; null = a thirty bees / PrestaShop 1.6 shop.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly SourceDatabase $source,
		private readonly IdMap $map,
		private readonly MediaFetcher $media,
		private readonly RowWriter $writer,
		private readonly array $names = array(),
		private readonly ?SourceReader $reader = null
	) {}

	/**
	 * Steps of the run.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function steps(): array {
		return null === $this->reader ? Plan::steps() : $this->reader->steps();
	}

	/**
	 * Reads what the source shop has: its tables (key columns, columns), languages, default language.
	 *
	 * @param SourceDatabase $source Source database.
	 * @return array{tables:array<string,array{key:string[],columns:string[],rows:int}>,languages:array<int,string>,default_lang:int}|string Layout, or why it is not a shop.
	 */
	public static function inspect( SourceDatabase $source ): array|string {
		$like = $source->esc_like( $source->source_prefix ) . '%';
		$cols = $source->rows( $source->prepare( 'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, COLUMN_KEY AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s ORDER BY TABLE_NAME, ORDINAL_POSITION', $like ) );
		$rows = $source->rows( $source->prepare( 'SELECT TABLE_NAME AS t, TABLE_ROWS AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $like ) );
		$cut  = strlen( $source->source_prefix );
		$out  = array();
		foreach ( $cols as $col ) {
			$table                      = substr( (string) $col['t'], $cut );
			$out[ $table ]['columns'][] = (string) $col['c'];
			$out[ $table ]['key']     ??= array();
			$out[ $table ]['rows']      = 0;
			if ( 'PRI' === $col['k'] ) {
				$out[ $table ]['key'][] = (string) $col['c'];
			}
		}
		foreach ( $rows as $row ) {
			if ( isset( $out[ substr( (string) $row['t'], $cut ) ] ) ) {
				$out[ substr( (string) $row['t'], $cut ) ]['rows'] = (int) $row['n'];
			}
		}
		if ( ! isset( $out['configuration'], $out['product'], $out['lang'] ) ) {
			return __( 'No thirty bees or PrestaShop 1.6 shop was found in this database with this table prefix.', 'bs-store' );
		}
		$langs = $source->rows( $source->prepare( 'SELECT id_lang, name FROM %i ORDER BY id_lang', $source->table( 'lang' ) ) );
		$def   = $source->rows( $source->prepare( 'SELECT value FROM %i WHERE name = %s LIMIT 1', $source->table( 'configuration' ), 'PS_LANG_DEFAULT' ) );

		return array(
			'tables'       => $out,
			'languages'    => array_column( $langs, 'name', 'id_lang' ),
			'default_lang' => (int) ( $def[0]['value'] ?? 1 ),
		);
	}

	/**
	 * Source tables that hold rows but are not copied, with the reason.
	 *
	 * @param array<string,array{rows:int}> $tables Source tables.
	 * @return array<string,string>
	 */
	public static function not_copied( array $tables ): array {
		$steps  = Plan::steps();
		$folded = array_merge( ...array_values( array_map( static fn( array $step ): array => $step['fold'] ?? array(), $steps ) ) );
		$out    = array();
		foreach ( $tables as $table => $info ) {
			$base = (string) preg_replace( '/_(lang|shop)$/', '', $table );
			if ( $info['rows'] > 0 && ! isset( $steps[ $table ] ) && ! isset( $steps[ $base ] ) && ! in_array( $table, $folded, true ) ) {
				$out[ $table ] = Plan::not_copied_reason( $table );
			}
		}

		return $out;
	}

	/**
	 * Runs the next chunk.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed> State moved on; done is true at the end.
	 */
	public function run_chunk( array $state ): array {
		$steps  = $this->steps();
		$tables = array_keys( $steps );
		$budget = Plan::CHUNK;
		$total  = count( $tables );
		while ( $budget > 0 && $state['index'] < $total ) {
			$table           = $tables[ $state['index'] ];
			$limit           = min( $budget, (int) ( $steps[ $table ]['chunk'] ?? Plan::CHUNK ) );
			[ $rows, $used ] = $this->copyable( $state, $table ) ? $this->read( $state, $table, $steps[ $table ], $limit ) : array( array(), 0 );
			foreach ( $rows as $row ) {
				$state = $this->copy_row( $state, $table, $steps[ $table ], $row );
			}
			$state['offset'] += $used;
			$budget          -= max( 1, count( $rows ) );
			if ( $used < $limit || 'configuration' === $table ) {
				++$state['index'];
				$state['offset'] = 0;
			}
			if ( isset( $steps[ $table ]['chunk'] ) && array() !== $rows ) {
				break;
			}
		}
		if ( $state['index'] >= $total ) {
			$state         = $state['dry'] ? $state : $this->finish( $state );
			$state['done'] = true;
		}

		return $state;
	}

	/**
	 * True when both shops have the table (a reader's steps are always our tables).
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $table Table.
	 */
	private function copyable( array $state, string $table ): bool {
		return ( null !== $this->reader || isset( $state['tables'][ $table ] ) ) && array() !== $this->writer->schema( $table )['columns'];
	}

	/**
	 * The next source rows of a step, folded with their _lang and _shop rows.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $table Table.
	 * @param array<string,mixed> $step  Step options.
	 * @param int                 $limit Rows.
	 * @return array{0:array<int,array<string,mixed>>,1:int} Rows, and source items read.
	 */
	private function read( array $state, string $table, array $step, int $limit ): array {
		if ( null !== $this->reader ) {
			return $this->reader->rows( $state, $table, $step, $limit );
		}
		$rows = $this->read_shop( $state, $table, $step, $limit );

		return array( $rows, count( $rows ) );
	}

	/**
	 * The next rows of a thirty bees step.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $table Table.
	 * @param array<string,mixed> $step  Step options.
	 * @param int                 $limit Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function read_shop( array $state, string $table, array $step, int $limit ): array {
		if ( 'configuration' === $table ) {
			return 0 === $state['offset'] ? $this->configuration( $state ) : array();
		}
		$info  = $state['tables'][ $table ];
		$order = $step['order'] ?? ( array() !== $info['key'] ? $info['key'] : array( $info['columns'][0] ) );
		$where = ! empty( $step['lang_rows'] ) && in_array( 'id_lang', $info['columns'], true ) ? $this->source->prepare( ' WHERE id_lang = %d', $state['lang'] ) : '';
		$sql   = 'SELECT * FROM %i' . $where . ' ORDER BY ' . implode( ', ', array_fill( 0, count( $order ), '%i' ) ) . ' LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders; $where is prepared above.
		$rows = $this->source->rows( $this->source->prepare( $sql, $this->source->table( $table ), ...array_merge( $order, array( $limit, (int) $state['offset'] ) ) ) );
		if ( 1 !== count( $info['key'] ) || array() === $rows ) {
			return $this->with_types( $step, $rows );
		}
		$key  = $info['key'][0];
		$ids  = array_map( 'intval', array_column( $rows, $key ) );
		$lang = $this->related( $state, $table . '_lang', $key, $ids, array( 'id_lang' => (int) $state['lang'] ) );
		$shop = array();
		foreach ( array_merge( array( $table . '_shop' ), $step['fold'] ?? array() ) as $related ) {
			$shop[] = $this->related( $state, $related, $key, $ids, array() );
		}
		foreach ( $rows as $i => $row ) {
			$id = (int) $row[ $key ];
			foreach ( $shop as $n => $extra ) {
				$row = RowMapper::fold( $row, 0 === $n ? ( $lang[ $id ] ?? null ) : null, $extra[ $id ] ?? null );
			}
			$rows[ $i ] = $row;
		}

		return $rows;
	}

	/**
	 * Rows of a _lang or _shop table for these ids (shop 1, the chosen language), by id.
	 *
	 * @param array<string,mixed> $state  State.
	 * @param string              $table  Related table.
	 * @param string              $key    Id column.
	 * @param int[]               $ids    Ids.
	 * @param array<string,int>   $filter Extra column = value conditions.
	 * @return array<int,array<string,mixed>>
	 */
	private function related( array $state, string $table, string $key, array $ids, array $filter ): array {
		if ( ! isset( $state['tables'][ $table ] ) ) {
			return array();
		}
		if ( in_array( 'id_shop', $state['tables'][ $table ]['columns'], true ) ) {
			$filter['id_shop'] = 1;
		}
		$sql  = 'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')' . str_repeat( ' AND %i = %d', count( $filter ) );
		$args = array_merge( array( $this->source->table( $table ), $key ), $ids );
		foreach ( $filter as $column => $value ) {
			array_push( $args, $column, $value );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.
		$rows = $this->source->rows( $this->source->prepare( $sql, ...$args ) );

		return array_column( $rows, null, $key );
	}

	/**
	 * Adds the parent rule's type to rule values (_type), so their id_item can be rewritten.
	 *
	 * @param array<string,mixed>            $step Step options.
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function with_types( array $step, array $rows ): array {
		if ( ! isset( $step['type_of'] ) || array() === $rows ) {
			return $rows;
		}
		[ $parent, $key ] = $step['type_of'];
		$ids              = array_map( 'intval', array_column( $rows, $key ) );
		$sql              = 'SELECT %i, type FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.
		$types = array_column( $this->source->rows( $this->source->prepare( $sql, $key, $this->source->table( $parent ), $key, ...$ids ) ), 'type', $key );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['_type'] = (string) ( $types[ $row[ $key ] ] ?? '' );
		}

		return $rows;
	}

	/**
	 * Settings of the source as rows of our configuration table (global scope); skipped names go into the report.
	 *
	 * @param array<string,mixed> $state State (report is written by reference through the return value of copy_row).
	 * @return array<int,array<string,mixed>>
	 */
	private function configuration( array $state ): array {
		$rows = $this->source->rows( $this->source->prepare( 'SELECT * FROM %i', $this->source->table( 'configuration' ) ) );
		$lang = isset( $state['tables']['configuration_lang'] )
			? array_column( $this->source->rows( $this->source->prepare( 'SELECT id_configuration, value FROM %i WHERE id_lang = %d', $this->source->table( 'configuration_lang' ), $state['lang'] ) ), 'value', 'id_configuration' )
			: array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one read.
		$ours      = $this->db->get_col( $this->db->prepare( 'SELECT DISTINCT name FROM %i', $this->db->prefix . 'bs_store_configuration' ) );
		$converted = ConfigMap::convert( ConfigMap::values( $rows, $lang ), array_merge( is_array( $ours ) ? $ours : array(), $this->names ), $this->map, (bool) $state['dry'] );
		$out       = array();
		foreach ( $converted['values'] as $name => $value ) {
			$out[] = array(
				'id_configuration' => $name,
				'name'             => $name,
				'value'            => $value,
				'id_shop_group'    => 0,
				'id_shop'          => 0,
			);
		}
		$out[] = array( '_skipped' => $converted['skipped'] );

		return $out;
	}

	/**
	 * Copies one row and counts it.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $table Table.
	 * @param array<string,mixed> $step  Step options.
	 * @param array<string,mixed> $row   Folded source row.
	 * @return array<string,mixed>
	 */
	private function copy_row( array $state, string $table, array $step, array $row ): array {
		if ( isset( $row['_skipped'] ) ) {
			foreach ( $row['_skipped'] as $name => $reason ) {
				$state = self::problem( $state, $table, $name . ': ' . $reason );
			}
			return $state;
		}
		$state['report'][ $table ]['read'] = ( $state['report'][ $table ]['read'] ?? 0 ) + 1;
		$ours                              = (array) ( $row['_ours'] ?? array() );
		foreach ( (array) ( $row['_problems'] ?? array() ) as $note ) {
			$state = self::problem( $state, $table, (string) $note );
		}
		if ( '' !== (string) ( $row['_skip'] ?? '' ) ) {
			return self::count( self::problem( $state, $table, (string) $row['_skip'] ), $table, 'skipped' );
		}
		unset( $row['_ours'], $row['_problems'], $row['_skip'] );
		$rewritten        = RowMapper::rewrite( $table, $row, $this->map, (bool) $state['dry'] );
		$rewritten['row'] = $ours + $rewritten['row'];
		foreach ( $rewritten['problems'] as $problem ) {
			$state = self::problem( $state, $table, $problem );
		}
		$shaped = RowMapper::shape( $table, $rewritten['row'], $this->writer->schema( $table )['columns'] );
		foreach ( $shaped['problems'] as $problem ) {
			$state = self::problem( $state, $table, $problem );
		}
		$extra = $rewritten['skip'] ? __( 'Left out: it links to a row that was not copied.', 'bs-store' ) : $this->extras( $state, $table, $step, $row, $shaped['row'] );
		if ( is_string( $extra ) ) {
			return self::count( self::problem( $state, $table, $extra ), $table, 'skipped' );
		}
		[ $status, $key ] = $this->writer->write( $table, $extra, $step['match'] ?? array() );
		if ( 'skipped' === $status ) {
			$state = self::problem( $state, $table, __( 'A row could not be written; the database error is in the PHP error log.', 'bs-store' ) );
		}
		foreach ( 'skipped' !== $status ? $rewritten['deferred'] : array() as $column => [ $entity, $old ] ) {
			$state['deferred'][] = array( $table, $key, $column, $entity, $old );
		}

		return self::count( $state, $table, $status );
	}

	/**
	 * Files (media library) and the WordPress user of a customer; a string when the row must be left out.
	 *
	 * @param array<string,mixed> $state  State.
	 * @param string              $table  Table.
	 * @param array<string,mixed> $step   Step options.
	 * @param array<string,mixed> $source Folded source row.
	 * @param array<string,mixed> $row    Shaped row.
	 * @return array<string,mixed>|string
	 */
	private function extras( array $state, string $table, array $step, array $source, array $row ): array|string {
		if ( 'customer' === $table ) {
			return $this->user( $state, $source, $row );
		}
		if ( ! isset( $step['media'] ) ) {
			return $row;
		}
		[ $column, $kind, $required ] = $step['media'];
		$id                           = (int) ( $source[ Plan::pk_of( $table ) ] ?? 0 );
		[ $path, $name, $title ]      = $source['_media'] ?? match ( $kind ) {
			'product'  => array( ImagePath::product( $id ), '', (string) ( $source['legend'] ?? '' ) ),
			'download' => isset( $source['filename'] )
				? array( ImagePath::download( (string) $source['filename'] ), (string) $source['display_filename'], (string) $source['display_filename'] )
				: array( ImagePath::download( (string) ( $source['file'] ?? '' ) ), (string) ( $source['file_name'] ?? '' ), (string) ( $source['name'] ?? '' ) ),
			default    => array( ImagePath::of( $kind, $id ), '', (string) ( $source['name'] ?? '' ) ),
		};
		$media = $state['dry'] ? 0 : $this->media_id( $path, $title, $name, 'download' !== $kind );
		if ( is_string( $media ) || ( $state['dry'] && $required && ! $this->media->enabled() ) ) {
			return $required ? ( is_string( $media ) ? $media : __( 'No shop address or folder was given, so files cannot be copied.', 'bs-store' ) ) : $row;
		}
		if ( $media > 0 ) {
			$row[ $column ] = $media;
		}

		return $row;
	}

	/**
	 * The media-library id of a source file: copied by an earlier run, or copied now.
	 *
	 * @param string $path       Path in the source shop.
	 * @param string $title      Title.
	 * @param string $name       File name ('' = from the path).
	 * @param bool   $image_only Images only.
	 * @return int|string Attachment id, or why it failed.
	 */
	private function media_id( string $path, string $title, string $name, bool $image_only ): int|string {
		if ( '' === $path || ! $this->media->enabled() ) {
			return __( 'No shop address or folder was given, so files cannot be copied.', 'bs-store' );
		}
		$known = (int) $this->map->get( 'media', $path );
		if ( $known > 0 && null !== get_post( $known ) ) {
			return $known;
		}
		$id = $this->media->fetch( $path, $title, $image_only, $name );
		if ( is_int( $id ) ) {
			$this->map->add( 'media', $path, (string) $id, true );
		}

		return $id;
	}

	/**
	 * Gives a customer row its WordPress user: the user with that email, or a new one (random password, no e-mail).
	 *
	 * @param array<string,mixed> $state  State.
	 * @param array<string,mixed> $source Source row.
	 * @param array<string,mixed> $row    Shaped row.
	 * @return array<string,mixed>|string
	 */
	private function user( array $state, array $source, array $row ): array|string {
		$email = sanitize_email( (string) ( $source['email'] ?? '' ) );
		if ( '' === $email ) {
			/* translators: %s: e-mail address. */
			return sprintf( __( '"%s" is not a valid e-mail address.', 'bs-store' ), (string) ( $source['email'] ?? '' ) );
		}
		if ( ! empty( $source['_no_user'] ) ) {
			// A guest buys without an account.
			return array(
				'email'   => $email,
				'id_user' => 0,
			) + $row;
		}
		$user = get_user_by( 'email', $email );
		if ( false === $user && ! $state['dry'] ) {
			$id = wp_insert_user(
				array(
					'user_login' => $email,
					'user_email' => $email,
					'user_pass'  => wp_generate_password( 24 ),
					'role'       => 'subscriber',
					'first_name' => (string) ( $row['firstname'] ?? '' ),
					'last_name'  => (string) ( $row['lastname'] ?? '' ),
				)
			);
			if ( is_wp_error( $id ) ) {
				/* translators: 1: e-mail address, 2: reason. */
				return sprintf( __( 'The WordPress account of %1$s could not be created: %2$s', 'bs-store' ), $email, $id->get_error_message() );
			}
			$this->map->add( 'wp_user', 'customer:' . (string) ( $source['id_customer'] ?? '' ), (string) $id, true );
			$user = get_userdata( $id );
		}
		$row['email']   = $email;
		$row['id_user'] = false === $user ? 0 : $user->ID;

		return $row;
	}

	/**
	 * After the last step: deferred references, the category tree, and a signal that the catalogue changed.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private function finish( array $state ): array {
		foreach ( $state['deferred'] as [ $table, $key, $column, $entity, $old ] ) {
			$new = $this->map->get( $entity, (string) $old );
			if ( null === $new ) {
				/* translators: 1: column, 2: id, 3: table. */
				$state = self::problem( $state, $table, sprintf( __( '%1$s %2$s points to a %3$s row that was not copied.', 'bs-store' ), $column, $old, $entity ) );
			} elseif ( array() !== $key ) {
				$this->writer->update( $table, array( $column => $new ), $key );
			}
		}
		$state['deferred'] = array();
		self::rebuild_categories( $this->db );
		do_action( 'bs_store_catalog_changed' );

		return $state;
	}

	/**
	 * Recomputes depth, nested-set bounds and positions of every category (Service\CategoryTree); after an import and an undo.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public static function rebuild_categories( wpdb $db ): void {
		$table = $db->prefix . 'bs_store_category';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $db->get_results( $db->prepare( 'SELECT id_category, id_parent, position FROM %i', $table ), ARRAY_A );
		foreach ( CategoryTree::compute( array_column( is_array( $rows ) ? $rows : array(), null, 'id_category' ) ) as $id => $values ) {
			if ( false === $db->update( $table, $values, array( 'id_category' => $id ) ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
				error_log( '[bs-store] Shop import: updating the category tree failed: ' . $db->last_error );
			}
		}
		// phpcs:enable
	}

	/**
	 * Adds a problem to a table's report (the first ones are kept, the rest counted).
	 *
	 * @param array<string,mixed> $state   State.
	 * @param string              $table   Table.
	 * @param string              $problem Problem.
	 * @return array<string,mixed>
	 */
	private static function problem( array $state, string $table, string $problem ): array {
		$state['report'][ $table ]['problem_count'] = ( $state['report'][ $table ]['problem_count'] ?? 0 ) + 1;
		if ( count( $state['report'][ $table ]['problems'] ?? array() ) < self::MAX_PROBLEMS ) {
			$state['report'][ $table ]['problems'][] = $problem;
		}

		return $state;
	}

	/**
	 * Counts a row as created, updated or skipped.
	 *
	 * @param array<string,mixed> $state  State.
	 * @param string              $table  Table.
	 * @param string              $status Status.
	 * @return array<string,mixed>
	 */
	private static function count( array $state, string $table, string $status ): array {
		$state['report'][ $table ][ $status ] = ( $state['report'][ $table ][ $status ] ?? 0 ) + 1;

		return $state;
	}
}
