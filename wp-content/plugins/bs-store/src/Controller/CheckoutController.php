<?php
/**
 * Checkout, order confirmation, guest tracking and "My account": the pages, their forms and REST routes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Message;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\AccountPages;
use BlazingSun\Store\Service\AccountService;
use BlazingSun\Store\Service\CartRuleService;
use BlazingSun\Store\Service\CheckoutActions;
use BlazingSun\Store\Service\CheckoutPages;
use BlazingSun\Store\Service\CheckoutService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\StoreEvents;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\Throttle;
use Closure;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;
use wpdb;

/**
 * The pages are store pages (filters bs_store_pages / bs_store_page_view), so they are never page-cached.
 * Every form works twice, with the same code (Service\CheckoutActions): the store script sends it to
 * POST bs-store-front/v1/checkout/<action> or /account/<action> (REST nonce), and without JavaScript it is posted
 * to the page itself (form nonce). A refused plain post shows the page again with the errors; an accepted one
 * redirects (post / redirect / get).
 */
final class CheckoutController {

	/** Pages: path below the store base => route. */
	private const PAGES = array(
		'checkout'                => 'checkout',
		'order-confirmation'      => 'order_confirmation',
		'guest-tracking'          => 'guest_tracking',
		'my-account'              => 'account',
		'my-account/orders'       => 'account_orders',
		'my-account/order'        => 'account_order',
		'my-account/addresses'    => 'account_addresses',
		'my-account/address'      => 'account_address',
		'my-account/identity'     => 'account_identity',
		'my-account/returns'      => 'account_returns',
		'my-account/credit-slips' => 'account_slips',
		'my-account/vouchers'     => 'account_vouchers',
	);

	/** Nonce action and field of the plain (no JavaScript) forms. */
	public const NONCE = 'bs_store_form';

	public const NONCE_FIELD = '_bs_store_nonce';

	/** Guest tracking: tries per visitor address and window (seconds). */
	private const TRACKING_LIMIT = 10;

	private const TRACKING_WINDOW = 900;

