<?php
/**
 * What a customer may read and change of their own: orders, addresses, returns, credit slips, personal details.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Gender;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderReturn;
use BlazingSun\Store\Model\OrderSlip;
use wpdb;

/**
 * Every read takes the asking customer's id and returns nothing for a row of another customer (CheckoutRules::owns()):
 * ids from a URL or a form are never trusted on their own. No hooks, no superglobals.
 */
final class AccountService {

	/** Address columns a customer may fill in. */
	public const ADDRESS_FIELDS = array( 'alias', 'firstname', 'lastname', 'company', 'vat_number', 'address1', 'address2', 'postcode', 'city', 'id_country', 'id_state', 'dni', 'phone', 'phone_mobile', 'other' );

	/** Most rows listed on one account page. */
	private const LIST_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database object.
	 * @param Configuration $config Store settings.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config
	) {}

	/**
	 * An order of the customer; null when it does not exist or is someone else's.
	 *
	 * @param int $id_customer Customer asking.
	 * @param int $id_order    Order.
	 */
	public function order( int $id_customer, int $id_order ): ?Order {
		$order = $id_customer > 0 && $id_order > 0 ? Order::find( $id_order ) : null;

		return null !== $order && CheckoutRules::owns( $id_customer, (int) $order->get( 'id_customer' ) ) ? $order : null;
	}

	/**
	 * The customer's orders, newest first.
	 *
	 * @param int $id_customer Customer.
	 * @return Order[]
	 */
	public function orders( int $id_customer ): array {
		return $this->owned_rows( Order::class, $id_customer, 'date_add' );
	}

	/**
	 * An address of the customer that is not deleted; null otherwise.
	 *
	 * @param int $id_customer Customer asking.
	 * @param int $id_address  Address.
	 */
	public function address( int $id_customer, int $id_address ): ?Address {
		$address = $id_customer > 0 && $id_address > 0 ? Address::find( $id_address ) : null;

		return null !== $address && CheckoutRules::owns( $id_customer, (int) $address->get( 'id_customer' ), (int) $address->get( 'deleted' ) ) ? $address : null;
	}

	/**
	 * The customer's addresses.
	 *
	 * @param int $id_customer Customer.
	 * @return Address[]
	 */
	public function addresses( int $id_customer ): array {
		return $this->owned_rows( Address::class, $id_customer, 'id_address', 'ASC' );
	}

	/**
	 * The customer's merchandise returns, newest first.
	 *
	 * @param int $id_customer Customer.
	 * @return OrderReturn[]
	 */
	public function returns( int $id_customer ): array {
		return $this->owned_rows( OrderReturn::class, $id_customer, 'date_add' );
	}

	/**
	 * The customer's credit slips, newest first.
	 *
	 * @param int $id_customer Customer.
	 * @return OrderSlip[]
	 */
	public function slips( int $id_customer ): array {
		return $this->owned_rows( OrderSlip::class, $id_customer, 'date_add' );
	}

	/**
	 * Creates or changes an address of the customer. An address already used by an order is not changed: it is
	 * marked deleted and the new text is saved as a new address, so the order keeps the address it was sent to.
	 *
	 * @param int                 $id_customer Customer (the owner; never taken from the input).
	 * @param int                 $id_address  Address to change, 0 for a new one.
	 * @param array<string,mixed> $input       Form values (unslashed); only ADDRESS_FIELDS are read.
	 * @return array{address:Address|null,errors:array<string,string>} Errors: field => message.
	 */
	public function save_address( int $id_customer, int $id_address, array $input ): array {
		$old = $id_address > 0 ? $this->address( $id_customer, $id_address ) : null;
		if ( $id_customer <= 0 || ( $id_address > 0 && null === $old ) ) {
			return self::failed( array( 'address' => __( 'This address cannot be changed.', 'bs-store' ) ) );
		}
		$address = $this->address_from_input( $id_customer, $input, null === $old || $this->used_by_order( $old->id() ) ? new Address() : $old );
		$errors  = $this->address_errors( $address );
		if ( array() !== $errors ) {
			return self::failed( $errors );
		}
		if ( ! $address->save() ) {
			return self::failed( array( 'address' => __( 'Your address could not be saved. Please try again.', 'bs-store' ) ) );
		}
		if ( null !== $old && $old->id() !== $address->id() ) {
			$old->delete();
		}

		return array(
			'address' => $address,
			'errors'  => array(),
		);
	}

	/**
	 * Deletes an address of the customer (marked deleted: past orders still show it).
	 *
	 * @param int $id_customer Customer.
	 * @param int $id_address  Address.
	 */
	public function delete_address( int $id_customer, int $id_address ): bool {
		$address = $this->address( $id_customer, $id_address );

		return null !== $address && $address->delete();
	}

	/**
	 * Saves the personal details a customer may change (email and password belong to WordPress' profile).
	 *
	 * @param Customer            $customer Customer of the logged-in user.
	 * @param array<string,mixed> $input    Form values (unslashed).
	 * @return array<string,string> Errors: field => message.
	 */
	public function save_identity( Customer $customer, array $input ): array {
		$gender   = absint( $input['id_gender'] ?? 0 );
		$birthday = trim( (string) ( $input['birthday'] ?? '' ) );
		$errors   = array();
		if ( $gender > 0 && null === Gender::find( $gender ) ) {
			$errors['id_gender'] = CheckoutRules::field_message( 'invalid' );
		}
		if ( '' !== $birthday && ! self::is_past_date( $birthday, current_time( 'Y-m-d' ) ) ) {
			$errors['birthday'] = __( 'Please enter a real date of birth.', 'bs-store' );
		}
		$customer->set( 'id_gender', $gender );
		$customer->set( 'birthday', '' === $birthday ? '0000-00-00' : $birthday );
		// The profile page sends the store's fields without the name (the theme's own form edits it).
		foreach ( array_intersect( array( 'firstname', 'lastname' ), array_keys( $input ) ) as $field ) {
			$customer->set( $field, (string) $input[ $field ] );
		}
		// A box the shop does not offer (BS_CUSTOMER_NWSL / BS_CUSTOMER_OPTIN off) is not on the form: keep what is saved.
		foreach ( array_keys( array_filter( self::offers( $this->config ) ) ) as $field ) {
			$customer->set( $field, empty( $input[ $field ] ) ? 0 : 1 );
		}
		if ( '1' === $this->config->get( 'BS_B2B_ENABLE', '0' ) ) {
			foreach ( array( 'company', 'siret', 'ape', 'website' ) as $field ) {
				$customer->set( $field, (string) ( $input[ $field ] ?? '' ) );
			}
		}
		$errors += self::messages( array_intersect_key( $customer->validate(), array_flip( array( 'firstname', 'lastname', 'company', 'siret', 'ape', 'website' ) ) ) );
		if ( array() === $errors && ! $customer->save() ) {
			$errors['identity'] = __( 'Your details could not be saved. Please try again.', 'bs-store' );
		}

		return $errors;
	}

	/**
	 * Which sign-up boxes the shop offers: the newsletter (BS_CUSTOMER_NWSL) and partner offers (BS_CUSTOMER_OPTIN).
	 *
	 * @param Configuration $config Store settings.
	 * @return array{newsletter:bool,optin:bool}
	 */
	public static function offers( Configuration $config ): array {
		return array(
			'newsletter' => '0' !== $config->get( 'BS_CUSTOMER_NWSL', '1' ),
			'optin'      => '0' !== $config->get( 'BS_CUSTOMER_OPTIN', '1' ),
		);
	}

	/**
	 * A guest who logs in (after choosing a password through "forgot password") becomes a registered customer.
	 *
	 * @param Customer $customer Customer of the user who logged in.
	 */
	public function claim_guest( Customer $customer ): void {
		if ( 1 !== (int) $customer->get( 'is_guest' ) ) {
			return;
		}
		$group = (int) $this->config->get( 'BS_CUSTOMER_GROUP', '3' );
		$customer->set( 'is_guest', 0 );
		$customer->set( 'id_default_group', $group );
		if ( ! $customer->save() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Turning guest ' . $customer->id() . ' into a customer failed.' );
			return;
		}
		Association::replace( 'customer_group', 'id_customer', $customer->id(), 'id_group', array( $group ) );
	}

	/**
	 * The order with this reference when the email is its customer's (guest order tracking); null otherwise.
	 *
	 * @param string $reference Order reference.
	 * @param string $email     Email typed.
	 */
	public function order_by_reference( string $reference, string $email ): ?Order {
		$reference = strtoupper( trim( $reference ) );
		$email     = strtolower( trim( $email ) );
		if ( '' === $reference || '' === $email ) {
			return null;
		}
		foreach ( Order::paginate( array( 'where' => array( 'reference' => $reference ) ) )['rows'] as $order ) {
			$customer = Customer::find( (int) $order->get( 'id_customer' ) );
			if ( null !== $customer && hash_equals( strtolower( (string) $customer->get( 'email' ) ), $email ) ) {
				return $order;
			}
		}

		return null;
	}

	/**
	 * Whether a date is a real calendar date (Y-m-d) before today.
	 *
	 * @param string $date  Date typed.
	 * @param string $today Today, Y-m-d.
	 */
	public static function is_past_date( string $date, string $today ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) ) {
			return false;
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) && $date < $today && (int) $parts[1] >= 1900;
	}

	/**
	 * Address built from the form for the customer.
	 *
	 * @param int                 $id_customer Owner.
	 * @param array<string,mixed> $input       Form values.
	 * @param Address             $address     Saved address to change, or a new one.
	 */
	private function address_from_input( int $id_customer, array $input, Address $address ): Address {
		foreach ( self::ADDRESS_FIELDS as $field ) {
			$address->set( $field, is_scalar( $input[ $field ] ?? null ) ? trim( (string) $input[ $field ] ) : '' );
		}
		if ( '' === (string) $address->get( 'alias' ) ) {
			$address->set( 'alias', __( 'My address', 'bs-store' ) );
		}
		$address->set( 'id_customer', $id_customer );
		$address->set( 'active', 1 );

		return $address;
	}

	/**
	 * Errors of an address: the model's rules, the country's rules (in Address::validate()) and the phone setting.
	 *
	 * @param Address $address Address.
	 * @return array<string,string>
	 */
	private function address_errors( Address $address ): array {
		$errors = self::messages( $address->validate() );
		if ( isset( $errors['postcode'] ) && '' !== (string) $address->get( 'postcode' ) ) {
			$errors['postcode'] = __( 'This postcode does not match the format of the country.', 'bs-store' );
		}
		if ( CheckoutRules::phone_missing( '1' === $this->config->get( 'BS_ONE_PHONE_AT_LEAST', '1' ), (string) $address->get( 'phone' ), (string) $address->get( 'phone_mobile' ) ) ) {
			$errors['phone'] = __( 'Please enter at least one phone number.', 'bs-store' );
		}

		return $errors;
	}

	/**
	 * Whether an order was sent to or billed to an address.
	 *
	 * @param int $id_address Address.
	 */
	private function used_by_order( int $id_address ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE id_address_delivery = %d OR id_address_invoice = %d', Order::table(), $id_address, $id_address ) ) > 0;
	}

	/**
	 * Rows of a table that belong to the customer.
	 *
	 * @param class-string<\BlazingSun\Store\Model\ObjectModel> $model       Model.
	 * @param int                                                $id_customer Customer.
	 * @param string                                             $orderby     Column.
	 * @param string                                             $order       ASC | DESC.
	 * @return array<int,mixed>
	 */
	private function owned_rows( string $model, int $id_customer, string $orderby, string $order = 'DESC' ): array {
		if ( $id_customer <= 0 ) {
			return array();
		}
		$rows = $model::paginate(
			array(
				'where'    => array( 'id_customer' => $id_customer ),
				'orderby'  => $orderby,
				'order'    => $order,
				// shortcut: one page of the newest rows; add paging when customers pass this many orders.
				'per_page' => self::LIST_LIMIT,
			)
		)['rows'];

		// The query already filters by customer; checked again so a change there can never leak rows.
		return array_values( array_filter( $rows, static fn( $row ): bool => CheckoutRules::owns( $id_customer, (int) $row->get( 'id_customer' ) ) ) );
	}

	/**
	 * Messages of model errors.
	 *
	 * @param array<string,string> $codes Field => code.
	 * @return array<string,string>
	 */
	private static function messages( array $codes ): array {
		return array_map( array( CheckoutRules::class, 'field_message' ), $codes );
	}

	/**
	 * Result of a refused save.
	 *
	 * @param array<string,string> $errors Errors.
	 * @return array{address:null,errors:array<string,string>}
	 */
	private static function failed( array $errors ): array {
		return array(
			'address' => null,
			'errors'  => $errors,
		);
	}
}
