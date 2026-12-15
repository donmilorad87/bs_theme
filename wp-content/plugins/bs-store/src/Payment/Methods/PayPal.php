<?php
/**
 * PayPal through the Orders v2 REST API, without the SDK.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment\Methods;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Payment\PaymentResult;

/**
 * start() creates a PayPal order for the cart total (cart id as custom_id) and sends the customer to approve it.
 * On return the payment is captured and the paid order created. The webhook PAYMENT.CAPTURE.COMPLETED (checked with
 * PayPal's verify-webhook-signature endpoint) creates it too when the customer never came back; whichever comes
 * second finds the order and stops.
 *
 * The OAuth token is kept in the option bs_store_paypal_token until shortly before it expires.
 */
final class PayPal extends AbstractMethod {

	private const LIVE    = 'https://api-m.paypal.com';
	private const SANDBOX = 'https://api-m.sandbox.paypal.com';

	private const TOKEN_OPTION = 'bs_store_paypal_token';

	/** Headers PayPal signs a notification with. */
	private const SIGNATURE_HEADERS = array(
		'auth_algo'         => 'paypal-auth-algo',
		'cert_url'          => 'paypal-cert-url',
		'transmission_id'   => 'paypal-transmission-id',
		'transmission_sig'  => 'paypal-transmission-sig',
		'transmission_time' => 'paypal-transmission-time',
	);

	/** Method id. */
	public function id(): string {
		return 'paypal';
	}

	/** Name. */
	public function title(): string {
		return __( 'PayPal', 'bs-store' );
	}

