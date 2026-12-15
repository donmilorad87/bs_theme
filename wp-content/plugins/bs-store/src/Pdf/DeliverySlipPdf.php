<?php
/**
 * Delivery slip PDF: addresses, order facts and the products to pack, without prices.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderMath;

/**
 * Data for templates/pdf/delivery-slip.php.
 */
final class DeliverySlipPdf {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Template data of the delivery slip of an invoice.
	 *
	 * @param OrderInvoice $invoice Invoice with a delivery number.
	 * @param Order        $order   Its order.
	 * @return array<string,mixed>
	 */
	public function data( OrderInvoice $invoice, Order $order ): array {
		$images = '1' === $this->config->get( 'BS_PDF_IMG_DELIVERY', '0' );
		$block  = PdfCommon::order_block( $order );

		return PdfCommon::frame( $this->config, __( 'Delivery slip', 'bs-store' ), self::number( (string) $this->config->get( 'BS_DELIVERY_PREFIX', '#DE' ), (int) $invoice->get( 'delivery_number' ) ), (string) $invoice->get( 'delivery_date' ) ) + $block + array(
			'rows'   => self::product_rows( PdfCommon::details( $order, $images ) ),
			'images' => $images,
		);
	}

	/**
	 * Printed delivery slip number.
	 *
	 * @param string $prefix Prefix.
	 * @param int    $number Number.
	 */
	public static function number( string $prefix, int $number ): string {
		return OrderMath::document_number( $prefix, $number );
	}

	/**
	 * Product rows: reference, name, quantity, image.
	 *
	 * @param array<int,array<string,mixed>> $details Order line columns (+ image).
	 * @return array<int,array<string,string>>
	 */
	public static function product_rows( array $details ): array {
		$rows = array();
		foreach ( $details as $detail ) {
			$rows[] = array(
				'reference' => (string) $detail['product_reference'],
				'name'      => (string) $detail['product_name'],
				'quantity'  => (string) (int) $detail['product_quantity'],
				'image'     => (string) ( $detail['image'] ?? '' ),
			);
		}

		return $rows;
	}
}
