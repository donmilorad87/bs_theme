<?php
/**
 * Base class of every store model: one class per table, described by definition().
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

use InvalidArgumentException;
use wpdb;

/**
 * Casts, validates, reads and writes one row. Columns are read and written with get() / set(),
 * which only accept the columns listed in definition() — the store has well over a hundred tables,
 * so the column list lives in one array per model instead of a getter and setter per column.
 *
 * definition(): table (without prefix), primary, fields: name => type, required?, size?, validate?, default?.
 * A table with a `deleted` column is soft-deleted; `date_add` / `date_upd` are filled in on save.
 */
abstract class ObjectModel {

	public const TYPE_INT    = 'int';
	public const TYPE_BOOL   = 'bool';
	public const TYPE_FLOAT  = 'float';
	public const TYPE_STRING = 'string';
	public const TYPE_HTML   = 'html';
	public const TYPE_DATE   = 'date';

	/** Patterns behind the `validate` key of a field. */
	private const PATTERNS = array(
		'generic_name' => '/^[^<>={}]*$/u',
		'iso_code'     => '/^[a-zA-Z]{2,3}$/',
		'state_iso'    => '/^[a-zA-Z0-9]{1,4}(-[a-zA-Z0-9]{1,3})?$/',
		'numeric_iso'  => '/^[0-9]{2,3}$/',
		'zip_format'   => '/^[NLCnlc 0-9-]+$/',
		'post_code'    => '/^[a-zA-Z 0-9-]+$/',
		'unsigned'     => '/^[0-9]+(\.[0-9]+)?$/',
		'email'        => '/^[^@\s<>]+@[^@\s<>]+\.[^@\s<>]+$/',
		'catalog_name' => '/^[^<>;{}]*$/u',
		'link_rewrite' => '/^[_a-zA-Z0-9\pL\pM-]+$/u',
		'color'        => '/^(#[0-9a-fA-F]{6}|[a-zA-Z0-9-]*)$/',
		'group_type'   => '/^(select|radio|color)$/',
	);

	/**
	 * Primary key; 0 until the row is saved.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * Column values, cast to their type.
	 *
	 * @var array<string,int|float|string>
	 */
	private array $values = array();

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	abstract public static function definition(): array;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $row Column values (a database row or form input); unknown keys are ignored.
	 */
	final public function __construct( array $row = array() ) {
		$definition = static::definition();
		foreach ( $definition['fields'] as $field => $spec ) {
			$this->values[ $field ] = self::cast( $spec['type'], $row[ $field ] ?? $spec['default'] ?? '' );
		}
		$this->id = (int) ( $row[ $definition['primary'] ] ?? 0 );
	}

	/**
	 * Primary key, 0 for a row that is not saved yet.
	 */
	public function id(): int {
		return $this->id;
	}

	/**
	 * Value of a column.
	 *
	 * @param string $field Column name.
	 * @return int|float|string
	 * @throws InvalidArgumentException When the model has no such column.
	 */
	public function get( string $field ) {
		if ( ! array_key_exists( $field, $this->values ) ) {
			throw new InvalidArgumentException( esc_html( static::class . ' has no column ' . $field ) );
		}

		return $this->values[ $field ];
	}

	/**
	 * Sets a column; the value is cast to the column's type.
	 *
	 * @param string $field Column name.
	 * @param mixed  $value New value.
	 * @throws InvalidArgumentException When the model has no such column.
	 */
	public function set( string $field, $value ): void {
		$fields = static::definition()['fields'];
		if ( ! isset( $fields[ $field ] ) ) {
			throw new InvalidArgumentException( esc_html( static::class . ' has no column ' . $field ) );
		}
		$this->values[ $field ] = self::cast( $fields[ $field ]['type'], $value );
	}

	/**
	 * Checks every column.
	 *
	 * @return array<string,string> Column => 'required' | 'too_long' | 'invalid'; empty when the row may be saved.
	 */
	public function validate(): array {
		$errors = array();
		foreach ( static::definition()['fields'] as $field => $spec ) {
			$value = $this->values[ $field ];
			$empty = '' === $value || ( 0 === $value && self::TYPE_INT === $spec['type'] );
			if ( $empty ) {
				if ( ! empty( $spec['required'] ) ) {
					$errors[ $field ] = 'required';
				}
				continue;
			}
			if ( isset( $spec['size'] ) && mb_strlen( (string) $value ) > $spec['size'] ) {
				$errors[ $field ] = 'too_long';
			} elseif ( isset( $spec['validate'] ) && 1 !== preg_match( self::PATTERNS[ $spec['validate'] ], (string) $value ) ) {
				$errors[ $field ] = 'invalid';
			}
		}

		return $errors;
	}

