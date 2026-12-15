<?php
/**
 * Outstanding: invoices of business customers that are not fully paid, against what each customer may owe.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderMath;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\OutstandingInvoices;

/**
 * Read-only page; shown only while business customers (BS_B2B_ENABLE) are on.
 */
final class OutstandingPage implements CustomScreenInterface {

	public const SLUG      = 'bs-store-outstanding';
	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Nothing to save on this page.
	 */
	public function register(): void {}

	/**
	 * Prints the list.
	 */
	public function render(): void {
		global $wpdb;
		$enabled  = '1' === $this->config->get( 'BS_B2B_ENABLE', '0' );
		$bs_store = array(
			'enabled'     => $enabled,
			'preferences' => OrderAdmin::url( 'bs-store-customer-preferences' ),
			'rows'        => array(),
			'pages'       => 0,
			'paged'       => 1,
		);
		if ( $enabled ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging only.
			$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
			$service = new OutstandingInvoices( $wpdb );
			$page    = $service->page( self::PER_PAGE, $paged );
			$owed    = $service->owed_by( array_column( $page['rows'], 'id_customer' ), 6 );
			$prefix  = (string) $this->config->get( 'BS_INVOICE_PREFIX', '' );
			$default = (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' );
			foreach ( $page['rows'] as $row ) {
				$currency           = (int) $row['id_currency'];
				$customer_owed      = $owed[ (int) $row['id_customer'] ] ?? 0.0;
				$bs_store['rows'][] = array(
					'number'       => OrderMath::document_number( $prefix, (int) $row['number'] ),
					'date'         => (string) $row['date_add'],
					'customer'     => trim( $row['firstname'] . ' ' . $row['lastname'] ),
					'customer_url' => CustomerViewPage::url( (int) $row['id_customer'] ),
					'company'      => (string) $row['company'],
					'total'        => OrderPresenter::money( (float) $row['total'], $currency ),
					'paid'         => OrderPresenter::money( (float) $row['paid'], $currency ),
					'owed'         => OrderPresenter::money( $customer_owed, $default ),
					'allowed'      => OrderPresenter::money( (float) $row['outstanding_allow_amount'], $default ),
					'over'         => OutstandingInvoices::over_limit( $customer_owed, (float) $row['outstanding_allow_amount'] ),
					'order_url'    => OrderAdmin::order_url( (int) $row['id_order'] ),
				);
			}
			$bs_store['pages'] = (int) ceil( $page['total'] / self::PER_PAGE );
			$bs_store['paged'] = $paged;
		}
		require dirname( $this->plugin_file ) . '/templates/admin/outstanding.php';
	}
}
