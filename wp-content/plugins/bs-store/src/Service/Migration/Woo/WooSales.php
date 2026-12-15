<?php
/**
 * WooCommerce customers, coupons, orders, refunds and order notes as rows of our tables.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

use BlazingSun\Store\Service\OrderMath;

/**
 * Customers: every user with the customer role or with orders (a WordPress account is made or linked by e-mail on
 * this site, never with the old password), and every guest e-mail of an order (a guest customer without an account).
 * Order lines keep WooCommerce's prices before coupons; coupon discounts are the order's cart rules, as here. Fees
 * are added to the payment fee (most are payment surcharges); negative fees count as discounts.
 */
final class WooSales {

	/**
	 * Constructor.
	 *
	 * @param WooReader $r Reader.
	 */
	public function __construct( private readonly WooReader $r ) {}

	/**
	 * Rows of a step; null when the step is not one of these.
	 *
	 * @param string $table  Step.
	 * @param int    $offset Offset.
	 * @param int    $limit  Items.
	 * @return array{0:array<int,array<string,mixed>>,1:int}|null
	 */
	public function rows( string $table, int $offset, int $limit ): ?array {
		$people  = array(
			'customer'       => 'customer',
			'customer_group' => 'customer_group',
		);
		$orders  = array(
			'cart'             => 'cart',
			'cart_product'     => 'cart_products',
			'orders'           => 'order',
			'order_detail'     => 'lines',
			'order_detail_tax' => 'line_taxes',
			'order_history'    => 'history',
			'order_carrier'    => 'carriers',
			'order_payment'    => 'payment',
			'order_cart_rule'  => 'cart_rules',
			'message'          => 'note',
			'customer_thread'  => 'thread',
			'customer_message' => 'thread_messages',
		);
		$coupons = array(
			'cart_rule'                    => 'cart_rule',
			'cart_rule_product_rule_group' => 'rule_groups',
			'cart_rule_product_rule'       => 'product_rules',
			'cart_rule_product_rule_value' => 'rule_values',
		);

		return match ( true ) {
			isset( $people[ $table ] )            => WooReader::each( $this->people( $offset, $limit ), array( $this, $people[ $table ] ) ),
			'address' === $table                  => $this->addresses( $offset, $limit ),
			isset( $coupons[ $table ] )           => WooReader::each( $this->coupons( $offset, $limit ), array( $this, $coupons[ $table ] ) ),
			isset( $orders[ $table ] )            => WooReader::each( $this->orders( $offset, $limit ), array( $this, $orders[ $table ] ) ),
			'order_slip' === $table               => WooReader::each( $this->refunds( $offset, $limit ), array( $this, 'slip' ) ),
			'order_slip_detail' === $table        => WooReader::each( $this->refunds( $offset, $limit ), array( $this, 'slip_lines' ) ),
			default                               => null,
		};
	}

	/**
	 * Registered customers first, then guests: each ['user' => row, 'meta' => user meta] or ['guest' => e-mail, 'order' => first order].
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Items.
	 * @return array<int,array<string,mixed>>
	 */
	private function people( int $offset, int $limit ): array {
		return $this->r->memo(
			'people:' . $offset . ':' . $limit,
			function () use ( $offset, $limit ): array {
				$registered = $this->registered();
				$out        = array();
				if ( $offset < $registered ) {
					$users = (array) $this->r->woo->customers( $limit, $offset );
					$meta  = $this->r->woo->meta( 'usermeta', 'user_id', array_column( $users, 'ID' ) );
					foreach ( $users as $user ) {
						$out[] = array(
							'user' => $user,
							'meta' => $meta[ (int) $user['ID'] ] ?? array(),
						);
					}
				}
				$left = $limit - count( $out );
				if ( $left > 0 ) {
					$guests = (array) $this->r->woo->guests( $left, max( 0, $offset - $registered ) );
					$orders = array_column( $this->r->woo->orders_by_ids( 'shop_order', array_column( $guests, 'first' ) ), null, 'id' );
					foreach ( $guests as $guest ) {
						$out[] = array(
							'guest' => $guest['email'],
							'order' => $orders[ $guest['first'] ] ?? array(),
						);
					}
				}
				return $out;
			}
		);
	}

	/**
	 * Number of registered customers (read once).
	 */
	private function registered(): int {
		return $this->r->memo( 'registered', fn(): int => $this->r->woo->count_customers() );
	}

