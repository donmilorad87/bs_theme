<?php
/**
 * Public side of the notifications: browser push subscriptions, app device tokens, SMS / email consent, the
 * unsubscribe page, the service worker, the retry cron and the storefront script.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Controller\Api\ApiAccess;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Notify\ChannelInterface;
use BlazingSun\Store\Notify\ConsentStore;
use BlazingSun\Store\Notify\LogRepository;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Notify\Phone;
use BlazingSun\Store\Notify\PushSubscriptions;
use BlazingSun\Store\Notify\Token;
use BlazingSun\Store\Service\Configuration;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use wpdb;

/**
 * Routes (bs-store-front/v1): POST push/subscribe, POST push/unsubscribe, POST push/token (app, signed-in customer),
 * POST notify/consent. Every one needs the REST nonce on cookie requests (CartController::can_change).
 */
final class NotifyController {

	/** Retry cron (every five minutes) and the daily log clean-up. */
	public const CRON_RETRY = 'bs_store_notify_retry';
	public const CRON_PRUNE = 'bs_store_notify_prune';

	/** WP-cron interval shared by the store's frequent jobs. */
	public const SCHEDULE = 'bs_store_five_minutes';

	/** Query argument that serves the service worker (scope "/"). */
	public const SW_ARG = 'bs_store_push_sw';

	/** Retries per cron run (shared hosting: small batches). */
	private const BATCH = 20;

	/** Lock option of the retry run. */
	private const LOCK = 'bs_store_notify_retry_lock';

	/**
	 * Constructor.
	 *
	 * @param wpdb           $db          WordPress database object.
	 * @param Configuration  $config      Store settings.
	 * @param int            $shop_id     Current shop.
	 * @param CartController $cart_api    Cart of the request and the nonce rule.
	 * @param ApiAccess      $access      Signed-in customer of an app request.
	 * @param string         $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly int $shop_id,
		private readonly CartController $cart_api,
		private readonly ApiAccess $access,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- five minutes is the point: reminders and retries on shared hosting.
		add_action( self::CRON_RETRY, array( $this, 'retry_due' ) );
		add_action( self::CRON_PRUNE, array( $this, 'prune' ) );
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( 'template_redirect', array( $this, 'public_request' ), 0 );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'bs_gdpr_services', array( $this, 'gdpr_services' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_filter( 'script_module_data_bs-store-notify', array( $this, 'script_data' ) );
		( new NotifyPrivacyController( $this->db ) )->register();
	}

	/**
	 * Filter cron_schedules: every five minutes.
	 *
	 * @param mixed $schedules Schedules.
	 * @return array<string,array{interval:int,display:string}>
	 */
	public static function schedules( $schedules ): array {
		$schedules                   = is_array( $schedules ) ? $schedules : array();
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (BS Store)', 'bs-store' ),
		);

