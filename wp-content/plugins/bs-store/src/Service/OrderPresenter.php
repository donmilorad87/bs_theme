<?php
/**
 * An order in the shape emails and pages print: lines, totals, addresses, carrier, status, all as display text.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderCarrier;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Model\State;

/**
 * Values are plain text, not escaped: the template escapes them for its context.
 * Amounts are shown with tax, as the customer paid them.
 */
final class OrderPresenter {

	/**
	 * Currency rows read in this request.
	 *
	 * @var array<int,array<string,mixed>|null>
	 */
	private static array $currencies = array();

	/**
	 * The order for display.
	 *
	 * @param Order $order Order.
	 * @return array{reference:string,date:string,state:string,payment:string,carrier:string,tracking_number:string,tracking_url:string,customer_name:string,customer_email:string,lines:array<int,array<string,string>>,totals:array<string,string>,delivery_address:string[],invoice_address:string[]}
	 */
	public static function present( Order $order ): array {
		$customer = Customer::find( (int) $order->get( 'id_customer' ) );
		$state    = OrderState::find( (int) $order->get( 'current_state' ) );
		$carrier  = Carrier::find( (int) $order->get( 'id_carrier' ) );
		$tracking = self::tracking_number( $order );

		return array(
			'reference'        => (string) $order->get( 'reference' ),
			'date'             => mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $order->get( 'date_add' ) ),
			'state'            => null === $state ? '' : (string) $state->get( 'name' ),
			'payment'          => (string) $order->get( 'payment' ),
			'carrier'          => null === $carrier ? '' : (string) $carrier->get( 'name' ),
			'tracking_number'  => $tracking,
			'tracking_url'     => null === $carrier ? '' : self::tracking_url( (string) $carrier->get( 'url' ), $tracking ),
			'customer_name'    => null === $customer ? '' : trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
			'customer_email'   => null === $customer ? '' : (string) $customer->get( 'email' ),
			'lines'            => self::lines( $order ),
			'totals'           => self::totals( $order ),
			'delivery_address' => self::address_lines( Address::find( (int) $order->get( 'id_address_delivery' ) ) ),
			'invoice_address'  => self::address_lines( Address::find( (int) $order->get( 'id_address_invoice' ) ) ),
		);
	}

	/**
	 * An amount written with a currency's sign and format.
	 *
	 * @param float $amount      Amount.
	 * @param int   $id_currency Currency.
	 */
	public static function money( float $amount, int $id_currency ): string {
		if ( ! array_key_exists( $id_currency, self::$currencies ) ) {
			$currency                         = Currency::find( $id_currency );
			self::$currencies[ $id_currency ] = null === $currency ? null : array(
				'format'         => $currency->get( 'format' ),
				'sign'           => $currency->get( 'sign' ),
				'blank'          => $currency->get( 'blank' ),
				'decimals'       => $currency->get( 'decimals' ),
				'decimal_places' => $currency->get( 'decimal_places' ),
			);
		}

		return null === self::$currencies[ $id_currency ] ? number_format( $amount, 2 ) : Money::format( $amount, self::$currencies[ $id_currency ] );
	}

	/**
	 * Decimals of a currency (0 for a currency shown without decimals).
	 *
	 * @param int $id_currency Currency.
	 */
	public static function precision( int $id_currency ): int {
		self::money( 0.0, $id_currency );
		$currency = self::$currencies[ $id_currency ];

		return null === $currency || 1 !== (int) $currency['decimals'] ? 0 : (int) $currency['decimal_places'];
	}

	/**
	 * Lines of an address as printed on a parcel.
	 *
	 * @param Address|null $address Address.
	 * @return string[]
	 */
	public static function address_lines( ?Address $address ): array {
		if ( null === $address ) {
			return array();
		}
		$state   = (int) $address->get( 'id_state' ) > 0 ? State::find( (int) $address->get( 'id_state' ) ) : null;
		$country = Country::find( (int) $address->get( 'id_country' ) );
		$lines   = array(
			trim( $address->get( 'firstname' ) . ' ' . $address->get( 'lastname' ) ),
			(string) $address->get( 'company' ),
			(string) $address->get( 'address1' ),
			(string) $address->get( 'address2' ),
			trim( $address->get( 'postcode' ) . ' ' . $address->get( 'city' ) ),
			null === $state ? '' : (string) $state->get( 'name' ),
			null === $country ? '' : (string) $country->get( 'name' ),
			'' !== (string) $address->get( 'phone_mobile' ) ? (string) $address->get( 'phone_mobile' ) : (string) $address->get( 'phone' ),
		);

		return array_values( array_filter( $lines, static fn( string $line ): bool => '' !== trim( $line ) ) );
	}

	/**
	 * Carrier's tracking address with the number in place of "@", '' when there is no number or no address.
	 *
	 * @param string $url    Carrier tracking address, "@" marks the number.
	 * @param string $number Tracking number.
	 */
	public static function tracking_url( string $url, string $number ): string {
		if ( '' === $number || ! str_contains( $url, '@' ) ) {
			return '';
		}

		return str_replace( '@', rawurlencode( $number ), $url );
	}

	/**
	 * Tracking number of the order's parcel: the one on its carrier row, else the order's own.
	 *
	 * @param Order $order Order.
	 */
	public static function tracking_number( Order $order ): string {
		$rows   = OrderCarrier::paginate(
			array(
				'where'   => array( 'id_order' => $order->id() ),
				'orderby' => 'id_order_carrier',
				'order'   => 'DESC',
			)
		)['rows'];
		$number = isset( $rows[0] ) ? (string) $rows[0]->get( 'tracking_number' ) : '';

		return '' !== $number ? $number : (string) $order->get( 'shipping_number' );
	}

	/**
	 * Lines of an order.
	 *
	 * @param Order $order Order.
	 * @return array<int,array<string,string>>
	 */
	private static function lines( Order $order ): array {
		$currency = (int) $order->get( 'id_currency' );
		$lines    = array();
		foreach ( OrderDetail::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => 1000,
			)
		)['rows'] as $detail ) {
			$lines[] = array(
				'name'      => (string) $detail->get( 'product_name' ),
				'reference' => (string) $detail->get( 'product_reference' ),
				'quantity'  => (string) $detail->get( 'product_quantity' ),
				'unit'      => self::money( (float) $detail->get( 'unit_price_tax_incl' ), $currency ),
				'total'     => self::money( (float) $detail->get( 'total_price_tax_incl' ), $currency ),
			);
		}

		return $lines;
	}

	/**
	 * Totals of an order, label => amount.
	 *
	 * @param Order $order Order.
	 * @return array<string,string>
	 */
	private static function totals( Order $order ): array {
		$currency = (int) $order->get( 'id_currency' );
		$money    = static fn( string $column ): string => self::money( (float) $order->get( $column ), $currency );
		$totals   = array( __( 'Products', 'bs-store' ) => $money( 'total_products_wt' ) );
		if ( (float) $order->get( 'total_discounts_tax_incl' ) > 0 ) {
			$totals[ __( 'Discounts', 'bs-store' ) ] = '-' . $money( 'total_discounts_tax_incl' );
		}
		$totals[ __( 'Shipping', 'bs-store' ) ] = $money( 'total_shipping_tax_incl' );
		if ( (float) $order->get( 'payment_fee' ) > 0 ) {
			$totals[ __( 'Of which payment charge', 'bs-store' ) ] = $money( 'payment_fee' );
		}
		if ( (float) $order->get( 'total_wrapping_tax_incl' ) > 0 ) {
			$totals[ __( 'Gift wrapping', 'bs-store' ) ] = $money( 'total_wrapping_tax_incl' );
		}
		$totals[ __( 'Tax included', 'bs-store' ) ] = self::money( (float) $order->get( 'total_paid_tax_incl' ) - (float) $order->get( 'total_paid_tax_excl' ), $currency );
		$totals[ __( 'Total', 'bs-store' ) ]        = $money( 'total_paid_tax_incl' );

		return $totals;
	}
}
