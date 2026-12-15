<?php
/**
 * Stripe Checkout (the hosted payment page), through the Stripe REST API without the SDK.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment\Methods;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\OrderMath;

/**
 * start() creates a Checkout Session for the cart total (cart id in the metadata) and sends the customer to it.
 * Only the signed webhook (checkout.session.completed / async_payment_succeeded with payment_status "paid") creates
 * the paid order; the return address only shows whether that happened. A repeated webhook finds the order and stops.
 *
 * In the Stripe dashboard add a webhook endpoint at the address shown on the Payment page, with the events
 * checkout.session.completed and checkout.session.async_payment_succeeded, and copy its signing secret here.
 */
final class Stripe extends AbstractMethod {

	private const API = 'https://api.stripe.com/v1/checkout/sessions';

	/** Seconds a signed notification stays valid (Stripe's own default). */
	public const TOLERANCE = 300;

	/** Method id. */
	public function id(): string {
		return 'stripe';
	}

	/** Name. */
	public function title(): string {
		return __( 'Card (Stripe)', 'bs-store' );
	}

	/** Checkout text. */
	public function description(): string {
		return __( 'Pay by card on the secure Stripe payment page.', 'bs-store' );
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array {
		return array(
			'test_mode'       => array(
				'label' => __( 'Test mode', 'bs-store' ),
				'type'  => 'switch',
				'help'  => __( 'On: use your test keys (sk_test_…), no real money moves. Off: live keys.', 'bs-store' ),
			),
			'publishable_key' => array(
				'label' => __( 'Publishable key', 'bs-store' ),
				'type'  => 'text',
			),
			'secret_key'      => array(
				'label' => __( 'Secret key', 'bs-store' ),
				'type'  => 'secret',
			),
			'webhook_secret'  => array(
				'label' => __( 'Webhook signing secret', 'bs-store' ),
				'type'  => 'secret',
				'help'  => __( 'Starts with whsec_. Shown in the Stripe dashboard on the webhook endpoint you add for the address below.', 'bs-store' ),
			),
		);
	}

	/**
	 * Only with keys that fit the mode.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function is_available( Cart $cart, array $totals ): bool {
		return '' !== $this->setting( 'webhook_secret' ) && self::key_matches_mode( $this->setting( 'secret_key' ), '1' === $this->setting( 'test_mode', '1' ) ) && (float) $totals['paid_incl'] > 0.0;
	}

	/**
	 * Creates the Checkout Session and sends the customer to it.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function start( Cart $cart, array $totals ): PaymentResult {
		$currency = $this->currency();
		$customer = Customer::find( (int) $cart->get( 'id_customer' ) );
		$amount   = OrderMath::minor_units( (float) $totals['paid_incl'], $currency['precision'] );
		$params   = self::session_params(
			array(
				'id_cart'     => $cart->id(),
				'amount'      => $amount,
				'currency'    => $currency['iso'],
				/* translators: %s: shop name. */
				'name'        => sprintf( __( 'Order at %s', 'bs-store' ), (string) $this->config->get( 'BS_SHOP_NAME', (string) get_bloginfo( 'name' ) ) ),
				'email'       => null === $customer ? '' : (string) $customer->get( 'email' ),
				'success_url' => $this->urls->return_url( $this->id(), self::return_args( $cart ) ),
				'cancel_url'  => $this->urls->cancel_url(),
			)
		);
		$response = $this->http(
			self::API,
			array(
				'method'  => 'POST',
				'headers' => array(
					'Authorization'   => 'Bearer ' . $this->setting( 'secret_key' ),
					// A double click must not open two sessions for the same cart and amount.
					'Idempotency-Key' => 'bs-store-' . $cart->id() . '-' . $amount . '-' . md5( (string) $cart->get( 'date_upd' ) ),
				),
				'body'    => $params,
			)
		);
		$url      = (string) ( $response['body']['url'] ?? '' );

		return str_starts_with( $url, 'https://' ) ? PaymentResult::redirect( $url ) : PaymentResult::failed( array( __( 'The card payment could not be started. Please try again or choose another payment method.', 'bs-store' ) ) );
	}

	/**
	 * Back from Stripe: shows the order once the webhook recorded the payment.
	 *
	 * @param array<string,string> $query Query arguments.
	 */
	public function handle_return( array $query ): PaymentResult {
		return $this->returned( $query );
	}

	/**
	 * Signed notification from Stripe.
	 *
	 * @param string               $raw_body Body.
	 * @param array<string,string> $headers  Headers.
	 * @return array{status:int,message:string}
	 */
	public function handle_webhook( string $raw_body, array $headers ): array {
		if ( ! self::verify_signature( $raw_body, (string) ( $headers['stripe-signature'] ?? '' ), $this->setting( 'webhook_secret' ), time() ) ) {
			self::log( 'stripe: a notification with a wrong signature was refused.' );
			return self::answer( 400, 'bad signature' );
		}
		$event = json_decode( $raw_body, true );
		$paid  = is_array( $event ) ? self::paid_session( $event ) : null;
		if ( null === $paid ) {
			return self::answer( 200, 'ignored' );
		}

		return $this->record_payment( $paid['id_cart'], OrderMath::from_minor_units( $paid['amount_minor'], $this->currency()['precision'] ), $paid['currency'], $paid['transaction_id'] );
	}

	/**
	 * Checks the Stripe-Signature header: HMAC-SHA256 of "timestamp.body" with the endpoint secret, compared in constant
	 * time with every v1 entry; the timestamp must be within TOLERANCE seconds of now.
	 *
	 * @param string $payload   Raw body.
	 * @param string $header    Stripe-Signature header.
	 * @param string $secret    Webhook signing secret.
	 * @param int    $now       Current Unix time.
	 * @param int    $tolerance Seconds.
	 */
	public static function verify_signature( string $payload, string $header, string $secret, int $now, int $tolerance = self::TOLERANCE ): bool {
		$timestamp  = null;
		$signatures = array();
		foreach ( explode( ',', $header ) as $element ) {
			$pair = explode( '=', trim( $element ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] && ctype_digit( $pair[1] ) ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}
		if ( '' === $secret || null === $timestamp || array() === $signatures || abs( $now - $timestamp ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		$valid    = false;
		foreach ( $signatures as $signature ) {
			$valid = hash_equals( $expected, $signature ) || $valid;
		}

		return $valid;
	}

	/**
	 * Form fields of the Checkout Session request.
	 *
	 * @param array<string,mixed> $args id_cart, amount (cents), currency, name, email, success_url, cancel_url.
	 * @return array<string,string>
	 */
	public static function session_params( array $args ): array {
		$success = (string) $args['success_url'];
		$params  = array(
			'mode'                                   => 'payment',
			'line_items[0][quantity]'                => '1',
			'line_items[0][price_data][currency]'    => strtolower( (string) $args['currency'] ),
			'line_items[0][price_data][unit_amount]' => (string) (int) $args['amount'],
			'line_items[0][price_data][product_data][name]' => (string) $args['name'],
			'client_reference_id'                    => (string) (int) $args['id_cart'],
			'metadata[id_cart]'                      => (string) (int) $args['id_cart'],
			// Stripe fills in {CHECKOUT_SESSION_ID} itself; it must stay unencoded.
			'success_url'                            => $success . ( str_contains( $success, '?' ) ? '&' : '?' ) . 'session_id={CHECKOUT_SESSION_ID}',
			'cancel_url'                             => (string) $args['cancel_url'],
		);
		if ( '' !== (string) ( $args['email'] ?? '' ) ) {
			$params['customer_email'] = (string) $args['email'];
		}

		return $params;
	}

	/**
	 * The paid Checkout Session of an event, null for any other event or an unpaid session.
	 *
	 * @param array<string,mixed> $event Decoded event.
	 * @return array{id_cart:int,amount_minor:int,currency:string,transaction_id:string}|null
	 */
	public static function paid_session( array $event ): ?array {
		$types   = array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' );
		$session = $event['data']['object'] ?? null;
		if ( ! in_array( $event['type'] ?? '', $types, true ) || ! is_array( $session ) || 'paid' !== ( $session['payment_status'] ?? '' ) ) {
			return null;
		}
		$id_cart = (int) ( $session['metadata']['id_cart'] ?? 0 );

		return $id_cart > 0 ? array(
			'id_cart'        => $id_cart,
			'amount_minor'   => (int) ( $session['amount_total'] ?? 0 ),
			'currency'       => strtoupper( (string) ( $session['currency'] ?? '' ) ),
			'transaction_id' => (string) ( $session['payment_intent'] ?? $session['id'] ?? '' ),
		) : null;
	}

	/**
	 * Whether a secret key belongs to the chosen mode (sk_test_ / rk_test_ in test mode, sk_live_ / rk_live_ otherwise).
	 *
	 * @param string $key       Secret or restricted key.
	 * @param bool   $test_mode Test mode on.
	 */
	public static function key_matches_mode( string $key, bool $test_mode ): bool {
		return 1 === preg_match( $test_mode ? '/^(sk|rk)_test_\S+$/' : '/^(sk|rk)_live_\S+$/', $key );
	}
}
