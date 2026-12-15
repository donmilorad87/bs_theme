<?php
/**
 * PDF downloads: invoices, delivery slips, credit slips and return forms, one at a time or in bulk.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\OrderReturn;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Pdf\CreditSlipPdf;
use BlazingSun\Store\Pdf\DeliverySlipPdf;
use BlazingSun\Store\Pdf\InvoicePdf;
use BlazingSun\Store\Pdf\OrderReturnPdf;
use BlazingSun\Store\Pdf\PdfCommon;
use BlazingSun\Store\Pdf\PdfGenerator;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderReturnService;

/**
 * One document: a shop admin with AdminController::CAPABILITY and a nonce, or anyone holding the order's secure key
 * (the customer's account pages and emails link with it) — then only a document of that order, and an invoice only
 * once the order's status lets the customer see it. Bulk downloads are for shop admins only.
 */
final class PdfController {

	public const DOCUMENTS   = array( 'invoice', 'delivery_slip', 'order_slip', 'order_return' );
	public const BULK_NONCE  = 'bs_store_pdf_bulk';
	private const BULK_LIMIT = 500;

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
	 * Adds the download handlers.
	 */
	public function register(): void {
		foreach ( self::DOCUMENTS as $document ) {
			$handler = fn() => $this->single( $document );
			add_action( 'admin_post_bs_store_' . $document . '_pdf', $handler );
			add_action( 'admin_post_nopriv_bs_store_' . $document . '_pdf', $handler );
		}
		add_action( 'admin_post_bs_store_invoices_pdf', fn() => $this->bulk( 'invoice' ) );
		add_action( 'admin_post_bs_store_delivery_slips_pdf', fn() => $this->bulk( 'delivery_slip' ) );
		add_action( 'admin_post_bs_store_order_slips_pdf', fn() => $this->bulk( 'order_slip' ) );
	}

