<?php
/**
 * The exchange checkout: both items, both addresses, shipping rule, difference and platform fee, the store's payment
 * methods for the payer; only an address confirmation when no payment is due (or for the side who is paid).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\StoreMarketplace\Model\Seller;

/**
 * Used by the dashboard page and the API alike; the caller has checked that the seller is a party ($side).
 */
final class ExchangeCheckout {

	/**
	 * Constructor.
	 *
	 * @param ExchangeService $service Exchanges.
	 * @param ExchangePayment $payment Payment of the difference.
	 * @param Configuration   $config  Store settings.
	 */
	public function __construct(
		private readonly ExchangeService $service,
		private readonly ExchangePayment $payment,
		private readonly Configuration $config
	) {}

	/**
	 * The seller's own store addresses: id => address lines.
	 *
	 * @param Seller $seller Seller.
	 * @return array<int,string[]>
	 */
	public static function addresses( Seller $seller ): array {
		$out = array();
		foreach ( Address::paginate(
			array(
				'where'    => array( 'id_customer' => (int) $seller->get( 'id_customer' ) ),
				'per_page' => 100,
			)
		)['rows'] as $address ) {
			$out[ $address->id() ] = OrderPresenter::address_lines( $address );
		}

		return $out;
	}

	/**
	 * Everything the checkout page shows.
	 *
	 * @param Exchange     $exchange Exchange.
	 * @param string       $side     Side looking.
	 * @param Seller       $seller   Seller looking.
	 * @param PriceService $prices   Prices.
	 * @return array<string,mixed>
	 */
	public function data( Exchange $exchange, string $side, Seller $seller, PriceService $prices ): array {
		$detail  = ExchangeView::detail( $exchange, $side, $prices );
		$methods = array();
		if ( in_array( 'pay', $detail['actions'], true ) ) {
			$cart    = $this->payment->cart( $exchange, $seller );
			$methods = null === $cart ? array() : $this->payment->methods( $cart );
		}

		return $detail + array(
			'addresses'     => self::addresses( $seller ),
			'methods'       => $methods,
			'shipping_rule' => self::shipping_rule( (string) $this->config->get( 'BS_MP_EXCHANGE_SHIPPING', 'sender' ) ),
			'add_address'   => bs_store_links()->my_account( 'addresses' ),
		);
	}

	/**
	 * Confirms the side's delivery address (the whole checkout when no payment is due from this side).
	 *
	 * @param Exchange $exchange   Exchange.
	 * @param string   $side       Side.
	 * @param int      $id_address Address.
	 * @param int      $user       User acting.
	 * @return string '' when done, else the reason.
	 */
	public function confirm( Exchange $exchange, string $side, int $id_address, int $user ): string {
		return $this->service->set_address( $exchange->id(), $side, $id_address, $user );
	}

	/**
	 * The payer pays: the address first (when given or changed), then the store's payment with the chosen method.
	 *
	 * @param Exchange $exchange   Exchange.
	 * @param string   $side       Side (must be the payer).
	 * @param Seller   $seller     Payer.
	 * @param string   $method     Payment method id.
	 * @param int      $id_address Delivery address of the payer (0 = the one already given).
	 * @param int      $user       User acting.
	 * @return array{result:PaymentResult|null,errors:array<string,string>}
	 */
	public function pay( Exchange $exchange, string $side, Seller $seller, string $method, int $id_address, int $user ): array {
		$fail = static fn( string $field, string $text ): array => array(
			'result' => null,
			'errors' => array( $field => $text ),
		);
		if ( ! in_array( 'pay', ExchangeView::actions( $exchange, $side ), true ) ) {
			return $fail( 'form', __( 'Nothing is to be paid for this exchange now.', 'bs-store-marketplace' ) );
		}
		if ( $id_address > 0 && (int) $exchange->of( 'id_address', $side ) !== $id_address ) {
			$error = $this->service->set_address( $exchange->id(), $side, $id_address, $user );
			if ( '' !== $error ) {
				return $fail( 'id_address', $error );
			}
			$exchange = Exchange::find( $exchange->id() ) ?? $exchange;
		}
		if ( (int) $exchange->of( 'id_address', $side ) <= 0 ) {
			return $fail( 'id_address', __( 'Choose the address where you want to receive the item.', 'bs-store-marketplace' ) );
		}
		$cart = $this->payment->cart( $exchange, $seller );
		if ( null === $cart ) {
			return $fail( 'form', __( 'The payment could not be prepared. Please try again.', 'bs-store-marketplace' ) );
		}
		$result = $this->payment->start( $exchange, $cart, $method );
		if ( PaymentResult::FAILED === $result->type ) {
			return $fail( 'payment_method', implode( ' ', array_map( 'strval', $result->errors ) ) );
		}
		if ( null !== $result->order ) {
			$this->service->link_order( $exchange->id(), $result->order->id() );
		}

		return array(
			'result' => $result,
			'errors' => array(),
		);
	}

	/**
	 * Shipping rule shown on the checkout (setting BS_MP_EXCHANGE_SHIPPING). No carrier is charged through the shop.
	 *
	 * @param string $rule sender | receiver.
	 */
	public static function shipping_rule( string $rule ): string {
		return 'receiver' === $rule
			? __( 'Each of you sends your own item; the side who receives an item pays its shipping (agree on it with the other seller). No shipping is charged here.', 'bs-store-marketplace' )
			: __( 'Each of you sends your own item and pays its shipping. No shipping is charged here.', 'bs-store-marketplace' );
	}
}
