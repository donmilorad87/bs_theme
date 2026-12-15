<?php
/**
 * Imports addresses of customers, manufacturers and suppliers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Manufacturer;
use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Model\Supplier;
use wpdb;

/**
 * The owner is the customer with the email (or id) in the file, else a manufacturer or supplier by name.
 * An address is found by its id (when it belongs to the same owner), else by its owner and alias. Model\Address checks the country rules (Service\AddressValidator).
 */
final class AddressImporter implements ImporterInterface {

	/** Text columns copied as they are. */
	private const TEXT = array( 'alias', 'company', 'lastname', 'firstname', 'address1', 'address2', 'postcode', 'city', 'other', 'phone', 'phone_mobile', 'vat_number', 'dni' );

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Columns.
	 *
	 * @return array<string,array{label:string,required:bool,example:string,aliases?:string[]}>
	 */
	public function columns(): array {
		$column = static fn( string $label, string $example, bool $required = false, array $aliases = array() ): array => array(
			'label'    => $label,
			'required' => $required,
			'example'  => $example,
			'aliases'  => $aliases,
		);

		return array(
			'id'             => $column( __( 'ID', 'bs-store' ), '', false, array( 'Address ID', 'Adress ID' ) ),
			'alias'          => $column( __( 'Alias', 'bs-store' ), 'Home', true ),
			'active'         => $column( __( 'Active (0/1)', 'bs-store' ), '1' ),
			'customer_email' => $column( __( 'Customer email', 'bs-store' ), 'peter.pan@example.com', false, array( 'Customer e-mail' ) ),
			'id_customer'    => $column( __( 'Customer ID', 'bs-store' ), '' ),
			'manufacturer'   => $column( __( 'Manufacturer', 'bs-store' ), '', false, array( 'Brand' ) ),
			'supplier'       => $column( __( 'Supplier', 'bs-store' ), '' ),
			'company'        => $column( __( 'Company', 'bs-store' ), '' ),
			'lastname'       => $column( __( 'Last name', 'bs-store' ), 'Pan', true, array( 'Lastname' ) ),
			'firstname'      => $column( __( 'First name', 'bs-store' ), 'Peter', true, array( 'Firstname' ) ),
			'address1'       => $column( __( 'Address', 'bs-store' ), '360 West 42nd Street', true, array( 'Address 1' ) ),
			'address2'       => $column( __( 'Address (2)', 'bs-store' ), '', false, array( 'Address 2' ) ),
			'postcode'       => $column( __( 'Zip/postal code', 'bs-store' ), '10036', false, array( 'Zipcode' ) ),
			'city'           => $column( __( 'City', 'bs-store' ), 'New York', true ),
			'country'        => $column( __( 'Country', 'bs-store' ), 'US', true ),
			'state'          => $column( __( 'State', 'bs-store' ), 'NY' ),
			'other'          => $column( __( 'Other', 'bs-store' ), '' ),
			'phone'          => $column( __( 'Phone', 'bs-store' ), '' ),
			'phone_mobile'   => $column( __( 'Mobile phone', 'bs-store' ), '' ),
			'vat_number'     => $column( __( 'VAT number', 'bs-store' ), '' ),
			'dni'            => $column( __( 'Identification number', 'bs-store' ), '', false, array( 'DNI' ) ),
		);
	}

	/**
	 * Address columns from a row (owner, country and state are resolved separately).
	 *
	 * @param array<string,string> $row Cells.
	 * @return array<string,int|string>
	 */
	public static function fields( array $row ): array {
		$fields = array_intersect_key( $row, array_flip( self::TEXT ) );
		if ( isset( $row['active'] ) && '' !== $row['active'] ) {
			$fields['active'] = Lookup::boolean( $row['active'] );
		}

		return $fields;
	}

