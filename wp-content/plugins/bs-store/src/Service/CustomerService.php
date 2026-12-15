<?php
/**
 * Customers are WordPress users: finds or creates the store customer of a user and keeps both in step.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Customer;
use InvalidArgumentException;
use WP_User;

/**
 * WordPress owns the login; the store owns everything else. Name and email are copied both ways.
 */
final class CustomerService {

	public const CREATE_USER = 'create';
	public const LINK_USER   = 'link';
	public const UPDATE_USER = 'update';
	public const CONFLICT    = 'conflict';

	/** Default of BS_CUSTOMER_GROUP: the seeded "Customer" group. */
	private const CUSTOMER_GROUP = '3';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * The customer of a WordPress user, created on first use in the default customer group.
	 * A customer that could not be saved is returned with id() 0 (the cause is logged).
	 *
	 * @param int $user_id WordPress user id.
	 * @throws InvalidArgumentException When the user does not exist.
	 */
	public function for_user( int $user_id ): Customer {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			throw new InvalidArgumentException( esc_html( 'No WordPress user ' . $user_id ) );
		}
		$customer = Customer::find_by_user( $user_id );
		if ( null !== $customer ) {
			return $customer;
		}

		$group    = (int) $this->config->get( 'BS_CUSTOMER_GROUP', self::CUSTOMER_GROUP );
		$customer = new Customer(
			self::fields_from_user( $user->first_name, $user->last_name, $user->user_login, $user->user_email ) + array(
				'id_user'          => $user_id,
				'id_default_group' => $group,
			)
		);
		if ( $customer->save() ) {
			Association::replace( 'customer_group', 'id_customer', $customer->id(), 'id_group', array( $group ) );
		}

