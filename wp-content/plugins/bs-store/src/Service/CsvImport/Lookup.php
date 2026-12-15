<?php
/**
 * Small helpers the importers share: cell values, finding rows by name, error texts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\ObjectModel;

/**
 * Static helpers; the queries go through the models.
 */
final class Lookup {

	/**
	 * 1 for 1 / yes / true / on (any case), else 0.
	 *
	 * @param string $value Cell.
	 */
	public static function boolean( string $value ): int {
		return in_array( strtolower( trim( $value ) ), array( '1', 'yes', 'true', 'on', 'y' ), true ) ? 1 : 0;
	}

	/**
	 * A number with a decimal point or comma, negative allowed; null when the cell is empty or not a number.
	 *
	 * @param string $value Cell.
	 */
	public static function number( string $value ): ?float {
		$value = str_replace( array( ',', ' ' ), array( '.', '' ), trim( $value ) );

		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * A date written yyyy-mm-dd (a time may follow), else ''.
	 *
	 * @param string $value Cell.
	 */
	public static function date( string $value ): string {
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', trim( $value ) ) ? trim( $value ) : '';
	}

	/**
	 * The first row whose column equals a value.
	 *
	 * @param class-string<ObjectModel> $model  Model.
	 * @param string                    $column Column.
	 * @param string                    $value  Value.
	 */
	public static function find_by( string $model, string $column, string $value ): ?ObjectModel {
		if ( '' === $value ) {
			return null;
		}
		$rows = $model::paginate(
			array(
				'where'    => array( $column => $value ),
				'per_page' => 1,
			)
		)['rows'];

		return $rows[0] ?? null;
	}

	/**
	 * A row found by its id (a number) or name, created with that name (and $extra columns) when a name finds nothing.
	 *
	 * @param class-string<ObjectModel> $model Model with a name column.
	 * @param string                    $value Id or name.
	 * @param array<string,mixed>       $extra Columns of a new row.
	 * @return ObjectModel|string The row, or a message saying why there is none.
	 */
	public static function find_or_create( string $model, string $value, array $extra = array() ): ObjectModel|string {
		$found = ctype_digit( $value ) ? $model::find( (int) $value ) : self::find_by( $model, 'name', $value );
		if ( null !== $found ) {
			return $found;
		}
		if ( ctype_digit( $value ) ) {
			/* translators: %s: id from the file. */
			return sprintf( __( 'Nothing has the id %s.', 'bs-store' ), $value );
		}
		$row = new $model( array( 'name' => $value ) + $extra );

		return $row->save() ? $row : self::message( $row->validate(), $value );
	}

	/**
	 * Gives a just-saved row the id from the file ("force all ID numbers") and loads it again under that id.
	 *
	 * @param ObjectModel $row Saved row.
	 * @param int         $id  Wanted id; 0 or the row's own id changes nothing.
	 * @return ObjectModel|null The row under its new id, null when the id could not be changed (logged).
	 */
	public static function force_id( ObjectModel $row, int $id ): ?ObjectModel {
		if ( $id < 1 || $id === $row->id() ) {
			return $row;
		}
		global $wpdb;
		$primary = $row::definition()['primary'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; models have no way to choose their id.
		if ( false === $wpdb->update( $row::table(), array( $primary => $id ), array( $primary => $row->id() ), array( '%d' ), array( '%d' ) ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Import: giving ' . $row::class . ' ' . $row->id() . ' the id ' . $id . ' failed: ' . $wpdb->last_error );
			return null;
		}

		return $row::find( $id );
	}

	/**
	 * Messages for the errors of ObjectModel::validate().
	 *
	 * @param array<string,string> $errors  Column => required | too_long | invalid.
	 * @param string               $subject What the row is (a name), for the message.
	 * @return string
	 */
	public static function message( array $errors, string $subject = '' ): string {
		if ( array() === $errors ) {
			/* translators: %s: name of the row. */
			return sprintf( __( '"%s" could not be saved.', 'bs-store' ), $subject );
		}
		$parts = array();
		foreach ( $errors as $column => $error ) {
			$parts[] = match ( $error ) {
				/* translators: %s: column name. */
				'required' => sprintf( __( '%s is missing', 'bs-store' ), $column ),
				/* translators: %s: column name. */
				'too_long' => sprintf( __( '%s is too long', 'bs-store' ), $column ),
				/* translators: %s: column name. */
				default    => sprintf( __( '%s is not valid', 'bs-store' ), $column ),
			};
		}

		return implode( '; ', $parts ) . '.';
	}

	/**
	 * The search-engine columns of categories, products, manufacturers and suppliers.
	 *
	 * @return array<string,array{label:string,required:bool,example:string}>
	 */
	public static function meta_columns(): array {
		return array(
			'meta_title'       => array(
				'label'    => __( 'Meta title', 'bs-store' ),
				'required' => false,
				'example'  => '',
			),
			'meta_keywords'    => array(
				'label'    => __( 'Meta keywords', 'bs-store' ),
				'required' => false,
				'example'  => '',
			),
			'meta_description' => array(
				'label'    => __( 'Meta description', 'bs-store' ),
				'required' => false,
				'example'  => '',
			),
		);
	}

	/**
	 * Downloads an image into the media library and stores its attachment id in a column of a saved row.
	 *
	 * @param ObjectModel $row    Saved row.
	 * @param string      $column Column for the attachment id.
	 * @param string      $url    Image address; '' does nothing.
	 * @return string[] Messages of what failed.
	 */
	public static function attach_image( ObjectModel $row, string $column, string $url ): array {
		if ( '' === $url ) {
			return array();
		}
		$id = ( new MediaImporter() )->import( $url, (string) $row->get( 'name' ) );
		if ( is_string( $id ) ) {
			return array( $id );
		}
		$row->set( $column, $id );

		return $row->save() ? array() : array( __( 'The image was imported but could not be linked. Try again.', 'bs-store' ) );
	}
}
