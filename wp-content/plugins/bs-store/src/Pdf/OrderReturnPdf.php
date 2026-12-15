<?php
/**
 * Merchandise return form: the products to send back and the shop's return address, to put in the parcel.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderReturn;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderMath;

/**
 * Data for templates/pdf/order-return.php. The number is the return id with BS_RETURN_PREFIX.
 */
final class OrderReturnPdf {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Template data of a return.
	 *
	 * @param OrderReturn $order_return Return.
	 * @param Order       $order        Its order.
	 * @return array<string,mixed>
	 */
	public function data( OrderReturn $order_return, Order $order ): array {
		$frame = PdfCommon::frame( $this->config, __( 'Merchandise return', 'bs-store' ), self::number( (string) $this->config->get( 'BS_RETURN_PREFIX', '#RE' ), $order_return->id() ), (string) $order_return->get( 'date_add' ) );

		return $frame + PdfCommon::order_block( $order ) + array(
			'rows'     => self::product_rows( $this->lines( $order_return ) ),
			'days'     => (int) $this->config->get( 'BS_ORDER_RETURN_NB_DAYS', '14' ),
			'question' => (string) $order_return->get( 'question' ),
			'return'   => $frame['shop'],
		);
	}

	/**
	 * Printed return number.
	 *
	 * @param string $prefix Prefix.
	 * @param int    $id     Return id.
	 */
	public static function number( string $prefix, int $id ): string {
		return OrderMath::document_number( $prefix, $id );
	}

	/**
	 * Product rows: reference, name, quantity.
	 *
	 * @param array<int,array<string,mixed>> $lines Return lines with the order line's reference and name.
	 * @return array<int,array<string,string>>
	 */
	public static function product_rows( array $lines ): array {
		return DeliverySlipPdf::product_rows( $lines );
	}

	/**
	 * Lines of the return joined with their order line.
	 *
	 * @param OrderReturn $order_return Return.
	 * @return array<int,array<string,mixed>>
	 */
	private function lines( OrderReturn $order_return ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT r.product_quantity, d.product_reference, d.product_name FROM %i r JOIN %i d ON d.id_order_detail = r.id_order_detail WHERE r.id_order_return = %d ORDER BY r.id_order_detail', $wpdb->prefix . 'bs_store_order_return_detail', OrderDetail::table(), $order_return->id() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}
}