		return $customer;
	}

	/**
	 * Customer name in back-office lists (orders, carts): "John Doe", or "J. Doe" when BS_CUSTOMER_FULL_FIRSTNAME is off.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @param bool   $full  BS_CUSTOMER_FULL_FIRSTNAME.
	 */
	public static function list_name( string $first, string $last, bool $full ): string {
		$first = trim( $first );
		if ( ! $full && '' !== $first ) {
			$first = mb_substr( $first, 0, 1 ) . '.';
		}

		return trim( $first . ' ' . trim( $last ) );
	}

	/**
	 * Copies a changed name or email of a WordPress user to its customer, if it has one.
	 *
	 * @param int $user_id WordPress user id.
	 */
	public function sync_from_user( int $user_id ): void {
		$user     = get_userdata( $user_id );
		$customer = Customer::find_by_user( $user_id );
		if ( ! $user instanceof WP_User || null === $customer || 1 === $customer->get( 'deleted' ) ) {
			return;
		}
		$changed = false;
		foreach ( self::fields_from_user( $user->first_name, $user->last_name, $user->user_login, $user->user_email ) as $field => $value ) {
			if ( $customer->get( $field ) !== $value ) {
				$customer->set( $field, $value );
				$changed = true;
			}
		}
		if ( $changed ) {
			$customer->save();
		}
	}

	/**
	 * Marks the customer of a WordPress user that is being deleted as deleted; the row stays for old orders.
	 *
	 * @param int $user_id WordPress user id.
	 */
	public function remove_user( int $user_id ): void {
		$customer = Customer::find_by_user( $user_id );
		if ( null !== $customer && ! $customer->delete() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Could not mark customer ' . $customer->id() . ' of deleted user ' . $user_id . ' as deleted.' );
		}
	}

	/**
	 * What saving a customer must do to its WordPress user.
	 *
	 * @param int  $id_user        The customer's user (0 for a customer typed into the form).
	 * @param int  $email_owner    User who has the customer's email (0 for nobody).
	 * @param bool $owner_is_customer Whether that user already has a customer.
	 * @return string One of CREATE_USER, LINK_USER, UPDATE_USER, CONFLICT.
	 */
	public static function user_action( int $id_user, int $email_owner, bool $owner_is_customer ): string {
		if ( $id_user > 0 ) {
			return 0 === $email_owner || $email_owner === $id_user ? self::UPDATE_USER : self::CONFLICT;
		}
		if ( 0 === $email_owner ) {
			return self::CREATE_USER;
		}

		return $owner_is_customer ? self::CONFLICT : self::LINK_USER;
	}

	/**
	 * Customer columns taken from a WordPress user, cut to the column sizes. Without a first name the login is used.
	 *
	 * @param string $first_name First name.
	 * @param string $last_name  Last name.
	 * @param string $login      Login name.
	 * @param string $email      Email.
	 * @return array{firstname:string,lastname:string,email:string}
	 */
	public static function fields_from_user( string $first_name, string $last_name, string $login, string $email ): array {
		return array(
			'firstname' => mb_substr( '' !== $first_name ? $first_name : $login, 0, 32 ),
			'lastname'  => mb_substr( $last_name, 0, 32 ),
			'email'     => $email,
		);
	}

	/**
	 * The action user_action() decides for a customer about to be saved, looked up in WordPress.
	 *
	 * @param Customer $customer Customer about to be saved.
	 */
	public static function pending_user_action( Customer $customer ): string {
		$owner    = get_user_by( 'email', (string) $customer->get( 'email' ) );
		$owner_id = $owner instanceof WP_User ? $owner->ID : 0;
		$existing = $owner_id > 0 ? Customer::find_by_user( $owner_id ) : null;

		return self::user_action( (int) $customer->get( 'id_user' ), $owner_id, null !== $existing && $existing->id() !== $customer->id() );
	}

	/**
	 * Gives a customer about to be saved its WordPress user: links the user with its email, or creates one
	 * (role subscriber, random password, WordPress' new-user email); for a linked customer, copies a changed name or email to the user.
	 *
	 * @param Customer $customer Customer about to be saved.
	 * @return bool False when the user could not be created or updated (logged).
	 */
	public static function apply_to_user( Customer $customer ): bool {
		$action = self::pending_user_action( $customer );
		$email  = (string) $customer->get( 'email' );
		if ( self::CONFLICT === $action ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a refused save must leave a trace.
			error_log( '[bs-store] Customer email ' . $email . ' belongs to another WordPress user or customer.' );
			return false;
		}
		if ( self::LINK_USER === $action ) {
			$owner = get_user_by( 'email', $email );
			$customer->set( 'id_user', $owner instanceof WP_User ? $owner->ID : 0 );
			return true;
		}
		$fields  = array(
			'firstname' => (string) $customer->get( 'firstname' ),
			'lastname'  => (string) $customer->get( 'lastname' ),
			'email'     => $email,
		);
		$user_id = self::CREATE_USER === $action ? self::create_user( $fields ) : self::update_user( (int) $customer->get( 'id_user' ), $fields );
		if ( $user_id > 0 ) {
			$customer->set( 'id_user', $user_id );
		}

		return $user_id > 0;
	}

	/**
	 * Creates the WordPress user of a new customer.
	 *
	 * @param array{firstname:string,lastname:string,email:string} $fields Customer name and email; the email is also the login.
	 * @return int User id, 0 on failure (logged).
	 */
	private static function create_user( array $fields ): int {
		$email   = $fields['email'];
		$user_id = wp_insert_user(
			array(
				'user_login' => $email,
				'user_email' => $email,
				'user_pass'  => wp_generate_password( 24 ),
				'role'       => 'subscriber',
				'first_name' => $fields['firstname'],
				'last_name'  => $fields['lastname'],
			)
		);
		if ( is_wp_error( $user_id ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Creating the WordPress user for ' . $email . ' failed: ' . $user_id->get_error_message() );
			return 0;
		}
		wp_new_user_notification( $user_id, null, 'both' );

		return $user_id;
	}

	/**
	 * Copies a customer's name and email to its WordPress user when they differ from what the user would give the customer.
	 *
	 * @param int                                                   $user_id WordPress user id.
	 * @param array{firstname:string,lastname:string,email:string} $fields  Customer name and email.
	 * @return int User id, 0 on failure (logged).
	 */
	private static function update_user( int $user_id, array $fields ): int {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a refused save must leave a trace.
			error_log( '[bs-store] WordPress user ' . $user_id . ' of a customer no longer exists.' );
			return 0;
		}
		// Compared through fields_from_user(), so a user without a first name is not given its login as one.
		if ( self::fields_from_user( $user->first_name, $user->last_name, $user->user_login, $user->user_email ) === $fields ) {
			return $user_id;
		}
		$done = wp_update_user(
			array(
				'ID'         => $user_id,
				'user_email' => $fields['email'],
				'first_name' => $fields['firstname'],
				'last_name'  => $fields['lastname'],
			)
		);
		if ( is_wp_error( $done ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Updating WordPress user ' . $user_id . ' failed: ' . $done->get_error_message() );
			return 0;
		}

		return $user_id;
	}
}
