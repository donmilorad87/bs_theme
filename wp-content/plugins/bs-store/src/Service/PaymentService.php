<?php
/**
 * The store's payment methods: which ones a cart may use, their switches and restrictions, starting a payment.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\Methods\AbstractMethod;
use BlazingSun\Store\Payment\PaymentMethodInterface;
use BlazingSun\Store\Payment\PaymentResult;
use wpdb;

/**
 * Restrictions work as in thirty bees (tables payment_currency, payment_group, payment_country, payment_carrier keyed
 * by method id), with one difference: a method without any row in a table is not limited by it, so a new shop needs
 * no setup. Carriers are stored by id_reference, so editing a carrier keeps its restrictions.
 */
final class PaymentService {

	/** Restriction kind => [table without prefix, column]. */
	public const RESTRICTIONS = array(
		'currency' => array( 'payment_currency', 'id_currency' ),
		'group'    => array( 'payment_group', 'id_group' ),
		'country'  => array( 'payment_country', 'id_country' ),
		'carrier'  => array( 'payment_carrier', 'id_reference' ),
	);

	/**
	 * Methods by id.
	 *
	 * @var array<string,PaymentMethodInterface>
	 */
	private array $methods = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb                     $db      WordPress database object.
	 * @param Configuration            $config  Store settings.
	 * @param PaymentMethodInterface[] $methods Every method of the store.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		array $methods
	) {
		foreach ( $methods as $method ) {
			$this->methods[ $method->id() ] = $method;
		}
	}

	/**
	 * Whether a cart's facts pass a method's restrictions.
	 *
	 * @param array<string,int[]>                                      $restrictions Kind => allowed ids; a missing or empty kind allows all.
	 * @param array{currency:int,groups:int[],country:int,carrier:int} $facts        The cart: currency, customer groups, invoice country, carrier reference (0 when nothing is shipped).
	 */
	public static function passes( array $restrictions, array $facts ): bool {
		$allowed = static fn( string $kind ): array => array_map( 'intval', $restrictions[ $kind ] ?? array() );
		foreach ( array( 'currency', 'country' ) as $kind ) {
			if ( array() !== $allowed( $kind ) && ! in_array( (int) $facts[ $kind ], $allowed( $kind ), true ) ) {
				return false;
			}
		}
		if ( array() !== $allowed( 'group' ) && array() === array_intersect( array_map( 'intval', $facts['groups'] ), $allowed( 'group' ) ) ) {
			return false;
		}

		return array() === $allowed( 'carrier' ) || 0 === (int) $facts['carrier'] || in_array( (int) $facts['carrier'], $allowed( 'carrier' ), true );
	}

	/**
	 * Every method, on or off.
	 *
	 * @return array<string,PaymentMethodInterface>
	 */
	public function methods(): array {
		return $this->methods;
	}

	/**
	 * A method by id.
	 *
	 * @param string $id Method id.
	 */
	public function method( string $id ): ?PaymentMethodInterface {
		return $this->methods[ $id ] ?? null;
	}

	/**
	 * Whether a method is switched on.
	 *
	 * @param string $id Method id.
	 */
	public function is_enabled( string $id ): bool {
		return isset( $this->methods[ $id ] ) && '1' === $this->config->get( AbstractMethod::setting_name( $id, 'active' ), '0' );
	}

	/**
	 * Methods the customer may choose for a cart.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals OrderService::totals_for( $cart ).
	 * @return array<string,PaymentMethodInterface>
	 */
	public function available_methods( Cart $cart, array $totals ): array {
		$facts     = $this->facts( $cart, $totals );
		$available = array();
		foreach ( $this->methods as $id => $method ) {
			if ( $this->is_enabled( $id ) && self::passes( $this->restrictions( $id ), $facts ) && $method->is_available( $cart, $totals ) ) {
				$available[ $id ] = $method;
			}
		}

		return self::narrowed( $available, $cart, $totals );
	}

	/**
	 * Methods left after the bs_store_payment_methods filter: an extension may take methods away from its own carts
	 * (BS Marketplace: no cash on delivery for an exchange surcharge), never add one.
	 *
	 * @param array<string,mixed> $available Methods that passed the store's checks, by id.
	 * @param Cart                $cart      Cart.
	 * @param array<string,mixed> $totals    Totals.
	 * @return array<string,mixed>
	 */
	public static function narrowed( array $available, Cart $cart, array $totals ): array {
		$filtered = apply_filters( 'bs_store_payment_methods', $available, $cart, $totals );

		return is_array( $filtered ) ? array_intersect_key( $available, $filtered ) : $available;
	}

	/**
	 * The customer pressed "Pay" with a method.
	 *
	 * @param string              $id     Method id.
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals OrderService::totals_for( $cart ).
	 */
	public function start( string $id, Cart $cart, array $totals ): PaymentResult {
		$method = $this->available_methods( $cart, $totals )[ $id ] ?? null;
		if ( null === $method ) {
			return PaymentResult::failed( array( __( 'This payment method cannot be used for your order. Please choose another one.', 'bs-store' ) ) );
		}

		return $method->start( $cart, $totals );
	}

	/**
	 * What the customer must do to pay an order, by the method it was placed with.
	 *
	 * @param Order $order Order.
	 * @return array{text:string,details:array<string,string>}
	 */
	public function instructions( Order $order ): array {
		$method = $this->method( (string) $order->get( 'module' ) );

		return null === $method ? array(
			'text'    => '',
			'details' => array(),
		) : $method->instructions( $order );
	}

	/**
	 * Restrictions of a method.
	 *
	 * @param string $id Method id.
	 * @return array<string,int[]> Kind => allowed ids.
	 */
	public function restrictions( string $id ): array {
		$list = array();
		foreach ( self::RESTRICTIONS as $kind => $spec ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; small.
			$ids           = $this->db->get_col( $this->db->prepare( 'SELECT %i FROM %i WHERE method = %s', $spec[1], $this->db->prefix . 'bs_store_' . $spec[0], $id ) );
			$list[ $kind ] = array_map( 'intval', is_array( $ids ) ? $ids : array() );
		}

		return $list;
	}

	/**
	 * Replaces the restrictions of a method.
	 *
	 * @param string              $id           Method id.
	 * @param array<string,int[]> $restrictions Kind => allowed ids (empty: no limit).
	 */
	public function save_restrictions( string $id, array $restrictions ): bool {
		if ( ! isset( $this->methods[ $id ] ) ) {
			return false;
		}
		$done = true;
		foreach ( self::RESTRICTIONS as $kind => $spec ) {
			$table = $this->db->prefix . 'bs_store_' . $spec[0];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $this->db->delete( $table, array( 'method' => $id ), array( '%s' ) ) && $done;
			foreach ( array_unique( array_filter( array_map( 'absint', $restrictions[ $kind ] ?? array() ) ) ) as $value ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				$done = false !== $this->db->insert(
					$table,
					array(
						'method' => $id,
						$spec[1] => $value,
					),
					array( '%s', '%d' )
				) && $done;
			}
		}

		return $done;
	}

	/**
	 * What the restrictions are checked against.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 * @return array{currency:int,groups:int[],country:int,carrier:int}
	 */
	private function facts( Cart $cart, array $totals ): array {
		$customer = Customer::find( (int) $cart->get( 'id_customer' ) );
		$groups   = null === $customer ? array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) ) : Association::ids( 'customer_group', 'id_customer', $customer->id(), 'id_group' );
		$address  = Address::find( (int) $cart->get( 'id_address_invoice' ) );
		$carrier  = empty( $totals['is_virtual'] ) && (int) ( $totals['id_carrier'] ?? 0 ) > 0 ? Carrier::find( (int) $totals['id_carrier'] ) : null;

		return array(
			'currency' => (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ),
			'groups'   => array() === $groups && null !== $customer ? array( (int) $customer->get( 'id_default_group' ) ) : $groups,
			'country'  => null === $address ? (int) $this->config->get( 'BS_COUNTRY_DEFAULT', '0' ) : (int) $address->get( 'id_country' ),
			'carrier'  => null === $carrier ? 0 : (int) $carrier->get( 'id_reference' ),
		);
	}
}