	/** Checkout text. */
	public function description(): string {
		return __( 'Pay with your PayPal account or a card through PayPal.', 'bs-store' );
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array {
		return array(
			'sandbox'    => array(
				'label' => __( 'Sandbox mode', 'bs-store' ),
				'type'  => 'switch',
				'help'  => __( 'On: use the credentials of a PayPal sandbox app, no real money moves.', 'bs-store' ),
			),
			'client_id'  => array(
				'label' => __( 'Client ID', 'bs-store' ),
				'type'  => 'text',
			),
			'secret'     => array(
				'label' => __( 'Secret', 'bs-store' ),
				'type'  => 'secret',
			),
			'webhook_id' => array(
				'label' => __( 'Webhook ID', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Add a webhook for the address below with the event "Payment capture completed" in your PayPal app, then copy its ID here.', 'bs-store' ),
			),
		);
	}

	/**
	 * Only once the credentials are filled in.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function is_available( Cart $cart, array $totals ): bool {
		return '' !== $this->setting( 'client_id' ) && '' !== $this->setting( 'secret' ) && (float) $totals['paid_incl'] > 0.0;
	}

	/**
	 * Creates the PayPal order and sends the customer to approve it.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Totals.
	 */
	public function start( Cart $cart, array $totals ): PaymentResult {
		$currency = $this->currency();
		$body     = self::order_body(
			array(
				'id_cart'    => $cart->id(),
				'amount'     => (float) $totals['paid_incl'],
				'precision'  => $currency['precision'],
				'currency'   => $currency['iso'],
				'brand'      => (string) $this->config->get( 'BS_SHOP_NAME', (string) get_bloginfo( 'name' ) ),
				'return_url' => $this->urls->return_url( $this->id(), self::return_args( $cart ) ),
				'cancel_url' => $this->urls->cancel_url(),
			)
		);
		$response = $this->api( 'POST', '/v2/checkout/orders', (string) wp_json_encode( $body ), 'bs-store-' . $cart->id() . '-' . md5( (string) wp_json_encode( $body['purchase_units'] ) . $cart->get( 'date_upd' ) ) );
		$url      = self::approval_url( $response['body'] );

		return '' !== $url ? PaymentResult::redirect( $url ) : PaymentResult::failed( array( __( 'The PayPal payment could not be started. Please try again or choose another payment method.', 'bs-store' ) ) );
	}

	/**
	 * Back from PayPal: captures the approved payment and places the paid order.
	 *
	 * @param array<string,string> $query Query arguments: id_cart, key, token (PayPal order id).
	 */
	public function handle_return( array $query ): PaymentResult {
		$shown = $this->returned( $query );
		$token = (string) ( $query['token'] ?? '' );
		if ( PaymentResult::PENDING !== $shown->type || 1 !== preg_match( '/^[A-Z0-9]{1,64}$/', $token ) ) {
			return $shown;
		}
		$response = $this->api( 'POST', '/v2/checkout/orders/' . $token . '/capture', '{}', 'bs-store-capture-' . $token );
		$capture  = self::capture_result( $response['body'] );
		if ( null === $capture || absint( $query['id_cart'] ?? 0 ) !== $capture['id_cart'] ) {
			// Already captured (the webhook was faster) or still pending at PayPal: the webhook records it.
			return 422 === $response['code'] || 'PENDING' === ( $response['body']['status'] ?? '' ) ? PaymentResult::pending() : PaymentResult::failed( array( __( 'PayPal did not confirm the payment. Nothing was charged; please try again.', 'bs-store' ) ) );
		}
		$this->record_payment( $capture['id_cart'], $capture['amount'], $capture['currency'], $capture['transaction_id'] );

		return $this->returned( $query );
	}

	/**
	 * Notification from PayPal.
	 *
	 * @param string               $raw_body Body.
	 * @param array<string,string> $headers  Headers.
	 * @return array{status:int,message:string}
	 */
	public function handle_webhook( string $raw_body, array $headers ): array {
		$verify = self::verify_body( $headers, $this->setting( 'webhook_id' ), $raw_body );
		$result = '' === $verify ? array( 'body' => array() ) : $this->api( 'POST', '/v1/notifications/verify-webhook-signature', $verify );
		if ( 'SUCCESS' !== ( $result['body']['verification_status'] ?? '' ) ) {
			self::log( 'paypal: a notification that PayPal did not verify was refused.' );
			return self::answer( 400, 'bad signature' );
		}
		$event    = json_decode( $raw_body, true );
		$resource = is_array( $event ) && 'PAYMENT.CAPTURE.COMPLETED' === ( $event['event_type'] ?? '' ) ? ( $event['resource'] ?? null ) : null;
		if ( ! is_array( $resource ) ) {
			return self::answer( 200, 'ignored' );
		}
		$id_cart = (int) ( $resource['custom_id'] ?? 0 );
		if ( 0 === $id_cart ) {
			$order_id = (string) ( $resource['supplementary_data']['related_ids']['order_id'] ?? '' );
			$order    = 1 === preg_match( '/^[A-Z0-9]{1,64}$/', $order_id ) ? $this->api( 'GET', '/v2/checkout/orders/' . $order_id ) : array( 'body' => array() );
			$id_cart  = (int) ( $order['body']['purchase_units'][0]['custom_id'] ?? 0 );
		}

		return $this->record_payment( $id_cart, (float) ( $resource['amount']['value'] ?? 0 ), (string) ( $resource['amount']['currency_code'] ?? '' ), (string) ( $resource['id'] ?? '' ) );
	}

	/**
	 * Body of the create-order request.
	 *
	 * @param array<string,mixed> $args id_cart, amount, precision, currency, brand, return_url, cancel_url.
	 * @return array<string,mixed>
	 */
	public static function order_body( array $args ): array {
		return array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(
				array(
					'custom_id' => (string) (int) $args['id_cart'],
					'amount'    => array(
						'currency_code' => strtoupper( (string) $args['currency'] ),
						'value'         => number_format( (float) $args['amount'], (int) $args['precision'], '.', '' ),
					),
				),
			),
			'payment_source' => array(
				'paypal' => array(
					'experience_context' => array(
						'brand_name'  => mb_substr( (string) $args['brand'], 0, 127 ),
						'user_action' => 'PAY_NOW',
						'return_url'  => (string) $args['return_url'],
						'cancel_url'  => (string) $args['cancel_url'],
					),
				),
			),
		);
	}

	/**
	 * Address the customer approves the payment at ("payer-action", or "approve" in older answers); '' when missing.
	 *
	 * @param array<string,mixed> $response Create-order answer.
	 */
	public static function approval_url( array $response ): string {
		foreach ( (array) ( $response['links'] ?? array() ) as $link ) {
			if ( is_array( $link ) && in_array( $link['rel'] ?? '', array( 'payer-action', 'approve' ), true ) && str_starts_with( (string) ( $link['href'] ?? '' ), 'https://' ) ) {
				return (string) $link['href'];
			}
		}

		return '';
	}

	/**
	 * The completed capture of a capture answer, null when the payment is not completed.
	 *
	 * @param array<string,mixed> $response Capture answer.
	 * @return array{id_cart:int,amount:float,currency:string,transaction_id:string}|null
	 */
	public static function capture_result( array $response ): ?array {
		$unit    = $response['purchase_units'][0] ?? array();
		$capture = $unit['payments']['captures'][0] ?? array();
		if ( 'COMPLETED' !== ( $response['status'] ?? '' ) || 'COMPLETED' !== ( $capture['status'] ?? '' ) ) {
			return null;
		}

		return array(
			'id_cart'        => (int) ( $capture['custom_id'] ?? $unit['custom_id'] ?? 0 ),
			'amount'         => (float) ( $capture['amount']['value'] ?? 0 ),
			'currency'       => strtoupper( (string) ( $capture['amount']['currency_code'] ?? '' ) ),
			'transaction_id' => (string) ( $capture['id'] ?? '' ),
		);
	}

	/**
	 * Body of the verify-webhook-signature request. The event goes in exactly as received (PayPal compares the bytes),
	 * so the JSON is put together around it. '' when a header or the webhook id is missing or the body is not JSON.
	 *
	 * @param array<string,string> $headers    Request headers, lower case with dashes.
	 * @param string               $webhook_id Webhook id from the PayPal app.
	 * @param string               $raw_body   Body as received.
	 */
	public static function verify_body( array $headers, string $webhook_id, string $raw_body ): string {
		if ( '' === $webhook_id || ! is_array( json_decode( $raw_body, true ) ) ) {
			return '';
		}
		$fields = array();
		foreach ( self::SIGNATURE_HEADERS as $field => $header ) {
			if ( '' === (string) ( $headers[ $header ] ?? '' ) ) {
				return '';
			}
			$fields[ $field ] = (string) $headers[ $header ];
		}
		$fields['webhook_id'] = $webhook_id;
		$json                 = (string) wp_json_encode( $fields );

		return substr( $json, 0, -1 ) . ',"webhook_event":' . $raw_body . '}';
	}

	/**
	 * Whether a cached token can still be used for these credentials.
	 *
	 * @param array<string,mixed> $cached      Option value: token, expires, fingerprint.
	 * @param int                 $now         Current Unix time.
	 * @param string              $fingerprint Fingerprint of the mode and client id.
	 */
	public static function token_usable( array $cached, int $now, string $fingerprint ): bool {
		return '' !== (string) ( $cached['token'] ?? '' ) && (int) ( $cached['expires'] ?? 0 ) > $now && hash_equals( (string) ( $cached['fingerprint'] ?? '' ), $fingerprint );
	}

	/**
	 * Calls the PayPal API with a bearer token.
	 *
	 * @param string $method     HTTP method.
	 * @param string $path       Path.
	 * @param string $body       JSON body, '' for none.
	 * @param string $request_id PayPal-Request-Id (makes a repeated call safe), '' for none.
	 * @return array{code:int,body:array<string,mixed>}
	 */
	private function api( string $method, string $path, string $body = '', string $request_id = '' ): array {
		$token = $this->token();
		if ( '' === $token ) {
			return array(
				'code' => 0,
				'body' => array(),
			);
		}
		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
		);
		if ( '' !== $request_id ) {
			$headers['PayPal-Request-Id'] = $request_id;
		}

		return $this->http(
			$this->base() . $path,
			array(
				'method'  => $method,
				'headers' => $headers,
			) + ( '' === $body ? array() : array( 'body' => $body ) )
		);
	}

