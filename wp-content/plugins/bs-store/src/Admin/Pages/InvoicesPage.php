<?php
/**
 * Orders → Invoices: invoice PDFs by date or by order status; also adds the PDF download handlers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\PdfController;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Service\Configuration;

/**
 * Invoices page.
 */
final class InvoicesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-invoices';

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
	 * The PDF handlers live here so they exist whenever the store screens do (admin-post.php runs admin_init for visitors too).
	 */
	public function register(): void {
		( new PdfController( $this->config, $this->plugin_file ) )->register();
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; counts for the admin.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT o.current_state, COUNT(*) AS total FROM %i i JOIN %i o ON o.id_order = i.id_order WHERE i.number > 0 GROUP BY o.current_state', OrderInvoice::table(), Order::table() ), ARRAY_A );
		$counts = array_column( is_array( $rows ) ? $rows : array(), 'total', 'current_state' );
		$states = array();
		foreach ( OrderState::options() as $id => $name ) {
			$states[ $id ] = array(
				'name'  => $name,
				'count' => (int) ( $counts[ $id ] ?? 0 ),
			);
		}
		$bs_store = array(
			'slug'    => self::SLUG,
			'title'   => __( 'Invoices', 'bs-store' ),
			'intro'   => __( 'Download the invoices made in a period, or the invoices of orders in some statuses, as one PDF.', 'bs-store' ),
			'action'  => 'bs_store_invoices_pdf',
			'states'  => $states,
			'slips'   => null,
			'enabled' => '1' === $this->config->get( 'BS_INVOICE', '1' ),
			'notice'  => self::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/documents.php';
	}

	/**
	 * Notice for the code a redirect left in the address, with the "nothing found" case of the PDF forms.
	 *
	 * @return array{type:string,text:string}|null
	 */
	public static function notice(): ?array {
		return OrderAdmin::notice(
			array(
				'none' => array(
					'type' => 'warning',
					'text' => __( 'No documents match this choice.', 'bs-store' ),
				),
			)
		);
	}
}