		return $schedules;
	}

	/**
	 * Schedules the cron events once.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_RETRY ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::CRON_RETRY );
		}
		if ( ! wp_next_scheduled( self::CRON_PRUNE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PRUNE );
		}
	}

	/**
	 * Cron: sends again what failed for a passing reason, a small batch at a time, never twice at once.
	 */
	public function retry_due(): void {
		if ( ! self::lock( self::LOCK ) ) {
			return;
		}
		try {
			$service = NotificationFactory::service( $this->db, $this->config, $this->shop_id );
			foreach ( ( new LogRepository( $this->db, $this->shop_id ) )->due( time(), self::BATCH ) as $row ) {
				$service->retry( $row );
			}
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Takes a run lock (an option added atomically); a lock older than ten minutes is from a run that died.
	 *
	 * @param string $name Option name.
	 */
	public static function lock( string $name ): bool {
		if ( add_option( $name, (string) time(), '', false ) ) {
			return true;
		}
		if ( (int) get_option( $name, '0' ) < time() - 10 * MINUTE_IN_SECONDS ) {
			update_option( $name, (string) time(), false );
			return true;
		}

		return false;
	}

	/**
	 * Cron: deletes log rows older than BS_NOTIFY_LOG_DAYS (default 180).
	 */
	public function prune(): void {
		( new LogRepository( $this->db, $this->shop_id ) )->prune( max( 7, (int) $this->config->get( 'BS_NOTIFY_LOG_DAYS', '180' ) ) );
	}

	/**
	 * Service worker and unsubscribe page; both work for anyone, the second only with a signed token.
	 */
	public function public_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- the service worker is a static file; the unsubscribe token is signed (Token).
		if ( isset( $_GET[ self::SW_ARG ] ) ) {
			$this->serve_worker();
		}
		if ( isset( $_GET[ NotificationFactory::UNSUBSCRIBE_ARG ] ) ) {
			$this->unsubscribe_page( sanitize_text_field( wp_unslash( $_GET[ NotificationFactory::UNSUBSCRIBE_ARG ] ) ), isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] );
		}
		// phpcs:enable
	}

	/**
	 * REST routes.
	 */
	public function routes(): void {
		$routes = array(
			'/push/subscribe'   => array( $this, 'push_subscribe' ),
			'/push/unsubscribe' => array( $this, 'push_unsubscribe' ),
			'/push/token'       => array( $this, 'push_token' ),
			'/notify/consent'   => array( $this, 'consent' ),
		);
		foreach ( $routes as $path => $callback ) {
			register_rest_route(
				CartController::API_NAMESPACE,
				$path,
				array(
					'methods'             => 'POST',
					'callback'            => $callback,
					'permission_callback' => array( $this->cart_api, 'can_change' ),
				)
			);
		}
	}

	/**
	 * POST push/subscribe {endpoint, keys: {p256dh, auth}}: the browser's Web Push subscription, tied to the cart
	 * and the signed-in customer. The browser's permission prompt (after a click) is the consent.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function push_subscribe( WP_REST_Request $request ): WP_REST_Response {
		$endpoint = mb_substr( trim( (string) $request->get_param( 'endpoint' ) ), 0, 2000 );
		$keys     = (array) $request->get_param( 'keys' );
		$p256dh   = sanitize_text_field( (string) ( $keys['p256dh'] ?? '' ) );
		$auth     = sanitize_text_field( (string) ( $keys['auth'] ?? '' ) );
		if ( ! PushSubscriptions::valid_webpush( $endpoint, $p256dh, $auth ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$cart = $this->cart_api->service()->current();
		$id   = ( new PushSubscriptions( $this->db ) )->save(
			array(
				'type'        => 'webpush',
				'endpoint'    => $endpoint,
				'p256dh'      => $p256dh,
				'auth'        => $auth,
				'id_customer' => $this->customer_id( $cart ),
				'id_cart'     => null === $cart ? 0 : $cart->id(),
				'user_agent'  => $request->get_header( 'User-Agent' ) ?? '',
			)
		);

		return new WP_REST_Response( array( 'ok' => $id > 0 ), $id > 0 ? 200 : 500 );
	}

	/**
	 * POST push/unsubscribe {endpoint}: the browser ended its subscription.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function push_unsubscribe( WP_REST_Request $request ): WP_REST_Response {
		$endpoint = mb_substr( trim( (string) $request->get_param( 'endpoint' ) ), 0, 4096 );

		return new WP_REST_Response( array( 'ok' => '' !== $endpoint && ( new PushSubscriptions( $this->db ) )->remove( $endpoint ) ), 200 );
	}

	/**
	 * POST push/token {token, platform}: an app's FCM device token for the signed-in customer (Bearer token).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function push_token( WP_REST_Request $request ) {
		$customer = $this->access->customer();
		if ( $customer instanceof WP_Error ) {
			return $customer;
		}
		$token = trim( (string) $request->get_param( 'token' ) );
		if ( ! PushSubscriptions::valid_fcm( $token ) ) {
			return new WP_Error( 'bs_store_push_token', __( 'This device token is not valid.', 'bs-store' ), array( 'status' => 400 ) );
		}
		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );
		$id       = ( new PushSubscriptions( $this->db ) )->save(
			array(
				'type'        => 'fcm',
				'endpoint'    => $token,
				'id_customer' => $customer->id(),
				'id_cart'     => 0,
				'user_agent'  => in_array( $platform, array( 'android', 'ios', 'web' ), true ) ? $platform : '',
			)
		);

		return new WP_REST_Response( array( 'ok' => $id > 0 ), $id > 0 ? 200 : 500 );
	}

	/**
	 * POST notify/consent {kind: sms|email, phone|email, id_country, granted}: the checkout's opt-in boxes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function consent( WP_REST_Request $request ) {
		$kind = sanitize_key( (string) $request->get_param( 'kind' ) );
		$cart = $this->cart_api->service()->current();
		if ( 'sms' === $kind ) {
			$contact = Phone::e164( sanitize_text_field( (string) $request->get_param( 'phone' ) ), $this->calling_code( absint( $request->get_param( 'id_country' ) ), $cart ) );
		} elseif ( 'email' === $kind ) {
			$contact = sanitize_email( (string) $request->get_param( 'email' ) );
		} else {
			$contact = '';
		}
		if ( '' === $contact ) {
			return new WP_Error( 'bs_store_consent', 'sms' === $kind ? __( 'Please enter a mobile number we can send text messages to.', 'bs-store' ) : __( 'Please enter a valid email address.', 'bs-store' ), array( 'status' => 400 ) );
		}
		$done = ( new ConsentStore( $this->db ) )->record( $kind, $contact, (bool) rest_sanitize_boolean( $request->get_param( 'granted' ) ), 'checkout', $this->customer_id( $cart ) );
		/**
		 * A visitor answered an opt-in box (BS Abandoned Carts keeps the number on the cart).
		 *
		 * @param string                            $kind    sms or email.
		 * @param string                            $contact E.164 phone or email.
		 * @param \BlazingSun\Store\Model\Cart|null $cart    Cart of the request.
		 */
		do_action( 'bs_store_notify_consent', $kind, $contact, $cart );

		return new WP_REST_Response(
			array(
				'ok'      => $done,
				'contact' => 'sms' === $kind ? Phone::mask( $contact ) : $contact,
			),
			$done ? 200 : 500
		);
	}

	/**
	 * Filter bs_gdpr_services: the push service worker (functional; nothing is stored until the visitor subscribes).
	 *
	 * @param mixed $services Services so far.
	 * @return array<int,array<string,string>>
	 */
	public function gdpr_services( $services ): array {
		$services   = is_array( $services ) ? $services : array();
		$services[] = array(
			'id'          => 'bs_store_push',
			'name'        => __( 'Browser notifications', 'bs-store' ),
			'category'    => 'preferences',
			'cookies'     => '',
			'duration'    => __( 'Until you turn them off', 'bs-store' ),
			'description' => __( 'Only after you click "Remind me about my cart in this browser" and allow notifications in your browser: a service worker shows the shop\'s notifications. The browser\'s subscription address is stored with your cart. Turn it off on the cart page or in the browser\'s site settings.', 'bs-store' ),
		);

		return $services;
	}

	/**
	 * Storefront script on store pages, when push or an SMS channel is on.
	 */
	public function assets(): void {
		if ( ! wp_style_is( 'bs-store-public', 'enqueued' ) ) {
			return;
		}
		$flags = $this->flags();
		if ( ! $flags['push'] && ! $flags['sms'] ) {
			return;
		}
		$path = 'assets/js/notify/notify.js';
		wp_enqueue_script_module( 'bs-store-notify', plugins_url( $path, $this->plugin_file ), array(), (string) filemtime( dirname( $this->plugin_file ) . '/' . $path ) );
	}

	/**
	 * Settings of the storefront script.
	 *
	 * @param array<string,mixed> $data Data so far.
	 * @return array<string,mixed>
	 */
	public function script_data( array $data ): array {
		$flags = $this->flags();

		return $data + array(
			'api'   => esc_url_raw( rest_url( CartController::API_NAMESPACE . '/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'push'  => $flags['push'],
			'sms'   => $flags['sms'],
			'key'   => $flags['push'] ? (string) $this->config->get( 'BS_NOTIFY_WEBPUSH_PUBLIC_KEY', '' ) : '',
			'sw'    => add_query_arg( self::SW_ARG, '1', home_url( '/' ) ),
			'i18n'  => array(
				'push'       => __( 'Remind me about my cart in this browser', 'bs-store' ),
				'pushOn'     => __( 'Browser reminders are on.', 'bs-store' ),
				'pushOff'    => __( 'Turn off', 'bs-store' ),
				'pushDenied' => __( 'Notifications are blocked for this site in your browser settings.', 'bs-store' ),
				'sms'        => __( 'Send me text messages (SMS) about my cart and my orders on this mobile number. You can stop them at any time.', 'bs-store' ),
				'smsSaved'   => __( 'Saved.', 'bs-store' ),
				'failed'     => __( 'That did not work. Please try again.', 'bs-store' ),
			),
		);
	}

	/**
	 * Whether Web Push and an SMS channel are on.
	 *
	 * @return array{push:bool,sms:bool}
	 */
	private function flags(): array {
		$kinds = array_map( static fn( ChannelInterface $c ): string => $c->id() . ':' . $c->kind(), NotificationFactory::registry( $this->config )->enabled() );

		return array(
			'push' => in_array( 'webpush:push', $kinds, true ),
			'sms'  => array() !== preg_grep( '/:sms$/', $kinds ),
		);
	}

	/**
	 * Prints the service worker and stops.
	 */
	private function serve_worker(): void {
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=UTF-8' );
		header( 'Service-Worker-Allowed: /' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( dirname( $this->plugin_file ) . '/assets/js/notify/sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- a file of this plugin, printed as is.
		exit;
	}

	/**
	 * Unsubscribe page: a confirm button (GET), the change (POST, also RFC 8058 one-click from mail programs).
	 *
	 * @param string $token Signed token.
	 * @param bool   $post  Whether the button was pressed.
	 */
	private function unsubscribe_page( string $token, bool $post ): void {
		$parts = Token::verify( $token, time(), NotificationFactory::secret() );
		if ( null === $parts || 2 !== count( $parts ) || ! in_array( $parts[0], array( 'email', 'sms', 'push' ), true ) ) {
			wp_die( esc_html__( 'This unsubscribe link is not valid. Please use the newest message you received.', 'bs-store' ), esc_html__( 'Unsubscribe', 'bs-store' ), array( 'response' => 400 ) );
		}
		$labels = array(
			'email' => __( 'emails', 'bs-store' ),
			'sms'   => __( 'text messages', 'bs-store' ),
			'push'  => __( 'browser notifications', 'bs-store' ),
		);
		if ( $post ) {
			$this->apply_unsubscribe( $parts[0], $parts[1] );
			/* translators: %s: emails, text messages or browser notifications. */
			wp_die( esc_html( sprintf( __( 'Done. You will not receive these %s from us any more.', 'bs-store' ), $labels[ $parts[0] ] ) ), esc_html__( 'Unsubscribed', 'bs-store' ), array( 'response' => 200 ) );
		}
		$form = '<p>' . esc_html(
			/* translators: 1: emails, text messages or browser notifications, 2: masked address. */
			sprintf( __( 'Stop %1$s about carts and offers to %2$s?', 'bs-store' ), $labels[ $parts[0] ], self::masked( $parts[0], $parts[1] ) )
		) . '</p><form method="post" action="' . esc_url( NotificationFactory::unsubscribe_url( $parts[0], $parts[1] ) ) . '"><button type="submit" class="button">' . esc_html__( 'Unsubscribe', 'bs-store' ) . '</button></form>';
		wp_die( $form, esc_html__( 'Unsubscribe', 'bs-store' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped above.
	}

	/**
	 * Records the "no".
	 *
	 * @param string $kind    email, sms or push.
	 * @param string $contact Contact (push: customer:<id> or cart:<id>).
	 */
	private function apply_unsubscribe( string $kind, string $contact ): void {
		if ( 'push' === $kind ) {
			list( $type, $id ) = array_pad( explode( ':', $contact, 2 ), 2, '0' );
			( new PushSubscriptions( $this->db ) )->remove_all( 'customer' === $type ? (int) $id : 0, 'cart' === $type ? (int) $id : 0 );
			return;
		}
		( new ConsentStore( $this->db ) )->record( $kind, $contact, false, 'link' );
		/**
		 * Someone unsubscribed through a message link.
		 *
		 * @param string $kind    email or sms.
		 * @param string $contact Email or E.164 phone.
		 */
		do_action( 'bs_store_notify_unsubscribed', $kind, $contact );
	}

	/**
	 * Masked contact for the confirm page.
	 *
	 * @param string $kind    Kind.
	 * @param string $contact Contact.
	 */
	private static function masked( string $kind, string $contact ): string {
		return match ( $kind ) {
			'email' => \BlazingSun\Store\Notify\Recipient::mask_email( $contact ),
			'sms'   => Phone::mask( $contact ),
			default => __( 'this browser', 'bs-store' ),
		};
	}

	/**
	 * Customer of the request: the signed-in user's, else the cart's (a guest after the guest step).
	 *
	 * @param \BlazingSun\Store\Model\Cart|null $cart Cart.
	 */
	private function customer_id( $cart ): int {
		$user = get_current_user_id();
		if ( $user > 0 ) {
			$customer = Customer::find_by_user( $user );
			if ( null !== $customer ) {
				return $customer->id();
			}
		}

		return null === $cart ? 0 : (int) $cart->get( 'id_customer' );
	}

	/**
	 * Calling code of the country typed in the form, else of the cart's delivery address, else of the shop's country.
	 *
	 * @param int                               $id_country Country from the form (0 = none).
	 * @param \BlazingSun\Store\Model\Cart|null $cart       Cart.
	 */
	private function calling_code( int $id_country, $cart ): int {
		if ( $id_country <= 0 && null !== $cart ) {
			$address    = Address::find( (int) $cart->get( 'id_address_delivery' ) );
			$id_country = null === $address ? 0 : (int) $address->get( 'id_country' );
		}
		$country = Country::find( $id_country > 0 ? $id_country : (int) $this->config->get( 'BS_COUNTRY_DEFAULT', '0' ) );

		return null === $country ? 0 : (int) $country->get( 'call_prefix' );
	}
}