	/**
	 * OAuth token: the cached one, or a new one from PayPal.
	 */
	private function token(): string {
		$fingerprint = hash( 'sha256', $this->base() . '|' . $this->setting( 'client_id' ) );
		$cached      = get_option( self::TOKEN_OPTION, array() );
		if ( is_array( $cached ) && self::token_usable( $cached, time(), $fingerprint ) ) {
			return (string) $cached['token'];
		}
		$response = $this->http(
			$this->base() . '/v1/oauth2/token',
			array(
				'method'  => 'POST',
				'headers' => array(
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication, as PayPal requires.
					'Authorization' => 'Basic ' . base64_encode( $this->setting( 'client_id' ) . ':' . $this->setting( 'secret' ) ),
				),
				'body'    => array( 'grant_type' => 'client_credentials' ),
			)
		);
		$token    = (string) ( $response['body']['access_token'] ?? '' );
		if ( '' !== $token ) {
			$value = array(
				'token'       => $token,
				// A minute early, so a token never expires in the middle of a payment.
				'expires'     => time() + max( 0, (int) ( $response['body']['expires_in'] ?? 0 ) - 60 ),
				'fingerprint' => $fingerprint,
			);
			update_option( self::TOKEN_OPTION, $value, false );
		}

		return $token;
	}

	/**
	 * API address of the chosen mode.
	 */
	private function base(): string {
		return '1' === $this->setting( 'sandbox', '1' ) ? self::SANDBOX : self::LIVE;
	}
}
