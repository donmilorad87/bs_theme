<?php
/**
 * Orders → Delivery Slips: delivery slip PDFs of a period.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Service\Configuration;

/**
 * Delivery slips page; the download handler is PdfController's.
 */
final class DeliverySlipsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-delivery-slips';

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
		$bs_store = array(
			'slug'    => self::SLUG,
			'title'   => __( 'Delivery Slips', 'bs-store' ),
			'intro'   => __( 'Download the delivery slips made in a period as one PDF. An order gets its delivery slip when it reaches a status that shows it.', 'bs-store' ),
			'action'  => 'bs_store_delivery_slips_pdf',
			'states'  => array(),
			'slips'   => null,
			'enabled' => true,
			'notice'  => InvoicesPage::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/documents.php';
	}
}
