<?php
/**
 * Imports customers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Service\Configuration;
use wpdb;

/**
 * A customer is found by its id when that customer has the same email, else by its email. Saving a new customer creates (or links) its WordPress user
 * through Model\Customer and Service\CustomerService. Passwords in the file are never used: a new user gets a random
 * one and sets their own from WordPress' "set your password" email (sent only when the import is told to send emails).
 */
final class CustomerImporter implements ImporterInterface {

	/**
	 * Constructor.
	 *
	 * @param wpdb               $db     WordPress database object.
	 * @param Configuration|null $config Store settings (default customer group); null uses the seeded "Customer" group.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly ?Configuration $config = null
	) {}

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
			'id'               => $column( __( 'ID', 'bs-store' ), '', false, array( 'Customer ID' ) ),
			'active'           => $column( __( 'Active (0/1)', 'bs-store' ), '1' ),
			'id_gender'        => $column( __( 'Title ID (Mr = 1, Ms = 2, else 0)', 'bs-store' ), '1', false, array( 'Titles ID' ) ),
			'email'            => $column( __( 'Email', 'bs-store' ), 'peter.pan@example.com', true ),
			'passwd'           => $column( __( 'Password (not imported)', 'bs-store' ), '', false, array( 'Password' ) ),
			'birthday'         => $column( __( 'Birth date (yyyy-mm-dd)', 'bs-store' ), '1987-04-02', false, array( 'Birthday' ) ),
			'lastname'         => $column( __( 'Last name', 'bs-store' ), 'Pan', true ),
			'firstname'        => $column( __( 'First name', 'bs-store' ), 'Peter', true ),
			'newsletter'       => $column( __( 'Newsletter (0/1)', 'bs-store' ), '0' ),
			'optin'            => $column( __( 'Partner offers (0/1)', 'bs-store' ), '0', false, array( 'Opt-in' ) ),
			'group'            => $column( __( 'Groups (x,y,z...)', 'bs-store' ), 'Customer' ),
			'id_default_group' => $column( __( 'Default group ID', 'bs-store' ), '3' ),
		);
	}

	/**
	 * Customer columns from a row; only the cells present are returned.
	 *
	 * @param array<string,string> $row Cells.
	 * @return array<string,int|string>
	 */
	public static function fields( array $row ): array {
		$fields = array();
		foreach ( array_intersect_key( $row, array_flip( array( 'firstname', 'lastname' ) ) ) as $column => $value ) {
			$fields[ $column ] = $value;
		}
		foreach ( array_intersect_key( $row, array_flip( array( 'active', 'newsletter', 'optin' ) ) ) as $column => $value ) {
			$fields[ $column ] = Lookup::boolean( $value );
		}
		if ( isset( $row['email'] ) ) {
			$fields['email'] = strtolower( sanitize_email( trim( $row['email'] ) ) );
		}
		if ( isset( $row['birthday'] ) ) {
			$fields['birthday'] = substr( Lookup::date( $row['birthday'] ), 0, 10 );
		}
		if ( isset( $row['id_gender'] ) ) {
			$fields['id_gender'] = absint( $row['id_gender'] );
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
		$fields = self::fields( $row );
		if ( '' === ( $fields['email'] ?? '' ) ) {
			/* translators: %s: email from the file. */
			return RowResult::skipped( array( sprintf( __( '"%s" is not a valid email address.', 'bs-store' ), $row['email'] ?? '' ) ) );
		}
		$groups = $this->groups( $options->split( $row['group'] ?? '' ) );
		if ( is_string( $groups ) ) {
			return RowResult::skipped( array( $groups ) );
		}
		$id    = absint( $row['id'] ?? 0 );
		$found = $id > 0 ? Customer::find( $id ) : null;
		// An id that belongs to someone else's email would overwrite another customer: the email decides.
		$found    = null !== $found && $found->get( 'email' ) === $fields['email'] ? $found : null;
		$found    = $found ?? Lookup::find_by( Customer::class, 'email', $fields['email'] ) ?? self::by_user_email( $fields['email'] );
		$customer = $found ?? new Customer( array( 'id_default_group' => $this->default_group() ) );
		$customer->set( 'deleted', 0 );
		foreach ( array_filter( $fields, static fn( $value ): bool => '' !== $value ) as $column => $value ) {
			$customer->set( $column, $value );
		}
		$default = absint( $row['id_default_group'] ?? 0 );
		if ( $default > 0 || array() !== $groups ) {
			$customer->set( 'id_default_group', $default > 0 ? $default : $groups[0] );
		}
		if ( ! $customer->save() ) {
			$errors = $customer->validate();
			return RowResult::skipped( array( array() === $errors ? __( 'The WordPress account of this customer could not be created; the reason is in the PHP error log.', 'bs-store' ) : Lookup::message( $errors, $fields['email'] ) ) );
		}
		if ( null === $found && $options->force_ids ) {
			$customer = Lookup::force_id( $customer, $id ) ?? $customer;
		}
		$errors = array();
		if ( null === $found || array() !== $groups ) {
			$links = array_unique( array_merge( $groups, array( (int) $customer->get( 'id_default_group' ) ) ) );
			if ( ! Association::replace( 'customer_group', 'id_customer', $customer->id(), 'id_group', $links ) ) {
				$errors[] = __( 'The customer groups could not be saved.', 'bs-store' );
			}
		}

		return null === $found ? RowResult::created( $errors ) : RowResult::updated( $errors );
	}

	/**
	 * Marks every customer as deleted (rows stay for orders) and drops their group links and addresses.
	 * WordPress accounts are left alone: an account may belong to a site editor too.
	 */
	public function delete_all(): bool {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; one statement each instead of a model call per row.
		$done = false !== $this->db->query( $this->db->prepare( 'UPDATE %i SET deleted = 1', Customer::table() ) );
		$done = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i', $this->db->prefix . 'bs_store_customer_group' ) ) && $done;
		$done = false !== $this->db->query( $this->db->prepare( 'UPDATE %i SET deleted = 1 WHERE id_customer > 0', $this->db->prefix . 'bs_store_address' ) ) && $done;
		// phpcs:enable

		return $done;
	}

	/**
	 * Group ids from names or ids; groups are not created by an import.
	 *
	 * @param string[] $values Names or ids.
	 * @return int[]|string Ids, or the message for a group that does not exist.
	 */
	private function groups( array $values ): array|string {
		$ids = array();
		foreach ( $values as $value ) {
			$group = ctype_digit( $value ) ? Group::find( (int) $value ) : Lookup::find_by( Group::class, 'name', $value );
			if ( null === $group ) {
				/* translators: %s: group name or id from the file. */
				return sprintf( __( 'There is no customer group "%s".', 'bs-store' ), $value );
			}
			$ids[] = $group->id();
		}

		return $ids;
	}

	/**
	 * The customer (a deleted one too) of the WordPress user with this email, so a customer removed by "delete all" comes back.
	 *
	 * @param string $email Email.
	 */
	private static function by_user_email( string $email ): ?Customer {
		$user = get_user_by( 'email', $email );

		return false === $user ? null : Customer::find_by_user( $user->ID );
	}

	/**
	 * Group of a new customer.
	 */
	private function default_group(): int {
		return (int) ( null === $this->config ? '3' : $this->config->get( 'BS_CUSTOMER_GROUP', '3' ) );
	}
}
