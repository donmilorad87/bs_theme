<?php
/**
 * Marketplace → Exchanges: every exchange between sellers, one exchange with its history, and the shop's actions
 * (cancel with a reason, mark completed).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\StoreMarketplace\Admin\Pages\SellersPage;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\Balance;
use BlazingSun\StoreMarketplace\Service\Log;
use RuntimeException;

/**
 * Forms post to admin-post.php; each handler checks the store capability and its nonce (OrderAdmin::guard()).
 * Cancelling a paid exchange gives the payment order the Refunded status (an unpaid order: Cancelled); the money
 * itself goes back the way the shop returns payments of that method (by hand for a bank wire).
 */
final class ExchangesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-mp-exchanges';

	/**
	 * Store settings.
	 *
	 * @var Configuration
	 */
	private Configuration $config;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file BS Store's main file.
	 */
	public function __construct( Configuration $config, string $plugin_file ) {
		unset( $plugin_file );
		$this->config = $config;
	}

	/**
	 * Hooks the form handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_mp_exchange_admin', array( $this, 'handle' ) );
	}

	/**
	 * Prints the list, or one exchange.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only choose what is shown.
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$state  = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		$seller = isset( $_GET['seller'] ) ? absint( wp_unslash( $_GET['seller'] ) ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		Exchanges::get()->service->expire_due( current_time( 'mysql' ) );
		$exchange = $id > 0 ? Exchange::find( $id ) : null;
		if ( null !== $exchange ) {
			$this->render_one( $exchange );
			return;
		}
		$state            = isset( ExchangeView::states()[ $state ] ) ? $state : '';
		$page             = $this->rows( $state, $seller, $paged );
		$bs_store_mp_view = array(
			'rows'    => $page['rows'],
			'total'   => $page['total'],
			'paged'   => $paged,
			'state'   => $state,
			'seller'  => $seller,
			'states'  => ExchangeView::states(),
			'sellers' => Seller::names(),
			'url'     => static fn( array $args = array() ): string => OrderAdmin::url( self::SLUG, $args ),
			'notice'  => OrderAdmin::notice( self::notices() ),
		);
		require dirname( __DIR__, 2 ) . '/templates/admin/exchanges.php';
	}

	/**
	 * One page of exchanges, filtered by state and seller (either side).
	 *
	 * @param string $state  State ('' = all).
	 * @param int    $seller Seller (0 = all).
	 * @param int    $paged  Page.
	 * @return array{rows:Exchange[],total:int}
	 */
	private function rows( string $state, int $seller, int $paged ): array {
		global $wpdb;
		$where  = '1 = 1';
		$params = array( Exchange::table() );
		if ( '' !== $state ) {
			$where   .= ' AND state = %s';
			$params[] = $state;
		}
		if ( $seller > 0 ) {
			$where   .= ' AND (id_seller_a = %d OR id_seller_b = %d)';
			$params[] = $seller;
			$params[] = $seller;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table; $where holds only placeholders and fixed text, $params their values.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", ...$params ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id_exchange DESC LIMIT 50 OFFSET %d", ...array( ...$params, ( $paged - 1 ) * 50 ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => array_map( static fn( array $row ): Exchange => new Exchange( $row ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Prints one exchange.
	 *
	 * @param Exchange $exchange Exchange.
	 */
	private function render_one( Exchange $exchange ): void {
		$prices = Exchanges::get()->prices;
		$sides  = array();
		foreach ( array( ExchangeRules::A, ExchangeRules::B ) as $side ) {
			$sides[ $side ] = array(
				'shop'     => ExchangeView::shop_name( (int) $exchange->of( 'id_seller', $side ) ),
				'seller'   => OrderAdmin::url( SellersPage::SLUG, array( 'id' => (int) $exchange->of( 'id_seller', $side ) ) ),
				'item'     => ExchangeCatalog::item( $prices, (int) $exchange->of( 'id_product', $side ), (int) $exchange->of( 'id_product_attribute', $side ) ),
				'address'  => OrderPresenter::address_lines( Address::find( (int) $exchange->of( 'id_address', $side ) ) ),
				'shipped'  => (string) $exchange->of( 'date_shipped', $side ),
				'tracking' => (string) $exchange->of( 'tracking', $side ),
				'received' => (string) $exchange->of( 'date_received', $side ),
			);
		}
		$bs_store_mp_view = array(
			'exchange' => $exchange,
			'sides'    => $sides,
			'state'    => ExchangeView::states()[ (string) $exchange->get( 'state' ) ] ?? '',
			'offer'    => ExchangeView::history( $exchange, '' ),
			'money'    => static fn( string $column ): string => ExchangeCatalog::money( (float) $exchange->get( $column ), (int) $exchange->get( 'id_currency' ) ),
			'payer'    => ExchangeRules::needs_payment( (string) $exchange->get( 'payer' ), (float) $exchange->get( 'amount' ) ) ? ExchangeView::shop_name( (int) $exchange->of( 'id_seller', (string) $exchange->get( 'payer' ) ) ) : '',
			'order'    => (int) $exchange->get( 'id_order' ) > 0 ? OrderAdmin::order_url( (int) $exchange->get( 'id_order' ) ) : '',
			'cancel'   => ExchangeRules::admin_may( (string) $exchange->get( 'state' ), 'cancel' ),
			'complete' => ExchangeRules::admin_may( (string) $exchange->get( 'state' ), 'complete' ),
			'back'     => OrderAdmin::url( self::SLUG ),
			'notice'   => OrderAdmin::notice( self::notices() ),
		);
		require dirname( __DIR__, 2 ) . '/templates/admin/exchange.php';
	}

	/**
	 * Cancel (with a reason) or mark completed.
	 */
	public function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by OrderAdmin::guard() with the exchange id in the action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( 'bs_store_mp_exchange_' . $id );
		$action = isset( $_POST['exchange_action'] ) ? sanitize_key( wp_unslash( $_POST['exchange_action'] ) ) : '';
		$reason = isset( $_POST['reason'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ), 0, 1000 ) : '';
		// phpcs:enable
		$back     = OrderAdmin::url( self::SLUG, array( 'id' => $id ) );
		$exchange = Exchange::find( $id );
		if ( null === $exchange || ! in_array( $action, array( 'cancel', 'complete' ), true ) ) {
			OrderAdmin::redirect( $back, 'refused' );
		}
		$module = Exchanges::get();
		$error  = $module->service->admin( $id, $action, $reason, get_current_user_id(), $module->payment->detail_of( (int) $exchange->get( 'id_order' ) ) );
		if ( '' !== $error ) {
			OrderAdmin::redirect( $back, 'refused' );
		}
		OrderAdmin::redirect( $back, 'cancel' === $action && ! $this->undo_payment( $exchange ) ? 'refund_failed' : 'saved' );
	}

	/**
	 * A cancelled exchange's payment order: Refunded when it was paid, Cancelled when not; true when there is none.
	 *
	 * @param Exchange $exchange Exchange as it was before the cancel.
	 */
	private function undo_payment( Exchange $exchange ): bool {
		$order = Order::find( (int) $exchange->get( 'id_order' ) );
		if ( null === $order ) {
			return true;
		}
		$paid  = Balance::is_date( (string) $exchange->get( 'date_paid' ) );
		$state = (int) $this->config->get( $paid ? 'BS_OS_REFUND' : 'BS_OS_CANCELED', $paid ? '6' : '5' );
		if ( (int) $order->get( 'current_state' ) === $state ) {
			return true;
		}
		try {
			Exchanges::get()->payment->orders()->states->change( $order, $state, get_current_user_id() );
		} catch ( RuntimeException $e ) {
			Log::write( 'Exchange ' . $exchange->id() . ' was cancelled but order ' . $order->id() . ' kept its status: ' . $e->getMessage() );
			return false;
		}

		return true;
	}

	/**
	 * Notices of this page.
	 *
	 * @return array<string,array{type:string,text:string}>
	 */
	private static function notices(): array {
		return array(
			'refused'       => array(
				'type' => 'error',
				'text' => __( 'This is not possible in the current state of the exchange.', 'bs-store-marketplace' ),
			),
			'refund_failed' => array(
				'type' => 'error',
				'text' => __( 'The exchange was cancelled, but the status of its payment order could not be changed. Change it on the order page.', 'bs-store-marketplace' ),
			),
		);
	}
}
