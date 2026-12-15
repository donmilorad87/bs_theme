<?php
/**
 * Marketplace → Payouts: what the site owes each seller, and payouts recorded by hand (no money is sent from here).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Payout;
use BlazingSun\StoreMarketplace\Model\Seller;

/**
 * The payout form posts to admin-post.php (capability + nonce).
 */
final class PayoutsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-mp-payouts';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file BS Store's main file.
	 */
	public function __construct( Configuration $config, string $plugin_file ) {
		unset( $config, $plugin_file );
	}

	/**
	 * Hooks the form handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_mp_payout', array( $this, 'handle_payout' ) );
	}

	/**
	 * Prints the balances, the form and the history.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only preselects a seller.
		$chosen   = isset( $_GET['seller'] ) ? absint( wp_unslash( $_GET['seller'] ) ) : 0;
		$sellers  = Marketplace::get()->sellers;
		$balances = array();
		foreach ( Seller::paginate( array( 'per_page' => 1000 ) )['rows'] as $seller ) {
			$balance = $sellers->balance( $seller );
			if ( 0.0 === $balance['earned'] && 0.0 === $balance['paid'] ) {
				continue;
			}
			$balances[] = array(
				'seller'  => $seller,
				'money'   => array_map( array( $sellers, 'money' ), $balance ),
				'details' => (string) $seller->get( 'payout_method' ) . ': ' . (string) $seller->get( 'payout_details' ),
			);
		}
		$history          = Payout::paginate(
			array(
				'orderby'  => 'id_payout',
				'order'    => 'DESC',
				'per_page' => 100,
			)
		);
		$bs_store_mp_view = array(
			'balances' => $balances,
			'history'  => $history['rows'],
			'names'    => Seller::names(),
			'chosen'   => $chosen,
			'money'    => array( $sellers, 'money' ),
			'notice'   => OrderAdmin::notice(),
			'flash'    => OrderAdmin::take_flash(),
			'sellers'  => static fn( int $id ): string => OrderAdmin::url( SellersPage::SLUG, array( 'id' => $id ) ),
		);
		require dirname( __DIR__, 3 ) . '/templates/admin/payouts.php';
	}

	/**
	 * Records a payout.
	 */
	public function handle_payout(): void {
		OrderAdmin::guard( 'bs_store_mp_payout' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked on the line above.
		$id    = isset( $_POST['id_seller'] ) ? absint( wp_unslash( $_POST['id_seller'] ) ) : 0;
		$typed = array();
		foreach ( array( 'amount', 'date', 'reference', 'note' ) as $field ) {
			$typed[ $field ] = isset( $_POST[ $field ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) ) : '';
		}
		// phpcs:enable
		$seller = Seller::find( $id );
		$back   = OrderAdmin::url( self::SLUG, array( 'seller' => $id ) );
		$error  = null === $seller ? __( 'Choose a seller.', 'bs-store-marketplace' ) : Marketplace::get()->sellers->record_payout( $seller, $typed, get_current_user_id() );
		if ( '' !== $error ) {
			OrderAdmin::flash( $error );
			OrderAdmin::redirect( $back, 'failed' );
		}
		OrderAdmin::redirect( $back, 'saved' );
	}
}
