<?php
/**
 * Tests for the payment rules that need no gateway: restrictions, Stripe and PayPal requests and checks.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Payment\Methods\PayPal;
use BlazingSun\Store\Payment\Methods\Stripe;
use BlazingSun\Store\Service\PaymentService;
use PHPUnit\Framework\TestCase;

final class PaymentGatewaysTest extends TestCase {

	private const SECRET  = 'whsec_test_fixture';
	private const PAYLOAD = '{"id":"evt_1","type":"checkout.session.completed"}';
	private const NOW     = 1798765432;

	private static function stripe_header( int $time, string $payload = self::PAYLOAD, string $secret = self::SECRET ): string {
		return 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $payload, $secret ) . ',v0=ignored';
	}

	public function testRestrictionsWithoutRowsAllowEverything(): void {
		$facts = array(
			'currency' => 1,
			'groups'   => array( 3 ),
			'country'  => 190,
			'carrier'  => 2,
		);

		$this->assertTrue( PaymentService::passes( array(), $facts ) );
		$this->assertTrue( PaymentService::passes( array( 'country' => array( 190, 8 ) ), $facts ) );
		$this->assertFalse( PaymentService::passes( array( 'country' => array( 8 ) ), $facts ) );
		$this->assertTrue( PaymentService::passes( array( 'group' => array( 1, 3 ) ), $facts ) );
		$this->assertFalse( PaymentService::passes( array( 'group' => array( 1 ) ), $facts ) );
		$this->assertFalse( PaymentService::passes( array( 'carrier' => array( 5 ) ), $facts ) );
		$this->assertFalse( PaymentService::passes( array( 'currency' => array( 2 ) ), $facts ) );
	}

	public function testCarrierRestrictionIgnoredForCartsWithoutShipping(): void {
		$facts = array(
			'currency' => 1,
			'groups'   => array( 3 ),
			'country'  => 190,
			'carrier'  => 0,
		);

		$this->assertTrue( PaymentService::passes( array( 'carrier' => array( 5 ) ), $facts ) );
	}

	public function testStripeSignatureAccepted(): void {
		$this->assertTrue( Stripe::verify_signature( self::PAYLOAD, self::stripe_header( self::NOW - 10 ), self::SECRET, self::NOW ) );
	}

	public function testStripeSignatureAcceptsAnyMatchingV1(): void {
		$header = 't=' . self::NOW . ',v1=' . str_repeat( 'a', 64 ) . ',v1=' . hash_hmac( 'sha256', self::NOW . '.' . self::PAYLOAD, self::SECRET );

		$this->assertTrue( Stripe::verify_signature( self::PAYLOAD, $header, self::SECRET, self::NOW ) );
	}

	public function testStripeSignatureRefused(): void {
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD . ' ', self::stripe_header( self::NOW ), self::SECRET, self::NOW ), 'changed body' );
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD, self::stripe_header( self::NOW, self::PAYLOAD, 'other' ), self::SECRET, self::NOW ), 'other secret' );
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD, self::stripe_header( self::NOW - 301 ), self::SECRET, self::NOW ), 'too old' );
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD, self::stripe_header( self::NOW + 301 ), self::SECRET, self::NOW ), 'from the future' );
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD, 'v1=abc', self::SECRET, self::NOW ), 'no timestamp' );
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD, 't=' . self::NOW . ',v0=' . hash_hmac( 'sha256', self::NOW . '.' . self::PAYLOAD, self::SECRET ), self::SECRET, self::NOW ), 'only v0' );
		$this->assertFalse( Stripe::verify_signature( self::PAYLOAD, self::stripe_header( self::NOW ), '', self::NOW ), 'no secret set' );
	}

	public function testStripeSessionParameters(): void {
		$params = Stripe::session_params(
			array(
				'id_cart'     => 42,
				'amount'      => 1099,
				'currency'    => 'EUR',
				'name'        => 'Order at My shop',
				'email'       => 'jane@example.com',
				'success_url' => 'https://shop.test/return?id_cart=42',
				'cancel_url'  => 'https://shop.test/cart/',
			)
		);

		$this->assertSame( 'payment', $params['mode'] );
		$this->assertSame( 'eur', $params['line_items[0][price_data][currency]'] );
		$this->assertSame( '1099', $params['line_items[0][price_data][unit_amount]'] );
		$this->assertSame( '1', $params['line_items[0][quantity]'] );
		$this->assertSame( 'Order at My shop', $params['line_items[0][price_data][product_data][name]'] );
		$this->assertSame( '42', $params['client_reference_id'] );
		$this->assertSame( '42', $params['metadata[id_cart]'] );
		$this->assertSame( 'jane@example.com', $params['customer_email'] );
		$this->assertSame( 'https://shop.test/return?id_cart=42&session_id={CHECKOUT_SESSION_ID}', $params['success_url'] );
		$this->assertSame( 'https://shop.test/cart/', $params['cancel_url'] );
	}

	public function testStripePaidSessionIsRead(): void {
		$event = array(
			'type' => 'checkout.session.completed',
			'data' => array(
				'object' => array(
					'object'         => 'checkout.session',
					'payment_status' => 'paid',
					'amount_total'   => 1099,
					'currency'       => 'eur',
					'payment_intent' => 'pi_123',
					'metadata'       => array( 'id_cart' => '42' ),
				),
			),
		);

		$this->assertSame(
			array(
				'id_cart'        => 42,
				'amount_minor'   => 1099,
				'currency'       => 'EUR',
				'transaction_id' => 'pi_123',
			),
			Stripe::paid_session( $event )
		);
	}

	public function testStripeUnpaidOrOtherEventsAreSkipped(): void {
		$session = array(
			'payment_status' => 'unpaid',
			'amount_total'   => 1099,
			'currency'       => 'eur',
			'metadata'       => array( 'id_cart' => '42' ),
		);

		$this->assertNull(
			Stripe::paid_session(
				array(
					'type' => 'checkout.session.completed',
					'data' => array( 'object' => $session ),
				)
			)
		);
		$this->assertNull(
			Stripe::paid_session(
				array(
					'type' => 'charge.succeeded',
					'data' => array( 'object' => array( 'payment_status' => 'paid' ) + $session ),
				)
			)
		);
		$this->assertNull(
			Stripe::paid_session(
				array(
					'type' => 'checkout.session.completed',
					'data' => array(
						'object' => array(
							'payment_status' => 'paid',
							'metadata'       => array(),
						) + $session,
					),
				)
			)
		);
		$this->assertNotNull(
			Stripe::paid_session(
				array(
					'type' => 'checkout.session.async_payment_succeeded',
					'data' => array( 'object' => array( 'payment_status' => 'paid' ) + $session ),
				)
			)
		);
	}

	public function testStripeKeyMustMatchTheMode(): void {
		$this->assertTrue( Stripe::key_matches_mode( 'sk_test_abc', true ) );
		$this->assertFalse( Stripe::key_matches_mode( 'sk_live_abc', true ) );
		$this->assertTrue( Stripe::key_matches_mode( 'rk_live_abc', false ) );
		$this->assertFalse( Stripe::key_matches_mode( '', false ) );
	}

	public function testPayPalOrderBody(): void {
		$body = PayPal::order_body(
			array(
				'id_cart'    => 42,
				'amount'     => 10.5,
				'precision'  => 2,
				'currency'   => 'eur',
				'brand'      => 'My shop',
				'return_url' => 'https://shop.test/return',
				'cancel_url' => 'https://shop.test/cart/',
			)
		);

		$this->assertSame( 'CAPTURE', $body['intent'] );
		$this->assertSame( '42', $body['purchase_units'][0]['custom_id'] );
		$this->assertSame(
			array(
				'currency_code' => 'EUR',
				'value'         => '10.50',
			),
			$body['purchase_units'][0]['amount']
		);
		$this->assertSame( 'https://shop.test/return', $body['payment_source']['paypal']['experience_context']['return_url'] );
		$this->assertSame( 'https://shop.test/cart/', $body['payment_source']['paypal']['experience_context']['cancel_url'] );
		$this->assertSame( 'PAY_NOW', $body['payment_source']['paypal']['experience_context']['user_action'] );
	}

	public function testPayPalApprovalLink(): void {
		$links = array(
			'links' => array(
				array(
					'rel'  => 'self',
					'href' => 'https://api-m.paypal.com/v2/checkout/orders/5O1',
				),
				array(
					'rel'  => 'payer-action',
					'href' => 'https://www.paypal.com/checkoutnow?token=5O1',
				),
			),
		);

		$this->assertSame( 'https://www.paypal.com/checkoutnow?token=5O1', PayPal::approval_url( $links ) );
		$this->assertSame( '', PayPal::approval_url( array( 'links' => array() ) ) );
	}

	public function testPayPalCaptureIsRead(): void {
		$response = array(
			'id'             => '5O1',
			'status'         => 'COMPLETED',
			'purchase_units' => array(
				array(
					'custom_id' => '42',
					'payments'  => array(
						'captures' => array(
							array(
								'id'     => 'CAP1',
								'status' => 'COMPLETED',
								'amount' => array(
									'currency_code' => 'EUR',
									'value'         => '10.50',
								),
							),
						),
					),
				),
			),
		);

		$this->assertSame(
			array(
				'id_cart'        => 42,
				'amount'         => 10.5,
				'currency'       => 'EUR',
				'transaction_id' => 'CAP1',
			),
			PayPal::capture_result( $response )
		);
		$response['purchase_units'][0]['payments']['captures'][0]['status'] = 'PENDING';
		$this->assertNull( PayPal::capture_result( $response ) );
	}

	public function testPayPalVerifyBodyKeepsTheEventByteForByte(): void {
		$raw  = '{"id":"WH-1",  "event_type":"PAYMENT.CAPTURE.COMPLETED","resource":{"amount":{"value":"10.50"}}}';
		$body = PayPal::verify_body(
			array(
				'paypal-auth-algo'         => 'SHA256withRSA',
				'paypal-cert-url'          => 'https://api.paypal.com/v1/notifications/certs/CERT-1',
				'paypal-transmission-id'   => 'tid',
				'paypal-transmission-sig'  => 'sig==',
				'paypal-transmission-time' => '2026-12-08T10:00:00Z',
			),
			'WEBHOOK1',
			$raw
		);

		$this->assertStringEndsWith( ',"webhook_event":' . $raw . '}', $body );
		$decoded = json_decode( $body, true );
		$this->assertSame( 'WEBHOOK1', $decoded['webhook_id'] );
		$this->assertSame( 'sig==', $decoded['transmission_sig'] );
		$this->assertSame( 'SHA256withRSA', $decoded['auth_algo'] );
	}

	public function testPayPalVerifyBodyRefusesMissingHeadersOrBadJson(): void {
		$this->assertSame( '', PayPal::verify_body( array(), 'WEBHOOK1', '{}' ) );
		$headers = array(
			'paypal-auth-algo'         => 'a',
			'paypal-cert-url'          => 'b',
			'paypal-transmission-id'   => 'c',
			'paypal-transmission-sig'  => 'd',
			'paypal-transmission-time' => 'e',
		);
		$this->assertSame( '', PayPal::verify_body( $headers, 'WEBHOOK1', 'not json' ) );
		$this->assertSame( '', PayPal::verify_body( $headers, '', '{}' ) );
	}

	public function testPayPalTokenCache(): void {
		$cached = array(
			'token'       => 'A21',
			'expires'     => self::NOW + 100,
			'fingerprint' => 'abc',
		);

		$this->assertTrue( PayPal::token_usable( $cached, self::NOW, 'abc' ) );
		$this->assertFalse( PayPal::token_usable( $cached, self::NOW + 100, 'abc' ) );
		$this->assertFalse( PayPal::token_usable( $cached, self::NOW, 'other account' ) );
		$this->assertFalse( PayPal::token_usable( array(), self::NOW, 'abc' ) );
	}
}