	/**
	 * Inserts or updates the row. Nothing is written when validate() reports an error.
	 */
	public function save(): bool {
		if ( array() !== $this->validate() ) {
			return false;
		}
		$db         = self::db();
		$definition = static::definition();
		$now        = current_time( 'mysql' );
		if ( isset( $definition['fields']['date_upd'] ) ) {
			$this->values['date_upd'] = $now;
		}
		if ( 0 === $this->id && isset( $definition['fields']['date_add'] ) ) {
			$this->values['date_add'] = $now;
		}

		$formats = array();
		foreach ( $definition['fields'] as $spec ) {
			$formats[] = self::format( $spec['type'] );
		}

		if ( 0 === $this->id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $db->insert( static::table(), $this->values, $formats );
			if ( $done ) {
				$this->id = (int) $db->insert_id;
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $db->update( static::table(), $this->values, array( $definition['primary'] => $this->id ), $formats, array( '%d' ) );
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Saving ' . static::class . ' failed: ' . $db->last_error );
		}

		return $done;
	}

	/**
	 * Deletes the row; a table with a `deleted` column keeps it and only flags it, so old orders can still show it.
	 */
	public function delete(): bool {
		if ( 0 === $this->id ) {
			return false;
		}
		$definition = static::definition();
		$where      = array( $definition['primary'] => $this->id );
		if ( isset( $definition['fields']['deleted'] ) ) {
			$this->values['deleted'] = 1;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			return false !== self::db()->update( static::table(), array( 'deleted' => 1 ), $where, array( '%d' ), array( '%d' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return false !== self::db()->delete( static::table(), $where, array( '%d' ) );
	}

	/**
	 * Full table name.
	 */
	public static function table(): string {
		return self::db()->prefix . 'bs_store_' . static::definition()['table'];
	}

	/**
	 * Loads one row.
	 *
	 * @param int $id Primary key.
	 */
	public static function find( int $id ): ?static {
		$db = self::db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the admin screens need fresh rows.
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE %i = %d', static::table(), static::definition()['primary'], $id ), ARRAY_A );

		return is_array( $row ) ? new static( $row ) : null;
	}

	/**
	 * One page of rows for a list screen.
	 *
	 * @param array{search?:string,where?:array<string,int|string>,like?:array<string,string>,orderby?:string,order?:string,per_page?:int,paged?:int} $args Filters (where: equals, like: contains); unknown columns are ignored.
	 * @return array{rows:static[],total:int}
	 */
	public static function paginate( array $args = array() ): array {
		$db         = self::db();
		$definition = static::definition();
		$fields     = $definition['fields'];
		$where      = array( '1 = 1' );
		$params     = array();

		if ( isset( $fields['deleted'] ) ) {
			$where[] = '`deleted` = 0';
		}
		foreach ( array_intersect_key( $args['where'] ?? array(), $fields ) as $field => $value ) {
			$where[]  = '%i = ' . self::format( $fields[ $field ]['type'] );
			$params[] = $field;
			$params[] = $value;
		}
		// Column filters of a list: the column contains the typed text.
		foreach ( array_intersect_key( $args['like'] ?? array(), $fields ) as $field => $value ) {
			$where[]  = '%i LIKE %s';
			$params[] = $field;
			$params[] = '%' . $db->esc_like( (string) $value ) . '%';
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$likes = array();
			foreach ( $fields as $field => $spec ) {
				if ( self::TYPE_STRING === $spec['type'] ) {
					$likes[]  = '%i LIKE %s';
					$params[] = $field;
					$params[] = '%' . $db->esc_like( $search ) . '%';
				}
			}
			if ( array() !== $likes ) {
				$where[] = '(' . implode( ' OR ', $likes ) . ')';
			}
		}

		$where_sql = implode( ' AND ', $where );
		$table     = static::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $where_sql holds only placeholders and fixed text.
		$total = (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $table, ...$params ) );

		$orderby  = isset( $fields[ $args['orderby'] ?? '' ] ) ? $args['orderby'] : $definition['primary'];
		$order    = 'DESC' === strtoupper( (string) ( $args['order'] ?? '' ) ) ? 'DESC' : 'ASC';
		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$offset   = ( max( 1, (int) ( $args['paged'] ?? 1 ) ) - 1 ) * $per_page;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $where_sql holds only placeholders, $order is ASC or DESC.
		$rows = $db->get_results( $db->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY %i {$order} LIMIT %d OFFSET %d", $table, ...$params, ...array( $orderby, $per_page, $offset ) ), ARRAY_A );

		return array(
			'rows'  => array_map( static fn( array $row ): static => new static( $row ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Id => label of every row, for a select box.
	 *
	 * @param string $label_field Column shown as the label.
	 * @return array<int,string>
	 */
	public static function options( string $label_field = 'name' ): array {
		$options = array();
		$page    = static::paginate(
			array(
				'orderby'  => $label_field,
				// shortcut: one query without paging, fine for reference tables (countries: 244 rows); upgrade to an AJAX search box for a table that can pass this limit.
				'per_page' => 5000,
			)
		);
		foreach ( $page['rows'] as $row ) {
			$options[ $row->id() ] = (string) $row->get( $label_field );
		}

		return $options;
	}

	/**
	 * Casts a value to a column type.
	 *
	 * @param string $type  One of the TYPE_* constants.
	 * @param mixed  $value Raw value.
	 * @return int|float|string
	 */
	private static function cast( string $type, $value ) {
		$value = is_scalar( $value ) ? $value : '';

		return match ( $type ) {
			self::TYPE_INT   => (int) $value,
			self::TYPE_BOOL  => in_array( $value, array( 1, '1', true, 'on' ), true ) ? 1 : 0,
			// Accepts a decimal comma, as typed on Serbian and German keyboards.
			self::TYPE_FLOAT => (float) str_replace( ',', '.', (string) $value ),
			self::TYPE_HTML  => wp_kses_post( (string) $value ),
			default          => sanitize_text_field( (string) $value ),
		};
	}

	/**
	 * Placeholder of a column type for $wpdb.
	 *
	 * @param string $type One of the TYPE_* constants.
	 */
	private static function format( string $type ): string {
		return match ( $type ) {
			self::TYPE_INT, self::TYPE_BOOL => '%d',
			self::TYPE_FLOAT => '%f',
			default          => '%s',
		};
	}

	/**
	 * WordPress database object.
	 */
	private static function db(): wpdb {
		global $wpdb;

		return $wpdb;
	}
}