	/**
	 * Imports one row.
	 *
	 * @param array<string,string> $row     Cells.
	 * @param ImportOptions        $options Choices.
	 */
	public function import_row( array $row, ImportOptions $options ): RowResult {
		$owner = $this->owner( $row );
		if ( is_string( $owner ) ) {
			return RowResult::skipped( array( $owner ) );
		}
		$country = self::country( $row['country'] ?? '' );
		if ( null === $country ) {
			/* translators: %s: country from the file. */
			return RowResult::skipped( array( sprintf( __( 'There is no country "%s". Use its name, ISO code or id.', 'bs-store' ), $row['country'] ?? '' ) ) );
		}
		$id    = absint( $row['id'] ?? 0 );
		$found = $id > 0 ? Address::find( $id ) : null;
		// An id of another owner's address would move it to this owner: only the owner's own address is matched by id.
		$found   = null !== $found && (int) $found->get( (string) key( $owner ) ) === current( $owner ) ? $found : null;
		$found   = $found ?? $this->by_alias( $owner, $row['alias'] ?? '' );
		$address = $found ?? new Address();
		foreach ( self::fields( $row ) + $owner as $column => $value ) {
			$address->set( $column, $value );
		}
		$address->set( 'id_country', $country->id() );
		$address->set( 'id_state', self::state( $country->id(), $row['state'] ?? '' ) );
		if ( ! $address->save() ) {
			return RowResult::skipped( array( Lookup::message( $address->validate(), $row['alias'] ?? '' ) ) );
		}
		if ( null === $found && $options->force_ids ) {
			Lookup::force_id( $address, $id );
		}

		return null === $found ? RowResult::created() : RowResult::updated();
	}

	/**
	 * Marks every customer address as deleted (orders keep showing them); manufacturer and supplier addresses stay.
	 */
	public function delete_all(): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one statement instead of a model call per row.
		return false !== $this->db->query( $this->db->prepare( 'UPDATE %i SET deleted = 1 WHERE id_customer > 0', Address::table() ) );
	}

	/**
	 * Owner columns: id_customer, id_manufacturer or id_supplier.
	 *
	 * @param array<string,string> $row Cells.
	 * @return array<string,int>|string Owner column => id, or why there is no owner.
	 */
	private function owner( array $row ): array|string {
		$email = strtolower( $row['customer_email'] ?? '' );
		$id    = absint( $row['id_customer'] ?? 0 );
		if ( $id > 0 || '' !== $email ) {
			$customer = $id > 0 ? Customer::find( $id ) : Lookup::find_by( Customer::class, 'email', $email );
			return null === $customer
				/* translators: %s: email or id from the file. */
				? sprintf( __( 'There is no customer %s.', 'bs-store' ), $id > 0 ? (string) $id : $email )
				: array( 'id_customer' => $customer->id() );
		}
		foreach ( array(
			'manufacturer' => Manufacturer::class,
			'supplier'     => Supplier::class,
		) as $column => $model ) {
			if ( '' !== ( $row[ $column ] ?? '' ) ) {
				$owner = ctype_digit( $row[ $column ] ) ? $model::find( (int) $row[ $column ] ) : Lookup::find_by( $model, 'name', $row[ $column ] );
				return null === $owner
					/* translators: %s: name from the file. */
					? sprintf( __( 'There is no manufacturer or supplier "%s".', 'bs-store' ), $row[ $column ] )
					: array( 'id_' . $column => $owner->id() );
			}
		}

		return __( 'An address needs a customer email, a manufacturer or a supplier.', 'bs-store' );
	}

	/**
	 * The owner's address with this alias.
	 *
	 * @param array<string,int> $owner Owner column => id.
	 * @param string            $alias Alias.
	 */
	private function by_alias( array $owner, string $alias ): ?Address {
		if ( '' === $alias ) {
			return null;
		}
		$rows = Address::paginate(
			array(
				'where'    => $owner + array( 'alias' => $alias ),
				'per_page' => 1,
			)
		)['rows'];

		return $rows[0] ?? null;
	}

	/**
	 * A country by id, ISO code or name.
	 *
	 * @param string $value Cell.
	 */
	private static function country( string $value ): ?ObjectModel {
		if ( ctype_digit( $value ) ) {
			return Country::find( (int) $value );
		}

		return 1 === preg_match( '/^[a-zA-Z]{2,3}$/', $value ) ? Lookup::find_by( Country::class, 'iso_code', strtoupper( $value ) ) : Lookup::find_by( Country::class, 'name', $value );
	}

	/**
	 * A state of a country by ISO code, name or id; 0 when none is given or found (the address check reports a missing state).
	 *
	 * @param int    $country Country id.
	 * @param string $value   Cell.
	 */
	private static function state( int $country, string $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		if ( ctype_digit( $value ) ) {
			return (int) $value;
		}
		foreach ( array( 'iso_code', 'name' ) as $column ) {
			$rows = State::paginate(
				array(
					'where'    => array(
						'id_country' => $country,
						$column      => 'iso_code' === $column ? strtoupper( $value ) : $value,
					),
					'per_page' => 1,
				)
			)['rows'];
			if ( isset( $rows[0] ) ) {
				return $rows[0]->id();
			}
		}

		return 0;
	}
}
