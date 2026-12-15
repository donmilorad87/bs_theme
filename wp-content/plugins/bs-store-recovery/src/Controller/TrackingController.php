<?php
/**
 * Listens to the store: cart changes, checkout steps, the SMS opt-in, orders; adds the contact-capture route and the
 * storefront script that calls it.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Controller;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Notify\ConsentStore;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Notify\PushSubscriptions;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreRecovery\Service\Repository;
use BlazingSun\StoreRecovery\Service\Tracker;
use WP_REST_Request;
use WP_REST_Response;
use wpdb;

/**
 * Store actions used: bs_store_cart_changed, bs_store_checkout_step, bs_store_notify_consent, bs_store_order_created.
 * Route: POST bs-store-front/v1/recovery/contact {email, consent}.
 */
final class TrackingController {

	/**
	 * Constructor.
	 *
	 * @param wpdb           $db          WordPress database object.
	 * @param Configuration  $config      Store settings.
	 * @param CartController $cart_api    Cart of the request and the nonce rule.
	 * @param string         $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly CartController $cart_api,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress and BS Store.
	 */
	public function register(): void {
		add_action( 'bs_store_cart_changed', array( $this, 'cart_changed' ), 10, 2 );
		add_action( 'bs_store_checkout_step', array( $this, 'checkout_step' ), 10, 2 );
		add_action( 'bs_store_notify_consent', array( $this, 'consent' ), 10, 3 );
		add_action( 'bs_store_order_created', array( $this, 'order_created' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 21 );
		add_filter( 'script_module_data_bs-store-recovery', array( $this, 'script_data' ) );
	}

	/**
	 * Action bs_store_cart_changed.
	 *
	 * @param Cart             $cart  Cart.
	 * @param CartService|null $carts Service that made the change.
	 */
	public function cart_changed( $cart, $carts = null ): void {
		if ( $cart instanceof Cart ) {
			$summary = $carts instanceof CartService && $carts->current()?->id() === $cart->id() ? $carts->summary() : $this->summary( $cart );
			$this->tracker()->touch( $cart->id(), (int) $cart->get( 'id_shop' ), $summary, '', $this->contact( $cart ) );
		}
	}

	/**
	 * Action bs_store_checkout_step.
	 *
	 * @param Cart   $cart Cart.
	 * @param string $step Step.
	 */
	public function checkout_step( $cart, $step ): void {
		if ( $cart instanceof Cart ) {
			$this->tracker()->touch( $cart->id(), (int) $cart->get( 'id_shop' ), $this->summary( $cart ), sanitize_key( (string) $step ), $this->contact( $cart ) );
		}
	}

	/**
	 * Action bs_store_notify_consent: an SMS opt-in puts the number on the cart.
	 *
	 * @param string    $kind    sms or email.
	 * @param string    $contact E.164 phone or email.
	 * @param Cart|null $cart    Cart.
	 */
	public function consent( $kind, $contact, $cart ): void {
		if ( $cart instanceof Cart ) {
			$this->tracker()->contact( $cart->id(), 'sms' === $kind ? array( 'phone' => (string) $contact ) : array( 'email' => (string) $contact ) );
		}
	}

	/**
	 * Action bs_store_order_created.
	 *
	 * @param Order $order Order.
	 */
	public function order_created( $order ): void {
		if ( $order instanceof Order ) {
			$this->tracker()->ordered( (int) $order->get( 'id_cart' ), $order->id(), (float) $order->get( 'total_paid_tax_incl' ) );
		}
	}

	/**
	 * REST route.
	 */
	public function routes(): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			'/recovery/contact',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'capture' ),
				'permission_callback' => array( $this->cart_api, 'can_change' ),
				'args'                => array(
					'email'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'consent' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * POST recovery/contact: the email typed at checkout (or "Email me this cart") for the visitor's cart. With GDPR
	 * mode on, only after the visitor ticked the reminder box (consent: true), which is recorded.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function capture( WP_REST_Request $request ): WP_REST_Response {
		$email   = sanitize_email( (string) $request['email'] );
		$consent = (bool) $request['consent'];
		$cart    = $this->cart_api->service()->current();
		if ( '' === $email || ! is_email( $email ) || null === $cart || '1' !== $this->config->get( 'BS_RECOVERY_CAPTURE', '1' ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		if ( NotificationFactory::gdpr_on() && ! $consent ) {
			return new WP_REST_Response(
				array(
					'ok'     => false,
					'reason' => 'consent',
				),
				200
			);
		}
		if ( $consent ) {
			( new ConsentStore( $this->db ) )->record( 'email', $email, true, 'capture', (int) $cart->get( 'id_customer' ) );
		}
		$tracker = $this->tracker();
		$tracker->touch( $cart->id(), (int) $cart->get( 'id_shop' ), $this->summary( $cart ), '', array() );
		$ok = $tracker->contact( $cart->id(), array( 'email' => strtolower( $email ) ) );

		return new WP_REST_Response( array( 'ok' => $ok ), 200 );
	}

	/**
	 * Capture script on store pages (checkout email field, "Email me this cart" on the cart page).
	 */
	public function assets(): void {
		if ( ! wp_style_is( 'bs-store-public', 'enqueued' ) || '1' !== $this->config->get( 'BS_RECOVERY_CAPTURE', '1' ) ) {
			return;
		}
		$path = 'assets/js/public/capture.js';
		wp_enqueue_script_module( 'bs-store-recovery', plugins_url( $path, $this->plugin_file ), array(), (string) filemtime( dirname( $this->plugin_file ) . '/' . $path ) );
	}

	/**
	 * Settings of the capture script. Pages may be cached: everything here is the same for every visitor.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return array<string,mixed>
	 */
	public function script_data( array $data ): array {
		return $data + array(
			'api'     => esc_url_raw( rest_url( CartController::API_NAMESPACE . '/' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'consent' => NotificationFactory::gdpr_on(),
			'i18n'    => array(
				'remind'  => __( 'Email me a reminder if I do not finish my order', 'bs-store-recovery' ),
				'save'    => __( 'Email me this cart', 'bs-store-recovery' ),
				'saveBtn' => __( 'Send', 'bs-store-recovery' ),
				'saveTip' => __( 'We send you a link to this cart, so you can finish on any device. One reminder at most; unsubscribe at any time.', 'bs-store-recovery' ),
				'email'   => __( 'Email address', 'bs-store-recovery' ),
				'saved'   => __( 'Saved. Check your inbox later.', 'bs-store-recovery' ),
				'failed'  => __( 'Please enter a valid email address.', 'bs-store-recovery' ),
			),
		);
	}

	/**
	 * Summary of the cart when it is the request's cart (it is for every storefront action), else null.
	 *
	 * @param Cart $cart Cart.
	 * @return array<string,mixed>|null
	 */
	private function summary( Cart $cart ): ?array {
		$carts   = $this->cart_api->service();
		$current = $carts->current();

		return null !== $current && $current->id() === $cart->id() ? $carts->summary() : null;
	}

	/**
	 * Contact of a cart: its customer (a guest after the guest step), else the signed-in user's customer.
	 *
	 * @param Cart $cart Cart.
	 * @return array{id_customer:int,email:string,locale:string}
	 */
	private function contact( Cart $cart ): array {
		$customer = Customer::find( (int) $cart->get( 'id_customer' ) );
		if ( null === $customer && get_current_user_id() > 0 ) {
			$customer = Customer::find_by_user( get_current_user_id() );
		}
		if ( null !== $customer ) {
			( new PushSubscriptions( $this->db ) )->attach( $cart->id(), $customer->id() );
		}

		return array(
			'id_customer' => null === $customer ? 0 : $customer->id(),
			'email'       => null === $customer ? '' : strtolower( (string) $customer->get( 'email' ) ),
			'locale'      => determine_locale(),
		);
	}

	/**
	 * Tracker.
	 */
	private function tracker(): Tracker {
		return new Tracker( new Repository( $this->db ) );
	}
}