	/**
	 * A customer.
	 *
	 * @param array<string,mixed> $person Registered customer or guest.
	 * @return array<int,array<string,mixed>>
	 */
	public function customer( array $person ): array {
		$now = current_time( 'mysql' );
		if ( isset( $person['guest'] ) ) {
			$billing = $person['order']['billing'] ?? array();
			return array(
				array(
					'id_customer' => 'g:' . $person['guest'],
					'email'       => $person['guest'],
					'firstname'   => (string) ( $billing['first_name'] ?? '' ),
					'lastname'    => (string) ( $billing['last_name'] ?? '' ),
					'company'     => (string) ( $billing['company'] ?? '' ),
					'is_guest'    => 1,
					'active'      => 1,
					'deleted'     => 0,
					'newsletter'  => 0,
					'optin'       => 0,
					'date_add'    => WooReader::local( (string) ( $person['order']['created'] ?? '' ) ),
					'date_upd'    => $now,
					'_no_user'    => true,
					'_ours'       => array( 'id_default_group' => $this->r->setting( 'BS_GUEST_GROUP' ) ),
				),
			);
		}
		$user = $person['user'];
		$meta = $person['meta'];
		$pick = static fn( string ...$keys ): string => (string) ( array_values( array_filter( array_map( static fn( string $key ): string => trim( (string) ( $meta[ $key ] ?? '' ) ), $keys ) ) )[0] ?? '' );

		return array(
			array(
				'id_customer' => (int) $user['ID'],
				'email'       => (string) $user['user_email'],
				'firstname'   => '' !== $pick( 'first_name', 'billing_first_name' ) ? $pick( 'first_name', 'billing_first_name' ) : (string) $user['display_name'],
				'lastname'    => $pick( 'last_name', 'billing_last_name' ),
				'company'     => $pick( 'billing_company' ),
				'is_guest'    => 0,
				'active'      => 1,
				'deleted'     => 0,
				'newsletter'  => 0,
				'optin'       => 0,
				'date_add'    => WooReader::local( (string) $user['user_registered'] ),
				'date_upd'    => $now,
				'_ours'       => array( 'id_default_group' => $this->r->setting( 'BS_CUSTOMER_GROUP' ) ),
			),
		);
	}

	/**
	 * A customer's group.
	 *
	 * @param array<string,mixed> $person Registered customer or guest.
	 * @return array<int,array<string,mixed>>
	 */
	public function customer_group( array $person ): array {
		$guest = isset( $person['guest'] );

		return array(
			array(
				'_ours' => array(
					'id_customer' => $guest ? $this->r->customer( 0, (string) $person['guest'] ) : $this->r->ours( 'customer', (string) $person['user']['ID'] ),
					'id_group'    => $this->r->setting( $guest ? 'BS_GUEST_GROUP' : 'BS_CUSTOMER_GROUP' ),
				),
			),
		);
	}