	/**
	 * Services of this request, built on first use.
	 *
	 * @var array<string,object>
	 */
	private array $built = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb            $db        WordPress database object.
	 * @param Configuration   $config    Store settings of the current shop.
	 * @param CartController  $cart_api  Cart API: the request's cart service and the nonce check.
	 * @param CartRuleService $rules     Vouchers.
	 * @param CustomerService $customers Customers of WordPress users.
	 * @param Closure         $orders    fn(): OrderServices.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly CartController $cart_api,
		private readonly CartRuleService $rules,
		private readonly CustomerService $customers,
		private readonly Closure $orders
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'bs_store_pages', array( $this, 'pages' ) );
		add_filter( 'bs_store_page_view', array( $this, 'page_view' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'bs_store_payment_return_url', array( $this, 'return_url' ), 10, 2 );
		add_action( 'bs_store_order_created', array( $this, 'copy_note' ) );
		add_action( 'wp_login', array( $this, 'claim_guest' ), 10, 2 );
		add_filter( 'script_module_data_bs-store-public', array( $this, 'script_data' ), 20 );
		( new ProfileController( $this, $this->config ) )->register();
	}

	/**
	 * Filter bs_store_pages: adds the pages.
	 *
	 * @param mixed $pages Pages so far.
	 * @return array<string,string>
	 */
	public function pages( $pages ): array {
		return ( is_array( $pages ) ? $pages : array() ) + self::PAGES;
	}

	/**
	 * Filter bs_store_page_view: handles a posted form, then builds the view of one of these pages.
	 *
	 * @param mixed  $view  View so far.
	 * @param string $route Route.
	 * @return mixed
	 */
	public function page_view( $view, string $route ) {
		if ( ! in_array( $route, self::PAGES, true ) ) {
			return $view;
		}
		$account = str_starts_with( $route, 'account' );
		if ( $account ) {
			$this->redirect_to_profile( $route );
		}
		if ( $account && null === $this->account_customer() ) {
			$this->redirect( $this->login_url( $this->current_url() ) );
		}
		$form  = $this->handle_post( $route );
		$query = $this->request_query();

		return match ( $route ) {
			'checkout'           => StoreEvents::checkout_view( $this->cart_api->service()->current(), array( 'failed' => 'failed' === $query['payment'] ) + $this->checkout_pages()->checkout( $query['step'], $form, $this->theme_links() ) ),
			'order_confirmation' => $this->checkout_pages()->confirmation( $query['id_order'], $query['key'], 'pending' === $query['status'] ),
			'guest_tracking'     => $this->tracking_view(),
			default              => $this->account_pages()->view( $route, $this->account_customer(), $query, $form, $this->theme_links()['profile'] ),
		};
	}

	/**
	 * One account page as a panel of the theme's profile page (ProfileController); handles its form post first.
	 * Null for a visitor without a store account (guest) or an unknown route.
	 *
	 * @param string $route      Account route (AccountPages::SECTIONS).
	 * @param int    $id_order   Order from the profile path.
	 * @param int    $id_address Address from the profile path.
	 * @return array{title:string,html:string}|null
	 */
	public function account_panel( string $route, int $id_order = 0, int $id_address = 0 ): ?array {
		$customer = $this->account_customer();
		if ( null === $customer || ! in_array( $route, AccountPages::SECTIONS, true ) ) {
			return null;
		}
		$form  = $this->handle_post( $route );
		$query = array(
			'id_order'   => $id_order,
			'id_address' => $id_address,
		) + $this->request_query();
		$view  = array( 'embedded' => true ) + $this->account_pages()->view( $route, $customer, $query, $form, '' );
		if ( $view['not_found'] ) {
			status_header( 404 );
		}
		wp_enqueue_style( 'bs-store-public' );
		ob_start();
		bs_store_template_part( 'account-content', $view );

		return array(
			'title' => (string) $view['title'],
			// The store's colours and form styles are scoped to .bs-store.
			'html'  => '<div class="bs-store bs-store-account">' . ob_get_clean() . '</div>',
		);
	}

	/**
	 * Counts of the logged-in customer's orders, addresses, … for the profile tiles; null without a store account.
	 *
	 * @return array<string,int>|null
	 */
	public function account_counts(): ?array {
		$customer = $this->account_customer();

		return null === $customer ? null : $this->account_pages()->counts( $customer->id() );
	}

	/**
	 * Old store account address (emails, bookmarks): 301 to the same section of the theme's profile page, when there
	 * is one. Only reading requests: a form posted here is still handled here.
	 *
	 * @param string $route Account route.
	 */
	private function redirect_to_profile( string $route ): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		if ( '' === StoreLinks::profile_base() || ! in_array( $method, array( 'get', 'head' ), true ) ) {
			return;
		}
		$query = $this->request_query();
		$args  = array_filter(
			array(
				'id_order'        => $query['id_order'],
				'id_address'      => $query['id_address'],
				'back'            => $query['back'],
				'bs_store_notice' => $query['notice'],
			)
		);
		nocache_headers();
		wp_safe_redirect( StoreLinks::current()->my_account( (string) array_search( $route, AccountPages::SECTIONS, true ), $args ), 301 );
		exit;
	}

	/**
	 * Query arguments the pages read.
	 *
	 * @return array{step:string,id_order:int,id_address:int,key:string,status:string,payment:string,back:string,notice:string}
	 */
	private function request_query(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these query arguments only choose what is shown; every id is checked against the customer.
		$query = array(
			'step'       => isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '',
			'id_order'   => isset( $_GET['id_order'] ) ? absint( wp_unslash( $_GET['id_order'] ) ) : 0,
			'id_address' => isset( $_GET['id_address'] ) ? absint( wp_unslash( $_GET['id_address'] ) ) : 0,
			'key'        => isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '',
			'status'     => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'payment'    => isset( $_GET['payment'] ) ? sanitize_key( wp_unslash( $_GET['payment'] ) ) : '',
			'back'       => isset( $_GET['back'] ) ? sanitize_key( wp_unslash( $_GET['back'] ) ) : '',
			'notice'     => isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '',
		);
		// phpcs:enable

		return $query;
	}

	/**
	 * REST routes of the forms.
	 */
	public function routes(): void {
		foreach ( array(
			'checkout' => CheckoutActions::CHECKOUT,
			'account'  => CheckoutActions::ACCOUNT,
		) as $group => $actions ) {
			register_rest_route(
				CartController::API_NAMESPACE,
				'/' . $group . '/(?P<action>' . implode( '|', $actions ) . ')',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_form' ),
					'permission_callback' => 'account' === $group ? array( $this, 'can_use_account' ) : array( $this->cart_api, 'can_change' ),
				)
			);
		}
	}

	/**
	 * Account routes: the REST nonce and a logged-in user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_use_account( WP_REST_Request $request ) {
		$nonce = $this->cart_api->can_change( $request );
		if ( true !== $nonce ) {
			return $nonce;
		}

		return is_user_logged_in() ? true : new \WP_Error( 'bs_store_login', __( 'Please sign in.', 'bs-store' ), array( 'status' => 401 ) );
	}

	/**
	 * POST /checkout/<action> and /account/<action>: {ok, errors: {field: message}, redirect}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rest_form( WP_REST_Request $request ): WP_REST_Response {
		$params   = $request->get_json_params();
		$input    = is_array( $params ) && array() !== $params ? $params : $request->get_body_params();
		$result   = $this->actions()->run( (string) $request['action'], is_array( $input ) ? $input : array() );
		$response = new WP_REST_Response(
			array(
				'ok'       => array() === $result['errors'],
				'errors'   => (object) $result['errors'],
				'redirect' => array() === $result['errors'] ? StoreLinks::in_language_of( $result['redirect'], (string) $request->get_header( 'referer' ), StoreLinks::language_roots() ) : '',
			),
			200
		);
		foreach ( array_filter( wp_get_nocache_headers() ) as $name => $value ) {
			$response->header( $name, (string) $value );
		}

		return $response;
	}

	/**
	 * Filter bs_store_payment_return_url: placed and pending orders go to the confirmation page, failures back to the checkout.
	 *
	 * @param mixed         $url    Address so far.
	 * @param PaymentResult $result Result.
	 */
	public function return_url( $url, PaymentResult $result ): string {
		$links = StoreLinks::current();

		return match ( $result->type ) {
			PaymentResult::PLACED  => null === $result->order ? (string) $url : $links->order_confirmation( $result->order->id(), (string) $result->order->get( 'secure_key' ) ),
			PaymentResult::PENDING => add_query_arg( 'status', 'pending', $links->order_confirmation() ),
			default                => add_query_arg( 'payment', 'failed', $links->checkout_step( 'payment' ) ),
		};
	}

	/**
	 * Action bs_store_order_created: the note the customer wrote at checkout becomes the order's first message.
	 *
	 * @param mixed $order Order.
	 */
	public function copy_note( $order ): void {
		if ( ! $order instanceof Order ) {
			return;
		}
		$note = Message::paginate(
			array(
				'where' => array(
					'id_cart'  => (int) $order->get( 'id_cart' ),
					'id_order' => 0,
				),
			)
		)['rows'][0] ?? null;
		if ( null === $note ) {
			return;
		}
		$note->set( 'id_order', $order->id() );
		if ( ! $note->save() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost note must leave a trace.
			error_log( '[bs-store] The checkout note of order ' . $order->id() . ' could not be linked to the order.' );
		}
		// The order's conversation; a failed notice email is logged by the mailer.
		( $this->order_services() )()->messages->add( $order, (string) $note->get( 'message' ), 0 );
	}

	/**
	 * Action wp_login: a guest who logs in (after choosing a password) becomes a registered customer.
	 *
	 * @param string $login User login.
	 * @param mixed  $user  User.
	 */
	public function claim_guest( string $login, $user ): void {
		$customer = $user instanceof WP_User ? Customer::find_by_user( $user->ID ) : null;
		if ( null !== $customer ) {
			$this->accounts()->claim_guest( $customer );
		}
	}

	/**
	 * Texts of the form script, added to the store script's settings.
	 *
	 * @param array<string,mixed> $data Settings.
	 * @return array<string,mixed>
	 */
	public function script_data( array $data ): array {
		$data['i18n'] = ( is_array( $data['i18n'] ?? null ) ? $data['i18n'] : array() ) + array(
			'formFailed'     => __( 'That did not work. Please check your connection and try again.', 'bs-store' ),
			'formErrors'     => __( 'Please correct the fields marked below.', 'bs-store' ),
			'voucherAdded'   => __( 'The voucher was added.', 'bs-store' ),
			'voucherRemoved' => __( 'The voucher was removed.', 'bs-store' ),
			/* translators: %s: voucher name. */
			'removeVoucher'  => __( 'Remove voucher %s', 'bs-store' ),
		);

		return $data;
	}

	/**
	 * Runs a form posted without JavaScript; redirects when it worked.
	 *
	 * @param string $route Route of the page it was posted to.
	 * @return array<string,mixed> The refused form (CheckoutPages::NO_FORM shape), array() when nothing was posted.
	 */
	private function handle_post( string $route ): array {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only read to find the form; the nonce is checked below before anything runs.
		$action = isset( $_POST['bs_store_action'] ) ? sanitize_key( wp_unslash( $_POST['bs_store_action'] ) ) : '';
		if ( 'post' !== $method || '' === $action || 'track' === $action || 'guest_tracking' === $route ) {
			return array();
		}
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) ) {
			return array(
				'action' => $action,
				'errors' => array( 'form' => __( 'Your session has expired. Please try again.', 'bs-store' ) ),
				'input'  => array(),
			);
		}
		// Each value is sanitised by the action that reads it (CheckoutActions and the services it calls).
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
		$result = in_array( $action, array_merge( CheckoutActions::CHECKOUT, CheckoutActions::ACCOUNT ), true )
			? $this->actions()->run( $action, $input )
			: array(
				'errors'   => array( 'form' => __( 'This form is unknown.', 'bs-store' ) ),
				'redirect' => '',
				'external' => false,
			);
		if ( array() === $result['errors'] ) {
			$this->redirect( '' !== $result['redirect'] ? $result['redirect'] : $this->current_url(), $result['external'] );
		}

		return array(
			'action' => $action,
			'errors' => $result['errors'],
			'input'  => $input,
		);
	}

	/**
	 * Guest tracking page; a visitor's address gets TRACKING_LIMIT tries per window, so references cannot be guessed.
	 *
	 * @return array<string,mixed>
	 */
	private function tracking_view(): array {
		$asked = $this->tracking_input();
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( null === $asked || ( new Throttle( 'tracking', self::TRACKING_LIMIT, self::TRACKING_WINDOW ) )->hit( $ip ) ) {
			return $this->checkout_pages()->tracking( $asked, $this->theme_links()['forgot'] );
		}

		return array(
			'asked' => $asked,
			'error' => __( 'Too many tries. Please wait a quarter of an hour and try again.', 'bs-store' ),
		) + $this->checkout_pages()->tracking( null, $this->theme_links()['forgot'] );
	}

	/**
	 * Reference and email of the guest tracking form, null before it was sent (or with a bad nonce).
	 *
	 * @return array{reference:string,email:string}|null
	 */
	private function tracking_input(): ?array {
		if ( ! isset( $_POST[ self::NONCE_FIELD ], $_POST['reference'], $_POST['email'] ) || false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) ) {
			return null;
		}

		return array(
			'reference' => mb_substr( sanitize_text_field( wp_unslash( $_POST['reference'] ) ), 0, 32 ),
			'email'     => sanitize_email( wp_unslash( $_POST['email'] ) ),
		);
	}

	/**
	 * Customer of the logged-in user (not a guest), null for a visitor.
	 */
	private function account_customer(): ?Customer {
		$checkout = $this->checkout();

		return get_current_user_id() > 0 && ! $checkout->is_guest() ? $checkout->customer() : null;
	}

	/**
	 * Links to the theme's account pages (login, register, forgot password, profile), with WordPress' as fallback.
	 *
	 * @return array{login:string,register:string,forgot:string,profile:string}
	 */
	private function theme_links(): array {
		$back     = StoreLinks::current()->checkout_step( 'address' );
		$register = function_exists( 'bs_get_register_page_url' ) ? (string) bs_get_register_page_url() : '';
		$forgot   = function_exists( 'bs_get_forgot_password_page_url' ) ? (string) bs_get_forgot_password_page_url() : '';
		$profile  = function_exists( 'bs_get_profile_page_url' ) ? (string) bs_get_profile_page_url() : '';

		return array(
			'login'    => $this->login_url( $back ),
			'register' => '' !== $register ? add_query_arg( 'redirect_to', rawurlencode( $back ), $register ) : wp_registration_url(),
			'forgot'   => '' !== $forgot ? $forgot : wp_lostpassword_url( $back ),
			'profile'  => '' !== $profile ? $profile : get_edit_profile_url(),
		);
	}

	/**
	 * The theme's sign-in page (or WordPress') with the address to come back to.
	 *
	 * @param string $back Address after login.
	 */
	private function login_url( string $back ): string {
		$login = function_exists( 'bs_get_auth_page_url' ) ? (string) bs_get_auth_page_url() : '';

		return '' !== $login ? add_query_arg( 'redirect_to', rawurlencode( $back ), $login ) : wp_login_url( $back );
	}

	/**
	 * Address of this request (for coming back after login or a saved form).
	 */
	private function current_url(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

		return home_url( $uri );
	}

	/**
	 * Redirects and stops. A payment gateway is another site, so it is not limited to this site's hosts.
	 *
	 * @param string $url      Address.
	 * @param bool   $external Whether it is a payment gateway address given by a payment method.
	 */
	private function redirect( string $url, bool $external = false ): void {
		nocache_headers();
		if ( $external ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the gateway address comes from the payment method, never from the request.
			wp_redirect( esc_url_raw( $url ), 303 );
		} else {
			wp_safe_redirect( $url, 303 );
		}
		exit;
	}

	/**
	 * Invoice link of an order for its customer, '' for none. The back office's PDF handler is registered only in
	 * wp-admin, so it cannot be detected from a public page: it supplies the link through this filter.
	 *
	 * @param Order $order Order (already checked to be the customer's).
	 */
	private function invoice_url( Order $order ): string {
		/**
		 * Address of the invoice PDF of an order, e.g. admin-post.php?action=bs_store_invoice_pdf&id_order=…&key=…; '' for none.
		 *
		 * @param string $url   Address, '' by default.
		 * @param Order  $order Order of the logged-in customer.
		 */
		// Like the PDF handler: a customer gets the invoice only while the order's status allows invoices.
		$state = OrderState::find( (int) $order->get( 'current_state' ) );
		$url   = (int) $order->get( 'invoice_number' ) > 0 && null !== $state && 1 === (int) $state->get( 'invoice' ) ? PdfController::customer_url( 'invoice', $order ) : '';

		return (string) apply_filters( 'bs_store_invoice_url', $url, $order );
	}

	/**
	 * Checkout service of this request; a logged-in user gets their store customer first, so the cart is theirs.
	 */
	private function checkout(): CheckoutService {
		if ( ! isset( $this->built['checkout'] ) ) {
			$user_id = get_current_user_id();
			if ( $user_id > 0 ) {
				$this->customers->for_user( $user_id );
			}
			$this->built['checkout'] = new CheckoutService(
				$this->config,
				$this->cart_api->service(),
				$this->accounts(),
				static fn( Cart $cart ): array => array_values( array_filter( (array) apply_filters( 'bs_store_cart_discounts', array(), $cart ), 'is_array' ) ),
				$user_id
			);
		}

		return $this->built['checkout'];
	}

	/**
	 * fn(): OrderServices, building them once per request on first call.
	 */
	private function order_services(): Closure {
		return function (): OrderServices {
			$this->built['orders'] ??= ( $this->orders )();

			return $this->built['orders'];
		};
	}

	/**
	 * Customer's rows.
	 */
	private function accounts(): AccountService {
		$this->built['accounts'] ??= new AccountService( $this->db, $this->config );

		return $this->built['accounts'];
	}

	/**
	 * Form runner.
	 */
	private function actions(): CheckoutActions {
		$this->built['actions'] ??= new CheckoutActions( $this->config, StoreLinks::current(), $this->checkout(), $this->accounts(), $this->rules, $this->order_services() );

		return $this->built['actions'];
	}

	/**
	 * Checkout views.
	 */
	private function checkout_pages(): CheckoutPages {
		$this->built['checkout_pages'] ??= new CheckoutPages( $this->config, StoreLinks::current(), $this->checkout(), $this->accounts(), $this->rules, $this->order_services() );

		return $this->built['checkout_pages'];
	}

	/**
	 * Account views.
	 */
	private function account_pages(): AccountPages {
		$this->built['account_pages'] ??= new AccountPages( $this->config, StoreLinks::current(), $this->accounts(), $this->checkout_pages(), $this->rules, $this->order_services(), fn( Order $order ): string => $this->invoice_url( $order ) );

		return $this->built['account_pages'];
	}
}
