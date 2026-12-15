<?php
/**
 * One WooCommerce order or refund in one shape, whether it was read from the order tables (HPOS) or from posts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

/**
 * Pure functions. The shape: id, parent, type, status (without "wc-"), currency, total, tax, shipping_total,
 * shipping_tax, discount_total, discount_tax, customer_id, email, payment_method, payment_title, transaction_id,
 * note, created, updated, paid, completed (GMT dates, NO_DATE when not set), number, incl, refund_amount,
 * refund_reason, billing and shipping (address fields).
 * Column and meta names follow WooCommerce's own data stores: OrdersTableDataStore / OrdersTableRefundDataStore
 * (HPOS) and WC_Order_Data_Store_CPT / WC_Order_Refund_Data_Store_CPT (posts).
 */
final class WooOrderData {

	/** Address fields. */
	public const ADDRESS = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );

	/**
	 * From the order tables.
	 *
	 * @param array<string,mixed>            $order       Row of wc_orders.
	 * @param array<int,array<string,mixed>> $addresses   Rows of wc_order_addresses.
	 * @param array<string,mixed>            $operational Row of wc_order_operational_data (empty for none).
	 * @param array<string,string>           $meta        wc_orders_meta of the order: key => value.
	 * @return array<string,mixed>
	 */
	public static function from_hpos( array $order, array $addresses, array $operational, array $meta ): array {
		$by_type = array_column( $addresses, null, 'address_type' );

		return self::shape(
			array(
				'id'             => $order['id'],
				'parent'         => $order['parent_order_id'],
				'type'           => $order['type'],
				'status'         => $order['status'],
				'currency'       => $order['currency'],
				'total'          => $order['total_amount'],
				'tax'            => $order['tax_amount'],
				'shipping_total' => $operational['shipping_total_amount'] ?? 0,
				'shipping_tax'   => $operational['shipping_tax_amount'] ?? 0,
				'discount_total' => $operational['discount_total_amount'] ?? 0,
				'discount_tax'   => $operational['discount_tax_amount'] ?? 0,
				'customer_id'    => $order['customer_id'],
				'email'          => $order['billing_email'],
				'payment_method' => $order['payment_method'],
				'payment_title'  => $order['payment_method_title'],
				'transaction_id' => $order['transaction_id'],
				'note'           => $order['customer_note'],
				'created'        => $order['date_created_gmt'],
				'updated'        => $order['date_updated_gmt'],
				'paid'           => $operational['date_paid_gmt'] ?? '',
				'completed'      => $operational['date_completed_gmt'] ?? '',
				'number'         => $meta['_order_number'] ?? '',
				'incl'           => '1' === (string) ( $operational['prices_include_tax'] ?? '' ),
				'refund_amount'  => $meta['_refund_amount'] ?? 0,
				'refund_reason'  => $meta['_refund_reason'] ?? '',
				'billing'        => $by_type['billing'] ?? array(),
				'shipping'       => $by_type['shipping'] ?? array(),
			)
		);
	}

	/**
	 * From posts and post meta.
	 *
	 * @param array<string,mixed>  $post Row of posts.
	 * @param array<string,string> $meta Post meta: key => value.
	 * @return array<string,mixed>
	 */
	public static function from_legacy( array $post, array $meta ): array {
		$address = static function ( string $type ) use ( $meta ): array {
			$out = array();
			foreach ( self::ADDRESS as $field ) {
				$out[ $field ] = $meta[ '_' . $type . '_' . $field ] ?? '';
			}
			return $out;
		};
		$refund  = 'shop_order_refund' === $post['post_type'];

		return self::shape(
			array(
				'id'             => $post['ID'],
				'parent'         => $post['post_parent'],
				'type'           => $post['post_type'],
				'status'         => $post['post_status'],
				'currency'       => $meta['_order_currency'] ?? '',
				'total'          => $meta['_order_total'] ?? 0,
				'tax'            => $meta['_order_tax'] ?? 0,
				'shipping_total' => $meta['_order_shipping'] ?? 0,
				'shipping_tax'   => $meta['_order_shipping_tax'] ?? 0,
				'discount_total' => $meta['_cart_discount'] ?? 0,
				'discount_tax'   => $meta['_cart_discount_tax'] ?? 0,
				'customer_id'    => $meta['_customer_user'] ?? 0,
				'email'          => $meta['_billing_email'] ?? '',
				'payment_method' => $meta['_payment_method'] ?? '',
				'payment_title'  => $meta['_payment_method_title'] ?? '',
				'transaction_id' => $meta['_transaction_id'] ?? '',
				'note'           => $refund ? '' : $post['post_excerpt'],
				'created'        => $post['post_date_gmt'],
				'updated'        => $post['post_modified_gmt'],
				'paid'           => WooMap::gmt( (string) ( $meta['_date_paid'] ?? '' ) ),
				'completed'      => WooMap::gmt( (string) ( $meta['_date_completed'] ?? '' ) ),
				'number'         => $meta['_order_number'] ?? '',
				'incl'           => 'yes' === ( $meta['_prices_include_tax'] ?? '' ),
				'refund_amount'  => $meta['_refund_amount'] ?? 0,
				'refund_reason'  => $meta['_refund_reason'] ?? ( $refund ? $post['post_excerpt'] : '' ),
				'billing'        => $refund ? array() : $address( 'billing' ),
				'shipping'       => $refund ? array() : $address( 'shipping' ),
			)
		);
	}

	/**
	 * Types and empty values made the same for both sources.
	 *
	 * @param array<string,mixed> $raw Values.
	 * @return array<string,mixed>
	 */
	private static function shape( array $raw ): array {
		$out = array();
		foreach ( array( 'id', 'parent', 'customer_id' ) as $key ) {
			$out[ $key ] = (int) $raw[ $key ];
		}
		$out['type']   = (string) $raw['type'];
		$out['status'] = (string) preg_replace( '/^wc-/', '', (string) $raw['status'] );
		foreach ( array( 'total', 'tax', 'shipping_total', 'shipping_tax', 'discount_total', 'discount_tax', 'refund_amount' ) as $key ) {
			$out[ $key ] = round( (float) $raw[ $key ], 6 );
		}
		foreach ( array( 'currency', 'email', 'payment_method', 'payment_title', 'transaction_id', 'note', 'number', 'refund_reason' ) as $key ) {
			$out[ $key ] = (string) $raw[ $key ];
		}
		foreach ( array( 'created', 'updated', 'paid', 'completed' ) as $key ) {
			$date        = (string) $raw[ $key ];
			$out[ $key ] = '' === $date || str_starts_with( $date, '0000' ) ? WooMap::NO_DATE : $date;
		}
		$out['number'] = '' === $out['number'] ? (string) $out['id'] : $out['number'];
		$out['incl']   = (bool) $raw['incl'];
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$address = array();
			foreach ( self::ADDRESS as $field ) {
				$address[ $field ] = (string) ( $raw[ $type ][ $field ] ?? '' );
			}
			$out[ $type ] = $address;
		}

		return $out;
	}
}