	/**
	 * Admin link to a document.
	 *
	 * @param string $document invoice | delivery_slip | order_slip | order_return.
	 * @param int    $id_order Order.
	 * @param int    $id       Credit slip or return id, 0 for invoice and delivery slip.
	 */
	public static function url( string $document, int $id_order, int $id = 0 ): string {
		return add_query_arg(
			array(
				'action'   => 'bs_store_' . $document . '_pdf',
				'id_order' => $id_order,
				'id'       => $id,
				'_wpnonce' => wp_create_nonce( self::nonce_action( $document, $id_order, $id ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Customer link to a document of their order, carrying the order's secure key.
	 *
	 * @param string $document invoice | delivery_slip | order_slip | order_return.
	 * @param Order  $order    Order.
	 * @param int    $id       Credit slip or return id, 0 for invoice and delivery slip.
	 */
	public static function customer_url( string $document, Order $order, int $id = 0 ): string {
		$args = array(
			'action'   => 'bs_store_' . $document . '_pdf',
			'id_order' => $order->id(),
			'key'      => (string) $order->get( 'secure_key' ),
		);

		return add_query_arg( $args + ( $id > 0 ? array( 'id' => $id ) : array() ), admin_url( 'admin-post.php' ) );
	}

	/**
	 * Sends one document.
	 *
	 * @param string $document Document type.
	 */
	private function single( string $document ): never {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked in is_admin_request(), or the order key is checked instead.
		$id_order = isset( $_GET['id_order'] ) ? absint( wp_unslash( $_GET['id_order'] ) ) : 0;
		$id       = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable
		$order = $id_order > 0 ? Order::find( $id_order ) : null;
		$admin = null !== $order && $this->is_admin_request( $document, $id_order, $id );
		if ( null === $order || ( ! $admin && ! CartRules::key_matches( (string) $order->get( 'secure_key' ), $key ) ) ) {
			wp_die( esc_html__( 'You are not allowed to see this document.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		$found = match ( $document ) {
			'invoice'       => $this->invoice( $order, $admin ),
			'delivery_slip' => $this->delivery_slip( $order ),
			'order_slip'    => $this->order_slip( $order, $id ),
			default         => $this->order_return( $order, $id, $admin ),
		};
		if ( null === $found ) {
			wp_die( esc_html__( 'This document does not exist.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		( new PdfGenerator( dirname( $this->plugin_file ) ) )->send( array( $found['document'] ), $found['file'], $this->inline() );
	}

	/**
	 * Whether a shop admin asks with a valid nonce.
	 *
	 * @param string $document Document type.
	 * @param int    $id_order Order.
	 * @param int    $id       Slip or return id.
	 */
	private function is_admin_request( string $document, int $id_order, int $id ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		return '' !== $nonce && current_user_can( AdminController::CAPABILITY ) && false !== wp_verify_nonce( $nonce, self::nonce_action( $document, $id_order, $id ) );
	}

	/**
	 * Invoice of an order; a customer gets it only when the order's status allows invoices.
	 *
	 * @param Order $order Order.
	 * @param bool  $admin Shop admin.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}|null
	 */
	private function invoice( Order $order, bool $admin ): ?array {
		$state   = OrderState::find( (int) $order->get( 'current_state' ) );
		$invoice = $this->latest_invoice( $order );
		if ( null === $invoice || ( ! $admin && ( null === $state || 1 !== (int) $state->get( 'invoice' ) ) ) ) {
			return null;
		}

		return $this->invoice_document( $invoice, $order );
	}

	/**
	 * Delivery slip of an order.
	 *
	 * @param Order $order Order.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}|null
	 */
	private function delivery_slip( Order $order ): ?array {
		$invoice = $this->latest_invoice( $order );

		return null === $invoice || (int) $invoice->get( 'delivery_number' ) <= 0 ? null : $this->delivery_document( $invoice, $order );
	}

	/**
	 * Credit slip of an order.
	 *
	 * @param Order $order Order.
	 * @param int   $id    Slip id.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}|null
	 */
	private function order_slip( Order $order, int $id ): ?array {
		$slip = $id > 0 ? OrderSlip::find( $id ) : null;

		return null === $slip || (int) $slip->get( 'id_order' ) !== $order->id() ? null : $this->slip_document( $slip, $order );
	}

	/**
	 * Return form of an order; a customer gets it once the shop accepted the request (not waiting, not denied).
	 *
	 * @param Order $order Order.
	 * @param int   $id    Return id.
	 * @param bool  $admin Shop admin.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}|null
	 */
	private function order_return( Order $order, int $id, bool $admin ): ?array {
		$found = $id > 0 ? OrderReturn::find( $id ) : null;
		if ( null === $found || (int) $found->get( 'id_order' ) !== $order->id() ) {
			return null;
		}
		if ( ! $admin && in_array( (int) $found->get( 'state' ), array( OrderReturnService::STATE_WAITING, OrderReturnService::STATE_DENIED ), true ) ) {
			return null;
		}
		$pdf = new OrderReturnPdf( $this->config );

		return array(
			'document' => array(
				'template' => 'order-return',
				'data'     => $pdf->data( $found, $order ),
			),
			'file'     => OrderReturnPdf::number( (string) $this->config->get( 'BS_RETURN_PREFIX', '#RE' ), $found->id() ) . '.pdf',
		);
	}

	/**
	 * Sends the documents of a date range (or, for invoices, of order statuses) as one PDF.
	 *
	 * @param string $document invoice | delivery_slip | order_slip.
	 */
	private function bulk( string $document ): never {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::BULK_NONCE );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$range  = PdfCommon::date_range( isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '', isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '' );
		$states = isset( $_POST['states'] ) && is_array( $_POST['states'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['states'] ) ) ) ) : array();
		$back   = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : '';
		// phpcs:enable
		$ids       = 'invoice' === $document && array() !== $states ? $this->invoices_by_state( $states ) : ( null === $range ? array() : $this->ids_by_date( $document, $range ) );
		$documents = array();
		foreach ( $ids as $id ) {
			$found = $this->bulk_document( $document, $id );
			if ( null !== $found ) {
				$documents[] = $found['document'];
			}
		}
		if ( array() === $documents ) {
			wp_safe_redirect( add_query_arg( 'bs_store_notice', null === $range && array() === $states ? 'failed' : 'none', admin_url( 'admin.php?page=' . ( str_starts_with( $back, 'bs-store-' ) ? $back : 'bs-store-invoices' ) ) ) );
			exit;
		}
		( new PdfGenerator( dirname( $this->plugin_file ) ) )->send( $documents, $document . 's.pdf', $this->inline() );
	}

	/**
	 * One document of a bulk download.
	 *
	 * @param string $document Document type.
	 * @param int    $id       Invoice id (invoice, delivery slip) or credit slip id.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}|null
	 */
	private function bulk_document( string $document, int $id ): ?array {
		if ( 'order_slip' === $document ) {
			$slip  = OrderSlip::find( $id );
			$order = null === $slip ? null : Order::find( (int) $slip->get( 'id_order' ) );

			return null === $order ? null : $this->slip_document( $slip, $order );
		}
		$invoice = OrderInvoice::find( $id );
		$order   = null === $invoice ? null : Order::find( (int) $invoice->get( 'id_order' ) );
		if ( null === $order ) {
			return null;
		}

		return 'invoice' === $document ? $this->invoice_document( $invoice, $order ) : $this->delivery_document( $invoice, $order );
	}

	/**
	 * Invoice ids (or, for delivery slips, ids of invoices with a delivery number) or credit slip ids made in a date range.
	 *
	 * @param string                     $document Document type.
	 * @param array{0:string,1:string}   $range    From, to.
	 * @return int[]
	 */
	private function ids_by_date( string $document, array $range ): array {
		global $wpdb;
		$sql = match ( $document ) {
			'invoice'       => 'SELECT id_order_invoice FROM %i WHERE number > 0 AND date_add BETWEEN %s AND %s ORDER BY number LIMIT %d',
			'delivery_slip' => 'SELECT id_order_invoice FROM %i WHERE delivery_number > 0 AND delivery_date BETWEEN %s AND %s ORDER BY delivery_number LIMIT %d',
			default         => 'SELECT id_order_slip FROM %i WHERE date_add BETWEEN %s AND %s ORDER BY id_order_slip LIMIT %d',
		};
		$table = 'order_slip' === $document ? OrderSlip::table() : OrderInvoice::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $sql is one of three fixed statements.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $table, $range[0], $range[1], self::BULK_LIMIT ) ) );
	}

	/**
	 * Invoice ids of orders that are in one of the statuses.
	 *
	 * @param int[] $states Status ids.
	 * @return int[]
	 */
	private function invoices_by_state( array $states ): array {
		global $wpdb;
		$in = implode( ', ', array_fill( 0, count( $states ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $in holds only %d placeholders.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT i.id_order_invoice FROM %i i JOIN %i o ON o.id_order = i.id_order WHERE i.number > 0 AND o.current_state IN ({$in}) ORDER BY i.number LIMIT %d", OrderInvoice::table(), Order::table(), ...array_merge( $states, array( self::BULK_LIMIT ) ) ) ) );
	}

	/**
	 * Latest invoice of an order that has a number.
	 *
	 * @param Order $order Order.
	 */
	private function latest_invoice( Order $order ): ?OrderInvoice {
		foreach ( OrderInvoice::paginate(
			array(
				'where'   => array( 'id_order' => $order->id() ),
				'orderby' => 'id_order_invoice',
				'order'   => 'DESC',
			)
		)['rows'] as $invoice ) {
			if ( (int) $invoice->get( 'number' ) > 0 ) {
				return $invoice;
			}
		}

		return null;
	}

	/**
	 * Invoice document.
	 *
	 * @param OrderInvoice $invoice Invoice.
	 * @param Order        $order   Order.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}
	 */
	private function invoice_document( OrderInvoice $invoice, Order $order ): array {
		return array(
			'document' => array(
				'template' => 'invoice',
				'data'     => ( new InvoicePdf( $this->config ) )->data( $invoice, $order ),
			),
			'file'     => InvoicePdf::number( (string) $this->config->get( 'BS_INVOICE_PREFIX', '#IN' ), (int) $invoice->get( 'number' ) ) . '.pdf',
		);
	}

	/**
	 * Delivery slip document.
	 *
	 * @param OrderInvoice $invoice Invoice with a delivery number.
	 * @param Order        $order   Order.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}
	 */
	private function delivery_document( OrderInvoice $invoice, Order $order ): array {
		return array(
			'document' => array(
				'template' => 'delivery-slip',
				'data'     => ( new DeliverySlipPdf( $this->config ) )->data( $invoice, $order ),
			),
			'file'     => DeliverySlipPdf::number( (string) $this->config->get( 'BS_DELIVERY_PREFIX', '#DE' ), (int) $invoice->get( 'delivery_number' ) ) . '.pdf',
		);
	}

	/**
	 * Credit slip document.
	 *
	 * @param OrderSlip $slip  Credit slip.
	 * @param Order     $order Order.
	 * @return array{document:array{template:string,data:array<string,mixed>},file:string}
	 */
	private function slip_document( OrderSlip $slip, Order $order ): array {
		return array(
			'document' => array(
				'template' => 'credit-slip',
				'data'     => ( new CreditSlipPdf( $this->config ) )->data( $slip, $order ),
			),
			'file'     => CreditSlipPdf::number( (string) $this->config->get( 'BS_CREDIT_SLIP_PREFIX', '#CS' ), $slip->id() ) . '.pdf',
		);
	}

	/**
	 * Nonce action of one document link.
	 *
	 * @param string $document Document type.
	 * @param int    $id_order Order.
	 * @param int    $id       Slip or return id.
	 */
	private static function nonce_action( string $document, int $id_order, int $id ): string {
		return 'bs_store_pdf-' . $document . '-' . $id_order . '-' . $id;
	}

	/**
	 * Whether PDFs open in the browser (BS_DISPLAY_PDF_INLINE) rather than download.
	 */
	private function inline(): bool {
		return '0' !== $this->config->get( 'BS_DISPLAY_PDF_INLINE', '1' );
	}
}
