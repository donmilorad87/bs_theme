<?php
/**
 * Orders → Credit Slips: the list of credit slips and their PDFs.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\PdfController;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Pdf\CreditSlipPdf;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;

/**
 * Credit slips page; slips are made on the order page (refunds).
 */
final class CreditSlipsPage implements CustomScreenInterface {

	public const SLUG      = 'bs-store-credit-slips';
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
	 * No handlers of its own.
	 */
	public function register(): void {}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging only.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$page   = OrderSlip::paginate(
			array(
				'orderby'  => 'id_order_slip',
				'order'    => 'DESC',
				'per_page' => self::PER_PAGE,
				'paged'    => $paged,
			)
		);
		$prefix = (string) $this->config->get( 'BS_CREDIT_SLIP_PREFIX', '#CS' );
		$slips  = array();
		foreach ( $page['rows'] as $slip ) {
			$order    = Order::find( (int) $slip->get( 'id_order' ) );
			$customer = Customer::find( (int) $slip->get( 'id_customer' ) );
			$slips[]  = array(
				'number'    => CreditSlipPdf::number( $prefix, $slip->id() ),
				'reference' => null === $order ? '' : (string) $order->get( 'reference' ),
				'order_url' => OrderAdmin::order_url( (int) $slip->get( 'id_order' ) ),
				'customer'  => null === $customer ? '' : trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
				'amount'    => null === $order ? '' : OrderPresenter::money( (float) $slip->get( 'amount' ) + (float) $slip->get( 'shipping_cost_amount' ), (int) $order->get( 'id_currency' ) ),
				'date'      => (string) $slip->get( 'date_add' ),
				'pdf'       => PdfController::url( 'order_slip', (int) $slip->get( 'id_order' ), $slip->id() ),
			);
		}
		$bs_store = array(
			'slug'    => self::SLUG,
			'title'   => __( 'Credit Slips', 'bs-store' ),
			'intro'   => __( 'A credit slip is made when you refund products or shipping on an order. Download the slips of a period as one PDF, or one slip from the list.', 'bs-store' ),
			'action'  => 'bs_store_order_slips_pdf',
			'states'  => array(),
			'slips'   => $slips,
			'paged'   => $paged,
			'pages'   => (int) ceil( $page['total'] / self::PER_PAGE ),
			'enabled' => true,
			'notice'  => InvoicesPage::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/documents.php';
	}
}