	/**
	 * Addresses: the address book of registered customers, then the billing and delivery address of every order
	 * (kept for the order, hidden from the address book, as thirty bees does with an address that changed).
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Items.
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	private function addresses( int $offset, int $limit ): array {
		$registered = $this->registered();
		$rows       = array();
		$used       = 0;
		if ( $offset < $registered ) {
			$users = (array) $this->r->woo->customers( $limit, $offset );
			$meta  = $this->r->woo->meta( 'usermeta', 'user_id', array_column( $users, 'ID' ) );
			foreach ( $users as $user ) {
				$id = (int) $user['ID'];
				foreach ( $this->book( $meta[ $id ] ?? array() ) as $type => $address ) {
					$rows[] = $this->address( 'u' . $id . $type[0], $address + array( 'date' => (string) $user['user_registered'] ), $id, '', 0, 'billing' === $type ? __( 'Billing address', 'bs-store' ) : __( 'Delivery address', 'bs-store' ) );
				}
			}
			$used = count( $users );
		}
		$left = $limit - $used;
		if ( $left > 0 ) {
			$orders = $this->r->woo->orders( 'shop_order', $left, max( 0, $offset - $registered ) );
			foreach ( $orders as $order ) {
				foreach ( array( 'billing', 'shipping' ) as $type ) {
					if ( '' !== $order[ $type ]['address_1'] || '' !== $order[ $type ]['country'] ) {
						/* translators: %s: order number. */
						$rows[] = $this->address( 'o' . $order['id'] . $type[0], $order[ $type ] + array( 'date' => $order['created'] ), $order['customer_id'], $order['email'], 1, sprintf( __( 'Order %s', 'bs-store' ), $order['number'] ) );
					}
				}
			}
			$used += count( $orders );
		}

		return array( $rows, $used );
	}

	/**
	 * Billing and delivery address of a user (the delivery address only when it differs).
	 *
	 * @param array<string,string> $meta User meta.
	 * @return array<string,array<string,string>>
	 */
	private function book( array $meta ): array {
		$out = array();
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$address = array();
			foreach ( WooOrderData::ADDRESS as $field ) {
				$address[ $field ] = (string) ( $meta[ $type . '_' . $field ] ?? '' );
			}
			if ( '' !== $address['address_1'] && ( 'billing' === $type || ! isset( $out['billing'] ) || array_diff_assoc( $address, $out['billing'] + array( 'phone' => '' ) ) !== array() ) ) {
				$out[ $type ] = $address;
			}
		}

		return $out;
	}

	/**
	 * One address row.
	 *
	 * @param string               $key      Source key.
	 * @param array<string,string> $address  Address fields, and date (GMT) of the customer or order.
	 * @param int                  $user_id  User id (0 = guest).
	 * @param string               $email    Guest e-mail address.
	 * @param int                  $deleted  1 = kept for an order only.
	 * @param string               $alias    Name of the address.
	 * @return array<string,mixed>
	 */
	private function address( string $key, array $address, int $user_id, string $email, int $deleted, string $alias ): array {
		[ $country, $state ] = $this->r->place( $address['country'], $address['state'] );
		$date                = WooReader::local( $address['date'] );
		$row                 = array(
			'id_address' => $key,
			'alias'      => $alias,
			'company'    => $address['company'],
			'firstname'  => $address['first_name'],
			'lastname'   => $address['last_name'],
			'address1'   => $address['address_1'],
			'address2'   => $address['address_2'],
			'postcode'   => $address['postcode'],
			'city'       => $address['city'],
			'phone'      => $address['phone'],
			'active'     => 1,
			'deleted'    => $deleted,
			'date_add'   => $date,
			'date_upd'   => $date,
			'_ours'      => array(
				'id_country' => $country,
				'id_state'   => $state,
			),
		);
		if ( $user_id > 0 ) {
			$row['id_customer'] = $user_id;
		} else {
			$row['_ours']['id_customer'] = $this->r->customer( 0, $email );
		}
		if ( 0 === $country ) {
			/* translators: 1: address name, 2: country code. */
			$row['_skip'] = sprintf( __( '%1$s: country "%2$s" is not in the store’s country list.', 'bs-store' ), $alias, $address['country'] );
		}

		return $row;
	}

	/**
	 * Coupons of a page with their meta.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Items.
	 * @return array<int,array<string,mixed>>
	 */
	private function coupons( int $offset, int $limit ): array {
		return $this->r->memo(
			'coupons:' . $offset . ':' . $limit,
			function () use ( $offset, $limit ): array {
				$posts = $this->r->woo->posts( 'shop_coupon', WooSource::PRODUCT_STATUSES, $limit, $offset );
				$meta  = $this->r->woo->meta( 'postmeta', 'post_id', array_column( $posts, 'ID' ) );
				$out   = array();
				foreach ( $posts as $post ) {
					$m     = $meta[ (int) $post['ID'] ] ?? array();
					$out[] = array(
						'post' => $post,
						'rule' => WooMap::cart_rule( $m, $this->r->context()['incl'] ),
					);
				}
				return $out;
			}
		);
	}

	/**
	 * A cart rule.
	 *
	 * @param array<string,mixed> $c Coupon.
	 * @return array<int,array<string,mixed>>
	 */
	public function cart_rule( array $c ): array {
		$post     = $c['post'];
		$rule     = $c['rule'];
		$currency = $this->r->currency( (string) $this->r->context()['currency'] );
		$row      = array_merge(
			$rule['row'],
			array(
				'id_cart_rule' => (int) $post['ID'],
				'code'         => (string) $post['post_title'],
				'name'         => (string) $post['post_title'],
				'description'  => (string) $post['post_excerpt'],
				'date_from'    => WooReader::local( (string) $post['post_date_gmt'] ),
				'date_to'      => WooReader::local( $rule['row']['date_to'] ),
				'date_add'     => WooReader::local( (string) $post['post_date_gmt'] ),
				'date_upd'     => WooReader::local( (string) $post['post_modified_gmt'] ),
				'active'       => 'publish' === $post['post_status'] ? $rule['row']['active'] : 0,
				'_ours'        => array(
					'minimum_amount_currency' => $currency,
					'reduction_currency'      => $currency,
					'reduction_max_currency'  => $currency,
				),
				'_problems'    => array_map( static fn( string $text ): string => $post['post_title'] . ': ' . $text, $rule['problems'] ),
			)
		);

		return array( $this->limit_to_customer( $row, $rule['emails'] ) );
	}

	/**
	 * A coupon limited to e-mail addresses: limited to that customer when it is one known customer, switched off otherwise.
	 *
	 * @param array<string,mixed> $row    Cart rule row.
	 * @param string[]            $emails Allowed e-mail addresses.
	 * @return array<string,mixed>
	 */
	private function limit_to_customer( array $row, array $emails ): array {
		if ( array() === $emails ) {
			return $row;
		}
		$email = strtolower( $emails[0] );
		$user  = 1 === count( $emails ) && ! str_contains( $email, '*' ) ? $this->r->woo->user_id( $email ) : 0;
		$id    = $user > 0 ? $this->r->ours( 'customer', (string) $user ) : ( 1 === count( $emails ) && ! str_contains( $email, '*' ) ? $this->r->customer( 0, $email ) : 0 );
		if ( $id > 0 || ( $this->r->dry && $user > 0 ) ) {
			$row['_ours']['id_customer'] = $id;
			return $row;
		}
		$row['active']      = 0;
		$row['_problems'][] = sprintf(
			/* translators: 1: coupon code, 2: e-mail addresses. */
			__( '%1$s: limited to %2$s, which cannot be expressed here; copied switched off.', 'bs-store' ),
			(string) $row['code'],
			implode( ', ', $emails )
		);

		return $row;
	}

	/**
	 * Product rule groups: one for the products, one for the categories (a coupon needs both, as in WooCommerce).
	 *
	 * @param array<string,mixed> $c Coupon.
	 * @return array<int,array<string,mixed>>
	 */
	public function rule_groups( array $c ): array {
		$out = array();
		foreach ( array_keys( $c['rule']['rules'] ) as $type ) {
			$out[] = array(
				'id_product_rule_group' => 'c' . $c['post']['ID'] . $type,
				'id_cart_rule'          => (int) $c['post']['ID'],
				'quantity'              => 1,
			);
		}

		return $out;
	}

	/**
	 * Product rules.
	 *
	 * @param array<string,mixed> $c Coupon.
	 * @return array<int,array<string,mixed>>
	 */
	public function product_rules( array $c ): array {
		$out = array();
		foreach ( array_keys( $c['rule']['rules'] ) as $type ) {
			$key   = 'c' . $c['post']['ID'] . $type;
			$out[] = array(
				'id_product_rule' => $key,
				'type'            => $type,
				'_ours'           => array( 'id_product_rule_group' => $this->r->ours( 'cart_rule_product_rule_group', $key ) ),
			);
		}

		return $out;
	}

	/**
	 * Product rule values (products or categories).
	 *
	 * @param array<string,mixed> $c Coupon.
	 * @return array<int,array<string,mixed>>
	 */
	public function rule_values( array $c ): array {
		$out = array();
		foreach ( $c['rule']['rules'] as $type => $ids ) {
			foreach ( $ids as $id ) {
				$out[] = array(
					'id_item' => $id,
					'_type'   => $type,
					'_ours'   => array( 'id_product_rule' => $this->r->ours( 'cart_rule_product_rule', 'c' . $c['post']['ID'] . $type ) ),
				);
			}
		}

		return $out;
	}

	/**
	 * Orders of a page with their items, refunds and notes.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Items.
	 * @return array<int,array<string,mixed>>
	 */
	private function orders( int $offset, int $limit ): array {
		return $this->r->memo(
			'orders:' . $offset . ':' . $limit,
			function () use ( $offset, $limit ): array {
				$orders  = $this->r->woo->orders( 'shop_order', $limit, $offset );
				$ids     = array_column( $orders, 'id' );
				$items   = $this->r->woo->items( $ids );
				$refunds = $this->r->woo->refunds_of( $ids );
				$notes   = $this->r->woo->notes( $ids );
				$skus    = $this->product_meta( $items );
				$out     = array();
				foreach ( $orders as $order ) {
					$refunded = array();
					foreach ( $refunds[ $order['id'] ] ?? array() as $refund ) {
						foreach ( $this->r->woo->items( array( $refund['id'] ) )[ $refund['id'] ] ?? array() as $item ) {
							$of              = (int) ( $item['meta']['_refunded_item_id'] ?? 0 );
							$refunded[ $of ] = ( $refunded[ $of ] ?? 0 ) + abs( (int) ( $item['meta']['_qty'] ?? 0 ) );
						}
					}
					$out[] = array(
						'order'    => $order,
						'items'    => $items[ $order['id'] ] ?? array(),
						'refunded' => $refunded,
						'notes'    => $notes[ $order['id'] ] ?? array(),
						'products' => $skus,
					);
				}
				return $out;
			}
		);
	}

	/**
	 * SKU, weight and download flag of the products and variations sold: id => meta.
	 *
	 * @param array<int,array<int,array<string,mixed>>> $items Items by order.
	 * @return array<int,array<string,string>>
	 */
	private function product_meta( array $items ): array {
		$ids = array();
		foreach ( $items as $list ) {
			foreach ( $list as $item ) {
				$ids[] = (int) ( $item['meta']['_variation_id'] ?? 0 );
				$ids[] = (int) ( $item['meta']['_product_id'] ?? 0 );
			}
		}

		return $this->r->woo->meta( 'postmeta', 'post_id', array_filter( $ids ) );
	}

	/**
	 * Items of an order of one type.
	 *
	 * @param array<string,mixed> $o    Order with items.
	 * @param string              $type line_item, shipping, fee, coupon or tax.
	 * @return array<int,array<string,mixed>>
	 */
	private static function of_type( array $o, string $type ): array {
		return array_values( array_filter( $o['items'], static fn( array $item ): bool => $type === $item['type'] ) );
	}

	/**
	 * True when the payment was received.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	private static function paid( array $order ): bool {
		return WooMap::NO_DATE !== $order['paid'] && ! in_array( $order['status'], array( 'pending', 'failed' ), true );
	}

	/**
	 * Our order state.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	private function state( array $order ): int {
		$name = WooMap::state( $order['status'], $order['payment_method'], WooMap::NO_DATE !== $order['paid'] );

		return null === $name ? 0 : $this->r->our_id( 'order_state', $name );
	}

	/**
	 * The order's reference: WooCommerce's order number when it fits and no other order uses it.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	private function reference( array $order ): string {
		$mine = $this->r->ours( 'orders', (string) $order['id'] );
		$t    = $this->r->db->prefix . 'bs_store_orders';
		if ( $mine > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$kept = (string) $this->r->db->get_var( $this->r->db->prepare( 'SELECT reference FROM %i WHERE id_order = %d', $t, $mine ) );
			if ( '' !== $kept ) {
				return $kept;
			}
		}
		foreach ( array( (string) $order['number'], 'WC' . $order['id'] ) as $candidate ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$taken = 1 === preg_match( '/^[A-Za-z0-9-]{1,9}$/', $candidate ) ? (int) $this->r->db->get_var( $this->r->db->prepare( 'SELECT COUNT(*) FROM %i WHERE reference = %s AND id_order <> %d', $t, $candidate, $mine ) ) : 1;
			if ( 0 === $taken ) {
				return $candidate;
			}
		}

		return OrderMath::reference();
	}

	/**
	 * The order row.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function order( array $o ): array {
		$order = $o['order'];
		$lines = array_map(
			static fn( array $item ): array => array(
				'subtotal'     => (float) ( $item['meta']['_line_subtotal'] ?? 0 ),
				'subtotal_tax' => (float) ( $item['meta']['_line_subtotal_tax'] ?? 0 ),
			),
			self::of_type( $o, 'line_item' )
		);
		$fees  = array_map(
			static fn( array $item ): array => array(
				'total' => (float) ( $item['meta']['_line_total'] ?? 0 ),
				'tax'   => (float) ( $item['meta']['_line_tax'] ?? 0 ),
			),
			self::of_type( $o, 'fee' )
		);
		$state = $this->state( $order );
		$ship  = self::of_type( $o, 'shipping' );
		$row   = WooMap::totals( $order, $lines, $fees, self::paid( $order ) ) + array(
			'id_order'        => $order['id'],
			'id_cart'         => $order['id'],
			'reference'       => $this->reference( $order ),
			'payment'         => '' !== $order['payment_title'] ? $order['payment_title'] : $order['payment_method'],
			'module'          => WooMap::module( $order['payment_method'] ),
			'conversion_rate' => 1,
			'round_mode'      => $this->r->setting( 'BS_PRICE_ROUND_MODE' ),
			'round_type'      => $this->r->setting( 'BS_ROUND_TYPE' ),
			'valid'           => $this->r->our_id( 'logable', (string) $state ),
			'delivery_date'   => WooReader::local( $order['completed'] ),
			'invoice_date'    => WooMap::NO_DATE,
			'date_add'        => WooReader::local( $order['created'] ),
			'date_upd'        => WooReader::local( $order['updated'] ),
			'_ours'           => array(
				'id_currency'         => $this->r->currency( $order['currency'] ),
				'id_address_invoice'  => $this->r->ours( 'address', 'o' . $order['id'] . 'b' ),
				'id_address_delivery' => max( $this->r->ours( 'address', 'o' . $order['id'] . 's' ), $this->r->ours( 'address', 'o' . $order['id'] . 'b' ) ),
				'current_state'       => $state,
			),
			'_problems'       => array() === $fees ? array() : array(
				/* translators: %s: order number. */
				sprintf( __( 'Order %s: its fees are added to the payment fee.', 'bs-store' ), $order['number'] ),
			),
		);
		$row   = $this->with_customer( $row, $order );
		if ( isset( $ship[0] ) ) {
			$row['id_carrier'] = (int) ( $ship[0]['meta']['instance_id'] ?? 0 );
		}
		if ( 0 === $state ) {
			/* translators: 1: order number, 2: status. */
			$row['_skip'] = sprintf( __( 'Order %1$s: status "%2$s" has no order state here.', 'bs-store' ), $order['number'], $order['status'] );
		}

		return array( $row );
	}

	/**
	 * The cart an order was placed from (every order has one here).
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function cart( array $o ): array {
		$order = $o['order'];
		$ship  = self::of_type( $o, 'shipping' );
		$row   = array(
			'id_cart'    => $order['id'],
			'recyclable' => 0,
			'gift'       => 0,
			'date_add'   => WooReader::local( $order['created'] ),
			'date_upd'   => WooReader::local( $order['updated'] ),
			'_ours'      => array(
				'id_currency'         => $this->r->currency( $order['currency'] ),
				'id_address_invoice'  => $this->r->ours( 'address', 'o' . $order['id'] . 'b' ),
				'id_address_delivery' => max( $this->r->ours( 'address', 'o' . $order['id'] . 's' ), $this->r->ours( 'address', 'o' . $order['id'] . 'b' ) ),
			),
		);
		if ( isset( $ship[0] ) ) {
			$row['id_carrier'] = (int) ( $ship[0]['meta']['instance_id'] ?? 0 );
		}

		return array( $this->with_customer( $row, $order ) );
	}

	/**
	 * Products of the cart (one row per product and combination).
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function cart_products( array $o ): array {
		$out = array();
		foreach ( self::of_type( $o, 'line_item' ) as $item ) {
			$key = (int) ( $item['meta']['_product_id'] ?? 0 ) . ':' . (int) ( $item['meta']['_variation_id'] ?? 0 );
			if ( isset( $out[ $key ] ) ) {
				$out[ $key ]['quantity'] += (int) ( $item['meta']['_qty'] ?? 0 );
				continue;
			}
			$out[ $key ] = array(
				'id_cart'              => $o['order']['id'],
				'id_product'           => (int) ( $item['meta']['_product_id'] ?? 0 ),
				'id_product_attribute' => (int) ( $item['meta']['_variation_id'] ?? 0 ),
				'id_address_delivery'  => 0,
				'quantity'             => (int) ( $item['meta']['_qty'] ?? 0 ),
				'id_shop'              => 1,
				'date_add'             => WooReader::local( $o['order']['created'] ),
			);
		}

		return array_values( $out );
	}

	/**
	 * The customer of an order: its user id (rewritten), or our guest customer.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array<string,mixed>
	 */
	private function customer_column( array $order ): array {
		return $order['customer_id'] > 0
			? array( 'id_customer' => $order['customer_id'] )
			: array( '_ours' => array( 'id_customer' => $this->r->customer( 0, $order['email'] ) ) );
	}

	/**
	 * Adds the order's customer to a row (keeping the row's other _ours values).
	 *
	 * @param array<string,mixed> $row   Row.
	 * @param array<string,mixed> $order Order.
	 * @return array<string,mixed>
	 */
	private function with_customer( array $row, array $order ): array {
		$customer = $this->customer_column( $order );
		if ( isset( $customer['_ours'] ) ) {
			$row['_ours'] = $customer['_ours'] + ( $row['_ours'] ?? array() );
			return $row;
		}

		return $row + $customer;
	}

	/**
	 * Tax rates of an order: rate id => [label, percent].
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array{0:string,1:float}>
	 */
	private function rates( array $o ): array {
		$out = array();
		foreach ( self::of_type( $o, 'tax' ) as $item ) {
			$id         = (int) ( $item['meta']['rate_id'] ?? 0 );
			$percent    = $item['meta']['rate_percent'] ?? ( $this->r->context()['tax_rates'][ $id ]['tax_rate'] ?? 0 );
			$out[ $id ] = array( (string) ( $item['meta']['label'] ?? $item['name'] ), (float) $percent );
		}

		return $out;
	}

	/**
	 * Order lines.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function lines( array $o ): array {
		$rates = $this->rates( $o );
		$out   = array();
		foreach ( self::of_type( $o, 'line_item' ) as $item ) {
			$m        = $item['meta'];
			$qty      = max( 1, (int) ( $m['_qty'] ?? 1 ) );
			$subtotal = (float) ( $m['_line_subtotal'] ?? 0 );
			$tax      = (float) ( $m['_line_subtotal_tax'] ?? 0 );
			$taxes    = array_filter( (array) ( WooMap::unserialize( (string) ( $m['_line_tax_data'] ?? '' ) )['subtotal'] ?? array() ), static fn( $amount ): bool => 0.0 !== (float) $amount );
			$product  = (int) ( $m['_variation_id'] ?? 0 ) > 0 ? (int) $m['_variation_id'] : (int) ( $m['_product_id'] ?? 0 );
			$pmeta    = $o['products'][ $product ] ?? array();
			$unit     = round( $subtotal / $qty, 6 );
			$out[]    = array(
				'id_order_detail'           => $item['id'],
				'id_order'                  => $o['order']['id'],
				'product_id'                => (int) ( $m['_product_id'] ?? 0 ),
				'product_attribute_id'      => (int) ( $m['_variation_id'] ?? 0 ),
				'product_name'              => $item['name'],
				'product_quantity'          => $qty,
				'product_quantity_in_stock' => $qty,
				'product_quantity_refunded' => (int) ( $o['refunded'][ $item['id'] ] ?? 0 ),
				'product_price'             => $unit,
				'original_product_price'    => $unit,
				'unit_price_tax_excl'       => $unit,
				'unit_price_tax_incl'       => round( ( $subtotal + $tax ) / $qty, 6 ),
				'total_price_tax_excl'      => $subtotal,
				'total_price_tax_incl'      => round( $subtotal + $tax, 6 ),
				'product_reference'         => (string) ( $pmeta['_sku'] ?? '' ),
				'product_weight'            => (float) ( $pmeta['_weight'] ?? 0 ),
				'tax_name'                  => implode( ', ', array_map( static fn( $id ): string => $rates[ (int) $id ][0] ?? '', array_keys( $taxes ) ) ),
				'tax_rate'                  => array_sum( array_map( static fn( $id ): float => $rates[ (int) $id ][1] ?? 0.0, array_keys( $taxes ) ) ),
				'download_hash'             => 'yes' === ( $pmeta['_downloadable'] ?? '' ) && self::paid( $o['order'] ) ? bin2hex( random_bytes( 20 ) ) : '',
				'download_deadline'         => WooMap::NO_DATE,
				'_ours'                     => array( 'id_tax_rules_group' => $this->r->tax_group( (string) ( $m['_tax_class'] ?? '' ) ) ),
			);
		}

		return $out;
	}

	/**
	 * Taxes of the order lines.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function line_taxes( array $o ): array {
		$out = array();
		foreach ( self::of_type( $o, 'line_item' ) as $item ) {
			$qty = max( 1, (int) ( $item['meta']['_qty'] ?? 1 ) );
			foreach ( (array) ( WooMap::unserialize( (string) ( $item['meta']['_line_tax_data'] ?? '' ) )['subtotal'] ?? array() ) as $rate => $amount ) {
				if ( 0.0 !== (float) $amount ) {
					$out[] = array(
						'id_order_detail' => $item['id'],
						'id_tax'          => (int) $rate,
						'unit_amount'     => round( (float) $amount / $qty, 6 ),
						'total_amount'    => round( (float) $amount, 6 ),
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Order history from the dates WooCommerce keeps: placed, paid, completed, and the status now.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function history( array $o ): array {
		$order   = $o['order'];
		$waiting = (string) WooMap::state( 'pending', $order['payment_method'] );
		// Paid at once (card, PayPal): no waiting step; paid later (bank wire, cash on delivery) or not yet: waiting first.
		$offline = in_array( WooMap::module( $order['payment_method'] ), array( 'bankwire', 'cashondelivery' ), true );
		$steps   = WooMap::NO_DATE === $order['paid'] || $offline ? array( array( $order['created'], $this->r->our_id( 'order_state', $waiting ) ) ) : array();
		if ( WooMap::NO_DATE !== $order['paid'] ) {
			$steps[] = array( $order['paid'], $this->r->our_id( 'order_state', 'BS_OS_PAYMENT' ) );
		}
		if ( WooMap::NO_DATE !== $order['completed'] ) {
			$steps[] = array( $order['completed'], $this->r->our_id( 'order_state', 'BS_OS_DELIVERED' ) );
		}
		$steps[] = array( max( $order['updated'], end( $steps )[0] ), $this->state( $order ) );
		$out     = array();
		$last    = 0;
		foreach ( $steps as $n => [ $date, $state ] ) {
			if ( $state > 0 && $state !== $last ) {
				$out[] = array(
					'id_order_history' => 'h' . $order['id'] . ':' . $n,
					'id_order'         => $order['id'],
					'date_add'         => WooReader::local( $date ),
					'_ours'            => array( 'id_order_state' => $state ),
				);
				$last  = $state;
			}
		}

		return $out;
	}

	/**
	 * Carriers of the order (its shipping lines).
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function carriers( array $o ): array {
		return array_map(
			static fn( array $item ): array => array(
				'id_order_carrier'       => $item['id'],
				'id_order'               => $o['order']['id'],
				'id_carrier'             => (int) ( $item['meta']['instance_id'] ?? 0 ),
				'weight'                 => 0,
				'shipping_cost_tax_excl' => (float) ( $item['meta']['cost'] ?? 0 ),
				'shipping_cost_tax_incl' => round( (float) ( $item['meta']['cost'] ?? 0 ) + (float) ( $item['meta']['total_tax'] ?? 0 ), 6 ),
				'tracking_number'        => '',
				'date_add'               => WooReader::local( $o['order']['created'] ),
			),
			self::of_type( $o, 'shipping' )
		);
	}

	/**
	 * The payment of a paid order.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function payment( array $o ): array {
		$order = $o['order'];
		if ( ! self::paid( $order ) ) {
			return array();
		}

		return array(
			array(
				'id_order_payment' => 'p' . $order['id'],
				'order_reference'  => $this->reference( $order ),
				'amount'           => $order['total'],
				'payment_method'   => '' !== $order['payment_title'] ? $order['payment_title'] : $order['payment_method'],
				'conversion_rate'  => 1,
				'transaction_id'   => $order['transaction_id'],
				'date_add'         => WooReader::local( $order['paid'] ),
				'_ours'            => array( 'id_currency' => $this->r->currency( $order['currency'] ) ),
			),
		);
	}

	/**
	 * Coupons used by the order.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function cart_rules( array $o ): array {
		$codes = $this->r->memo( 'coupon_ids', fn(): array => $this->r->woo->coupon_ids() );
		$out   = array();
		foreach ( self::of_type( $o, 'coupon' ) as $item ) {
			$info   = json_decode( (string) ( $item['meta']['coupon_info'] ?? '' ), true );
			$coupon = is_array( $info ) && isset( $info[0] ) ? (int) $info[0] : (int) ( $codes[ strtolower( $item['name'] ) ] ?? 0 );
			$amount = (float) ( $item['meta']['discount_amount'] ?? 0 );
			$out[]  = array(
				'id_order_cart_rule' => $item['id'],
				'id_order'           => $o['order']['id'],
				'id_cart_rule'       => $coupon,
				'name'               => $item['name'],
				'value'              => round( $amount + (float) ( $item['meta']['discount_amount_tax'] ?? 0 ), 6 ),
				'value_tax_excl'     => $amount,
				'free_shipping'      => is_array( $info ) && ! empty( $info[4] ) ? 1 : 0,
			);
		}

		return $out;
	}

	/**
	 * The customer's note given at checkout.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function note( array $o ): array {
		$order = $o['order'];
		if ( '' === trim( $order['note'] ) ) {
			return array();
		}

		return array(
			$this->with_customer(
				array(
					'id_message' => 'n' . $order['id'],
					'id_order'   => $order['id'],
					'message'    => $order['note'],
					'private'    => 0,
					'date_add'   => WooReader::local( $order['created'] ),
				),
				$order
			),
		);
	}

	/**
	 * The message thread of an order with notes.
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function thread( array $o ): array {
		$order = $o['order'];
		if ( array() === $o['notes'] ) {
			return array();
		}

		return array(
			$this->with_customer(
				array(
					'id_customer_thread' => 't' . $order['id'],
					'id_order'           => $order['id'],
					'email'              => $order['email'],
					'token'              => wp_generate_password( 12, false, false ),
					'status'             => 'closed',
					'id_shop'            => 1,
					'date_add'           => WooReader::local( $order['created'] ),
					'date_upd'           => WooReader::local( $order['updated'] ),
				),
				$order
			),
		);
	}

	/**
	 * Order notes: notes to the customer, and private notes (with WooCommerce's own status notes).
	 *
	 * @param array<string,mixed> $o Order with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function thread_messages( array $o ): array {
		$thread = $this->r->ours( 'customer_thread', 't' . $o['order']['id'] );

		return array_map(
			static fn( array $note ): array => array(
				'id_customer_message' => (int) $note['comment_ID'],
				'message'             => html_entity_decode( wp_strip_all_tags( (string) $note['comment_content'] ), ENT_QUOTES, 'UTF-8' ),
				'private'             => $note['customer'] ? 0 : 1,
				'read'                => 1,
				'date_add'            => WooReader::local( (string) $note['comment_date_gmt'] ),
				'date_upd'            => WooReader::local( (string) $note['comment_date_gmt'] ),
				'_ours'               => array( 'id_customer_thread' => $thread ),
			),
			$o['notes']
		);
	}

	/**
	 * Refunds of a page with their items and parent orders.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Items.
	 * @return array<int,array<string,mixed>>
	 */
	private function refunds( int $offset, int $limit ): array {
		return $this->r->memo(
			'refunds:' . $offset . ':' . $limit,
			function () use ( $offset, $limit ): array {
				$refunds = $this->r->woo->orders( 'shop_order_refund', $limit, $offset );
				$items   = $this->r->woo->items( array_column( $refunds, 'id' ) );
				$parents = array_column( $this->r->woo->orders_by_ids( 'shop_order', array_column( $refunds, 'parent' ) ), null, 'id' );
				$out     = array();
				foreach ( $refunds as $refund ) {
					$out[] = array(
						'refund' => $refund,
						'items'  => $items[ $refund['id'] ] ?? array(),
						'parent' => $parents[ $refund['parent'] ] ?? null,
					);
				}
				return $out;
			}
		);
	}

	/**
	 * A refund as a credit slip.
	 *
	 * @param array<string,mixed> $r Refund with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function slip( array $r ): array {
		$refund = $r['refund'];
		if ( null === $r['parent'] ) {
			return array(
				array(
					'id_order_slip' => $refund['id'],
					/* translators: %d: refund id. */
					'_skip'         => sprintf( __( 'Refund %d belongs to an order that is not copied.', 'bs-store' ), $refund['id'] ),
				),
			);
		}
		$sum = array(
			'line_item' => array( 0.0, 0.0 ),
			'shipping'  => array( 0.0, 0.0 ),
		);
		foreach ( $r['items'] as $item ) {
			if ( isset( $sum[ $item['type'] ] ) ) {
				$total                    = 'shipping' === $item['type'] ? (float) ( $item['meta']['cost'] ?? 0 ) : (float) ( $item['meta']['_line_total'] ?? 0 );
				$tax                      = 'shipping' === $item['type'] ? (float) ( $item['meta']['total_tax'] ?? 0 ) : (float) ( $item['meta']['_line_tax'] ?? 0 );
				$sum[ $item['type'] ][0] += abs( $total );
				$sum[ $item['type'] ][1] += abs( $total + $tax );
			}
		}
		$row = array(
			'id_order_slip'           => $refund['id'],
			'id_order'                => $refund['parent'],
			'conversion_rate'         => 1,
			'total_products_tax_excl' => round( $sum['line_item'][0], 6 ),
			'total_products_tax_incl' => round( $sum['line_item'][1], 6 ),
			'total_shipping_tax_excl' => round( $sum['shipping'][0], 6 ),
			'total_shipping_tax_incl' => round( $sum['shipping'][1], 6 ),
			'shipping_cost'           => $sum['shipping'][1] > 0 ? 1 : 0,
			'shipping_cost_amount'    => round( $sum['shipping'][1], 6 ),
			'amount'                  => $refund['refund_amount'],
			'partial'                 => $refund['refund_amount'] < (float) $r['parent']['total'] ? 1 : 0,
			'order_slip_type'         => 0,
			'date_add'                => WooReader::local( $refund['created'] ),
			'date_upd'                => WooReader::local( $refund['updated'] ),
			'_problems'               => '' === $refund['refund_reason'] ? array() : array(
				/* translators: 1: refund id, 2: reason. */
				sprintf( __( 'Refund %1$d: reason "%2$s" has no place on a credit slip.', 'bs-store' ), $refund['id'], $refund['refund_reason'] ),
			),
		);

		return array( $this->with_customer( $row, $r['parent'] ) );
	}

	/**
	 * Refunded lines.
	 *
	 * @param array<string,mixed> $r Refund with items.
	 * @return array<int,array<string,mixed>>
	 */
	public function slip_lines( array $r ): array {
		$out = array();
		foreach ( null === $r['parent'] ? array() : $r['items'] as $item ) {
			$of = (int) ( $item['meta']['_refunded_item_id'] ?? 0 );
			if ( 'line_item' !== $item['type'] || $of <= 0 ) {
				continue;
			}
			$qty   = max( 1, abs( (int) ( $item['meta']['_qty'] ?? 1 ) ) );
			$total = abs( (float) ( $item['meta']['_line_total'] ?? 0 ) );
			$gross = abs( (float) ( $item['meta']['_line_total'] ?? 0 ) + (float) ( $item['meta']['_line_tax'] ?? 0 ) );
			$out[] = array(
				'id_order_slip'        => $r['refund']['id'],
				'id_order_detail'      => $of,
				'product_quantity'     => $qty,
				'unit_price_tax_excl'  => round( $total / $qty, 6 ),
				'unit_price_tax_incl'  => round( $gross / $qty, 6 ),
				'total_price_tax_excl' => round( $total, 6 ),
				'total_price_tax_incl' => round( $gross, 6 ),
				'amount_tax_excl'      => round( $total, 6 ),
				'amount_tax_incl'      => round( $gross, 6 ),
			);
		}

		return $out;
	}
}
