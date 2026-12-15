<?php
/**
 * Exchanges in WordPress and the store: the order hooks, the payment-method filter, the expiry cron, the "Offer an
 * exchange" link on product pages, the dashboard forms (admin-post.php) and the dashboard pages' data.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreMarketplace\Controller\SellerFormsController;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\SellerAccess;

/**
 * Every form: signed in, nonce, the user's own seller, the exchange only through ExchangeService::find_for() (an
 * exchange of others answers 404, like a missing one). Offers and answers need an open shop; the steps after
 * acceptance (address, payment, sending, receipt) only need to be a party, so a suspended seller can finish.
 */
final class ExchangeController {

	/** Cron hook of the expiry. */
	public const CRON = 'bs_store_mp_exchange_expire';

	/** Forms of the dashboard. */
	private const FORMS = array( 'propose', 'answer', 'address', 'pay', 'ship', 'receive' );

	/**
	 * Constructor.
	 *
	 * @param Exchanges     $exchanges Exchange services.
	 * @param Configuration $config    Store settings.
	 */
	public function __construct(
		private readonly Exchanges $exchanges,
		private readonly Configuration $config
	) {}

	/**
	 * Hooks into WordPress and BS Store.
	 */
	public function register(): void {
		add_action( 'bs_store_order_state_changed', array( $this, 'order_state' ), 20, 3 );
		add_filter( 'bs_store_payment_methods', array( $this->exchanges->payment, 'filter_methods' ), 10, 2 );
		add_action( 'bs_store_product_buy', array( $this, 'offer_link' ), 6 );
		add_action( self::CRON, array( $this, 'expire' ) );
		foreach ( self::FORMS as $form ) {
			add_action( 'admin_post_bs_store_mp_exchange_' . $form, array( $this, 'handle_' . $form ) );
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * Action bs_store_order_state_changed: the order of an exchange cart links, pays, or ends the exchange.
	 * Paid status → paid; payment error → the payer may start again; cancelled / refunded → the exchange is cancelled
	 * and the products are given back; any other status (awaiting bank wire) → the order is linked and waits.
	 *
	 * @param mixed $order Order.
	 * @param mixed $old   Previous status.
	 * @param mixed $state New status.
	 */
	public function order_state( $order, $old, $state ): void {
		unset( $old );
		if ( ! $order instanceof Order || ! $state instanceof OrderState ) {
			return;
		}
		$exchange = Exchange::for_cart( (int) $order->get( 'id_cart' ) );
		if ( null === $exchange ) {
			return;
		}
		$service = $this->exchanges->service;
		if ( 1 === (int) $state->get( 'paid' ) ) {
			$service->paid( $exchange->id(), $order->id() );
		} elseif ( $state->id() === (int) $this->config->get( 'BS_OS_ERROR', '7' ) ) {
			$service->link_order( $exchange->id(), 0 );
		} elseif ( in_array( $state->id(), array( (int) $this->config->get( 'BS_OS_CANCELED', '5' ), (int) $this->config->get( 'BS_OS_REFUND', '6' ) ), true ) ) {
			$service->order_cancelled( $exchange->id() );
		} else {
			$service->link_order( $exchange->id(), $order->id() );
		}
	}

	/**
	 * Cron: exchanges whose time ran out.
	 */
	public function expire(): void {
		$this->exchanges->service->expire_due( current_time( 'mysql' ) );
	}

	/**
	 * Action bs_store_product_buy: "Offer an exchange" under the buy form of a product open to exchange. The same for
	 * every visitor (the page may come from the static cache); the offer page checks who asks.
	 *
	 * @param mixed $args Product view.
	 */
	public function offer_link( $args ): void {
		$id = is_array( $args ) ? (int) ( $args['id'] ?? 0 ) : 0;
		if ( $this->exchanges->service->enabled() && null !== ExchangeCatalog::open_product( $id ) ) {
			bs_store_template_part( 'marketplace-exchange-button', array( 'url' => add_query_arg( 'product', $id, bs_store_links()->page( 'seller/exchanges/new' ) ) ) );
		}
	}

	/**
	 * Offer form.
	 */
	public function handle_propose(): void {
		$input  = SellerFormsController::guard();
		$seller = $this->seller( true );
		if ( isset( $input['my_choice'] ) ) {
			// The form sends "<product>:<variant>" in one select.
			$choice                        = array_map( 'absint', explode( ':', (string) $input['my_choice'] . ':0' ) );
			$input['my_product']           = $choice[0];
			$input['my_product_attribute'] = $choice[1];
		}
		$result = $this->exchanges->service->propose( $seller, $input, get_current_user_id() );
		if ( array() !== $result['errors'] ) {
			SellerFormsController::finish( '', $result['errors'], $input, add_query_arg( 'product', absint( $input['id_product'] ?? 0 ), bs_store_links()->page( 'seller/exchanges/new' ) ) );
		}
		SellerFormsController::finish( 'offered', array(), array(), ExchangeView::url( $result['id'] ) );
	}

	/**
	 * Accept, refuse, counter or withdraw.
	 */
	public function handle_answer(): void {
		$input = SellerFormsController::guard();
		$found = $this->exchange( $input, true );
		$move  = sanitize_key( (string) ( $input['exchange_action'] ?? '' ) );
		$error = in_array( $move, array( 'accept', 'reject', 'counter', 'withdraw' ), true )
			? $this->exchanges->service->answer( $found[0]->id(), $found[1], $move, $input, get_current_user_id() )
			: __( 'This is not possible in the current state of the exchange.', 'bs-store-marketplace' );
		$this->back( $found[0], $error, 'counter' === $move ? 'amount' : 'form', $input );
	}

	/**
	 * Delivery address (the confirmation when no payment is due).
	 */
	public function handle_address(): void {
		$input = SellerFormsController::guard();
		$found = $this->exchange( $input, false );
		$error = $this->exchanges->checkout->confirm( $found[0], $found[1], absint( $input['id_address'] ?? 0 ), get_current_user_id() );
		$this->back( $found[0], $error, 'id_address', $input, true );
	}

	/**
	 * The payer pays the difference.
	 */
	public function handle_pay(): void {
		$input  = SellerFormsController::guard();
		$found  = $this->exchange( $input, false );
		$paid   = $this->exchanges->checkout->pay( $found[0], $found[1], $this->seller( false ), sanitize_key( (string) ( $input['payment_method'] ?? '' ) ), absint( $input['id_address'] ?? 0 ), get_current_user_id() );
		$result = $paid['result'];
		if ( null === $result ) {
			SellerFormsController::finish( '', $paid['errors'], $input, add_query_arg( 'id', $found[0]->id(), bs_store_links()->page( 'seller/exchange/checkout' ) ) );
		}
		if ( PaymentResult::REDIRECT === $result->type ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the gateway address comes from the payment method, never from the request.
			wp_redirect( esc_url_raw( $result->url ), 303 );
			exit;
		}
		$order = $result->order;
		wp_safe_redirect( null === $order ? ExchangeView::url( $found[0]->id() ) : bs_store_links()->order_confirmation( $order->id(), (string) $order->get( 'secure_key' ) ), 303 );
		exit;
	}

	/**
	 * Mark one's item sent.
	 */
	public function handle_ship(): void {
		$input = SellerFormsController::guard();
		$found = $this->exchange( $input, false );
		$error = $this->exchanges->service->ship( $found[0]->id(), $found[1], (string) ( $input['tracking'] ?? '' ), get_current_user_id() );
		$this->back( $found[0], $error, 'tracking', $input );
	}

	/**
	 * Confirm the other's item arrived.
	 */
	public function handle_receive(): void {
		$input = SellerFormsController::guard();
		$found = $this->exchange( $input, false );
		$error = $this->exchanges->service->receive( $found[0]->id(), $found[1], get_current_user_id(), $this->exchanges->payment->detail_of( (int) $found[0]->get( 'id_order' ) ) );
		$this->back( $found[0], $error, 'form', $input );
	}

	/**
	 * Data of the exchange dashboard pages (SellerPagesController asks for it).
	 *
	 * @param string $section exchanges | exchange | exchange-offer | exchange-checkout.
	 * @param Seller $seller  Signed-in seller.
	 * @param int    $id      Exchange id from the address.
	 * @return array<string,mixed>
	 */
	public function page( string $section, Seller $seller, int $id ): array {
		$service = $this->exchanges->service;
		$base    = array(
			'enabled'  => $service->enabled(),
			'may_sell' => SellerAccess::may_sell( $seller ),
			'states'   => ExchangeView::states(),
		);
		if ( 'exchanges' === $section ) {
			$service->expire_due( current_time( 'mysql' ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the list shown.
			$list = isset( $_GET['list'] ) ? sanitize_key( wp_unslash( $_GET['list'] ) ) : '';
			return $base + array(
				'lists' => $this->lists( $seller ),
				'list'  => in_array( $list, array( 'incoming', 'outgoing', 'active', 'history' ), true ) ? $list : 'incoming',
			);
		}
		if ( 'exchange-offer' === $section ) {
			return $base + $this->offer_data( $seller );
		}
		$found = ExchangeService::find_for( $seller, $id );
		if ( null === $found ) {
			status_header( 404 );
			return $base + array( 'not_found' => true );
		}

		return $base + array(
			'exchange' => 'exchange-checkout' === $section
				? $this->exchanges->checkout->data( $found[0], $found[1], $seller, $this->exchanges->prices )
				: ExchangeView::detail( $found[0], $found[1], $this->exchanges->prices ),
		);
	}

	/**
	 * The four dashboard lists.
	 *
	 * @param Seller $seller Seller.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public function lists( Seller $seller ): array {
		$out = array();
		foreach ( array( 'incoming', 'outgoing', 'active', 'history' ) as $list ) {
			$out[ $list ] = array_map( fn( array $found ): array => ExchangeView::summary( $found[0], $found[1], $this->exchanges->prices ), $this->exchanges->service->list( $seller, $list ) );
		}

		return $out;
	}

	/**
	 * The offer form: the product asked for and the seller's own products.
	 *
	 * @param Seller $seller Seller.
	 * @return array<string,mixed>
	 */
	private function offer_data( Seller $seller ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a product to show; checked below.
		$id     = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0;
		$theirs = ExchangeCatalog::open_product( $id );
		if ( null === $theirs || $theirs['id_seller'] === $seller->id() ) {
			status_header( 404 );
			return array( 'not_found' => true );
		}

		return array(
			'theirs'         => ExchangeCatalog::item( $this->exchanges->prices, $id, 0 ),
			'their_shop'     => ExchangeView::shop_name( $theirs['id_seller'] ),
			'their_variants' => ExchangeCatalog::variants( $id ),
			'choices'        => ExchangeCatalog::choices( $seller ),
			'choice_prices'  => $this->choice_prices( $seller ),
			'id_product'     => $id,
		);
	}

	/**
	 * Current prices of the seller's own products, for the hint next to the list.
	 *
	 * @param Seller $seller Seller.
	 * @return array<int,string>
	 */
	private function choice_prices( Seller $seller ): array {
		$out = array();
		foreach ( array_keys( ExchangeCatalog::choices( $seller ) ) as $id ) {
			$out[ $id ] = ExchangeCatalog::item( $this->exchanges->prices, $id, 0 )['price_formatted'];
		}

		return $out;
	}

	/**
	 * The signed-in user's seller; 403 when there is none, or when $selling and the shop is not open.
	 *
	 * @param bool $selling Whether an open shop is needed.
	 */
	private function seller( bool $selling ): Seller {
		$seller = Seller::for_user( get_current_user_id() );
		if ( null === $seller || ( $selling && ! SellerAccess::may_sell( $seller ) ) ) {
			wp_die( esc_html__( 'Your shop cannot do this now.', 'bs-store-marketplace' ), '', array( 'response' => 403 ) );
		}

		return $seller;
	}

	/**
	 * The posted exchange with the user's side; 404 when the user is not a party.
	 *
	 * @param array<string,mixed> $input   Posted form.
	 * @param bool                $selling Whether an open shop is needed.
	 * @return array{0:Exchange,1:string}
	 */
	private function exchange( array $input, bool $selling ): array {
		$found = ExchangeService::find_for( $this->seller( $selling ), absint( $input['id'] ?? 0 ) );
		if ( null === $found ) {
			SellerFormsController::deny();
		}

		return $found;
	}

	/**
	 * Back to the exchange page (or its checkout) with "done" or the error under a field.
	 *
	 * @param Exchange            $exchange Exchange.
	 * @param string              $error    '' when done.
	 * @param string              $field    Field the error belongs to.
	 * @param array<string,mixed> $input    Posted form.
	 * @param bool                $checkout Back to the checkout page.
	 */
	private function back( Exchange $exchange, string $error, string $field, array $input, bool $checkout = false ): never {
		$url = $checkout ? add_query_arg( 'id', $exchange->id(), bs_store_links()->page( 'seller/exchange/checkout' ) ) : ExchangeView::url( $exchange->id() );
		SellerFormsController::finish( '' === $error ? 'done' : '', '' === $error ? array() : array( $field => $error ), $input, $url );
	}
}
