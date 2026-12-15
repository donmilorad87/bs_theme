<?php
/**
 * What the "My account" pages show.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Gender;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderReturnState;
use BlazingSun\Store\Model\OrderState;
use Closure;

/**
 * Every view is built for one logged-in customer; rows come from AccountService, which drops other customers' rows.
 * An order or address id from the URL that is not the customer's gives the "not found" view.
 */
final class AccountPages {

	/** Account pages: section => route. */
	public const SECTIONS = array(
		''             => 'account',
		'orders'       => 'account_orders',
		'order'        => 'account_order',
		'addresses'    => 'account_addresses',
		'address'      => 'account_address',
		'identity'     => 'account_identity',
		'returns'      => 'account_returns',
		'credit-slips' => 'account_slips',
		'vouchers'     => 'account_vouchers',
	);

	/**
	 * Constructor.
	 *
	 * @param Configuration   $config   Store settings.
	 * @param StoreLinks      $links    Store URLs.
	 * @param AccountService  $accounts Customer's rows.
	 * @param CheckoutPages   $checkout Order display shared with the guest tracking page.
	 * @param CartRuleService $rules    Vouchers.
	 * @param Closure         $orders   fn(): OrderServices.
	 * @param Closure         $invoice  fn( Order ): string — invoice address, '' when there is none.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly StoreLinks $links,
		private readonly AccountService $accounts,
		private readonly CheckoutPages $checkout,
		private readonly CartRuleService $rules,
		private readonly Closure $orders,
		private readonly Closure $invoice
	) {}

	/**
	 * View of an account page.
	 *
	 * @param string              $route    One of SECTIONS.
	 * @param Customer            $customer Logged-in customer.
	 * @param array<string,mixed> $query    id_order, id_address, back, notice.
	 * @param array<string,mixed> $form     Refused form (CheckoutPages::NO_FORM shape).
	 * @param string              $profile  Theme's profile page ('' when none).
	 * @return array<string,mixed>
	 */
	public function view( string $route, Customer $customer, array $query, array $form, string $profile ): array {
		$section = (string) array_search( $route, self::SECTIONS, true );
		$id      = $customer->id();
		$data    = match ( $route ) {
			'account_orders'    => array( 'orders' => array_map( array( $this, 'order_row' ), $this->accounts->orders( $id ) ) ),
			'account_order'     => $this->order( $id, absint( $query['id_order'] ?? 0 ) ),
			'account_addresses' => array( 'addresses' => $this->addresses( $id ) ),
			'account_address'   => $this->address( $id, absint( $query['id_address'] ?? 0 ), $form, (string) ( $query['back'] ?? '' ) ),
			'account_identity'  => $this->identity( $customer, $form ),
			'account_returns'   => array( 'returns' => $this->returns( $id ) ),
			'account_slips'     => array( 'slips' => $this->slips( $id ) ),
			'account_vouchers'  => array( 'vouchers' => $this->vouchers( $id ) ),
			default             => array(),
		};
		$parents = '' === $section ? array() : array(
			array(
				'label' => __( 'My account', 'bs-store' ),
				'url'   => $this->links->my_account(),
			),
		);

		return $data + CheckoutPages::page( 'account', $this->title( $route, $data ), $this->links->my_account( $section ), $this->links, $parents ) + array(
			'section'   => $section,
			'route'     => $route,
			'menu'      => $this->menu( $section ),
			'name'      => trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
			'profile'   => $profile,
			'form'      => $form + CheckoutPages::NO_FORM,
			'notice'    => self::notice( (string) ( $query['notice'] ?? '' ) ),
			'not_found' => false,
		);
	}

	/**
	 * One line of the order history.
	 *
	 * @param Order $order Order.
	 * @return array<string,mixed>
	 */
	public function order_row( Order $order ): array {
		$state = OrderState::find( (int) $order->get( 'current_state' ) );

		return array(
			'id_order'  => $order->id(),
			'reference' => (string) $order->get( 'reference' ),
			'date'      => mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $order->get( 'date_add' ) ),
			'total'     => OrderPresenter::money( (float) $order->get( 'total_paid_tax_incl' ), (int) $order->get( 'id_currency' ) ),
			'payment'   => (string) $order->get( 'payment' ),
			'state'     => null === $state ? '' : (string) $state->get( 'name' ),
			'url'       => $this->links->my_account( 'order', array( 'id_order' => $order->id() ) ),
			'invoice'   => ( $this->invoice )( $order ),
		);
	}

	/**
	 * How many orders, addresses, … the customer has (counts on the profile page's tiles), by profile section.
	 *
	 * @param int $id_customer Customer.
	 * @return array<string,int>
	 */
	public function counts( int $id_customer ): array {
		return array(
			'orders'       => count( $this->accounts->orders( $id_customer ) ),
			'addresses'    => count( $this->accounts->addresses( $id_customer ) ),
			'credit-slips' => count( $this->accounts->slips( $id_customer ) ),
			'returns'      => count( $this->accounts->returns( $id_customer ) ),
			'vouchers'     => count( $this->vouchers( $id_customer ) ),
		);
	}

	/**
	 * Order detail: lines, addresses, carrier, history, messages, return form, reorder.
	 *
	 * @param int $id_customer Customer.
	 * @param int $id_order    Order from the URL.
	 * @return array<string,mixed>
	 */
	private function order( int $id_customer, int $id_order ): array {
		$order = $this->accounts->order( $id_customer, $id_order );
		if ( null === $order ) {
			return array( 'not_found' => true );
		}
		$returns    = ( $this->orders )()->returns;
		$returnable = $returns->returnable( $order ) ? $returns->returnable_quantities( $order ) : array();
		$lines      = array();
		foreach ( ( $this->orders )()->states->details( $order ) as $detail ) {
			$left = (int) ( $returnable[ $detail->id() ] ?? 0 );
			if ( $left > 0 ) {
				$lines[ $detail->id() ] = array(
					'name' => (string) $detail->get( 'product_name' ),
					'max'  => $left,
				);
			}
		}

		return array(
			'order'      => $this->checkout->order_part( $order ) + $this->order_row( $order ),
			'returnable' => $lines,
			'reorder'    => '1' !== $this->config->get( 'BS_DISALLOW_HISTORY_REORDERING', '0' ),
		);
	}

	/**
	 * Saved addresses with their edit links.
	 *
	 * @param int $id_customer Customer.
	 * @return array<int,array<string,mixed>>
	 */
	private function addresses( int $id_customer ): array {
		$list = array();
		foreach ( $this->accounts->addresses( $id_customer ) as $address ) {
			$list[] = array(
				'id_address' => $address->id(),
				'alias'      => (string) $address->get( 'alias' ),
				'lines'      => OrderPresenter::address_lines( $address ),
				'edit'       => $this->links->my_account( 'address', array( 'id_address' => $address->id() ) ),
			);
		}

		return $list;
	}

	/**
	 * Address form: a new address, or one of the customer's.
	 *
	 * @param int                 $id_customer Customer.
	 * @param int                 $id_address  Address from the URL, 0 for a new one.
	 * @param array<string,mixed> $form        Refused form.
	 * @param string              $back        'checkout' to return to the checkout after saving.
	 * @return array<string,mixed>
	 */
	private function address( int $id_customer, int $id_address, array $form, string $back ): array {
		$address = $id_address > 0 ? $this->accounts->address( $id_customer, $id_address ) : null;
		if ( $id_address > 0 && null === $address ) {
			return array( 'not_found' => true );
		}
		$typed = 'address_save' === ( $form['action'] ?? '' ) ? (array) $form['input'] : array();

		return array(
			'id_address'     => $id_address,
			'values'         => CheckoutPages::address_values( $address, $typed ),
			'choices'        => CheckoutPages::address_choices( $this->config ),
			'b2b'            => '1' === $this->config->get( 'BS_B2B_ENABLE', '0' ),
			'phone_required' => '1' === $this->config->get( 'BS_ONE_PHONE_AT_LEAST', '1' ),
			'back'           => 'checkout' === $back ? 'checkout' : '',
			'cancel'         => 'checkout' === $back ? $this->links->checkout_step( CheckoutRules::STEP_ADDRESS ) : $this->links->my_account( 'addresses' ),
		);
	}

	/**
	 * Personal details form.
	 *
	 * @param Customer            $customer Customer.
	 * @param array<string,mixed> $form     Refused form.
	 * @return array<string,mixed>
	 */
	private function identity( Customer $customer, array $form ): array {
		$typed  = 'identity' === ( $form['action'] ?? '' ) ? (array) $form['input'] : null;
		$values = array();
		foreach ( array( 'id_gender', 'firstname', 'lastname', 'birthday', 'newsletter', 'optin', 'company', 'siret', 'ape', 'website' ) as $field ) {
			$saved            = (string) $customer->get( $field );
			$values[ $field ] = null === $typed ? $saved : ( is_scalar( $typed[ $field ] ?? null ) ? (string) $typed[ $field ] : '' );
		}
		if ( str_starts_with( $values['birthday'], '0000' ) ) {
			$values['birthday'] = '';
		}

		return array(
			'values'  => $values,
			'email'   => (string) $customer->get( 'email' ),
			'genders' => Gender::options(),
			'b2b'     => '1' === $this->config->get( 'BS_B2B_ENABLE', '0' ),
			'offers'  => AccountService::offers( $this->config ),
		);
	}

	/**
	 * Merchandise returns.
	 *
	 * @param int $id_customer Customer.
	 * @return array<int,array<string,string>>
	 */
	private function returns( int $id_customer ): array {
		$list = array();
		foreach ( $this->accounts->returns( $id_customer ) as $row ) {
			$state  = OrderReturnState::find( (int) $row->get( 'state' ) );
			$order  = $this->accounts->order( $id_customer, (int) $row->get( 'id_order' ) );
			$list[] = array(
				'id'        => (string) $row->id(),
				'reference' => null === $order ? '' : (string) $order->get( 'reference' ),
				'url'       => null === $order ? '' : $this->links->my_account( 'order', array( 'id_order' => $order->id() ) ),
				'date'      => mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $row->get( 'date_add' ) ),
				'state'     => null === $state ? '' : (string) $state->get( 'name' ),
			);
		}

		return $list;
	}

	/**
	 * Credit slips.
	 *
	 * @param int $id_customer Customer.
	 * @return array<int,array<string,string>>
	 */
	private function slips( int $id_customer ): array {
		$list = array();
		foreach ( $this->accounts->slips( $id_customer ) as $row ) {
			$order  = $this->accounts->order( $id_customer, (int) $row->get( 'id_order' ) );
			$amount = (float) $row->get( 'amount' ) + (float) $row->get( 'shipping_cost_amount' );
			$list[] = array(
				'id'        => (string) $row->id(),
				'reference' => null === $order ? '' : (string) $order->get( 'reference' ),
				'url'       => null === $order ? '' : $this->links->my_account( 'order', array( 'id_order' => $order->id() ) ),
				'date'      => mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $row->get( 'date_add' ) ),
				'amount'    => null === $order ? (string) $amount : OrderPresenter::money( $amount, (int) $order->get( 'id_currency' ) ),
			);
		}

		return $list;
	}

	/**
	 * Vouchers: the shop's highlighted offers the customer may use, and the rules made for this customer only.
	 *
	 * @param int $id_customer Customer.
	 * @return array<int,array<string,string>>
	 */
	private function vouchers( int $id_customer ): array {
		$list = array();
		foreach ( $this->rules->highlighted_for_customer( $id_customer ) as $rule ) {
			$list[ $rule['id_cart_rule'] ] = $rule;
		}
		$now = current_time( 'mysql' );
		foreach ( CartRule::paginate(
			array(
				'where'    => array(
					'id_customer' => $id_customer,
					'active'      => 1,
				),
				'per_page' => 100,
			)
		)['rows'] as $rule ) {
			$to = (string) $rule->get( 'date_to' );
			if ( (int) $rule->get( 'quantity' ) > 0 && ( $to < '1000-01-01' || $to >= $now ) ) {
				$list[ $rule->id() ] = array(
					'id_cart_rule' => $rule->id(),
					'name'         => (string) $rule->get( 'name' ),
					'code'         => (string) $rule->get( 'code' ),
					'description'  => (string) $rule->get( 'description' ),
					'date_to'      => $to,
				);
			}
		}

		return array_values(
			array_map(
				static fn( array $rule ): array => array( 'date_to' => (string) $rule['date_to'] >= '1000-01-01' ? mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $rule['date_to'] ) : '' ) + $rule,
				$list
			)
		);
	}

	/**
	 * Account menu.
	 *
	 * @param string $current Current section.
	 * @return array<int,array{label:string,url:string,current:bool}>
	 */
	private function menu( string $current ): array {
		$items = array(
			''             => __( 'Overview', 'bs-store' ),
			'orders'       => __( 'Orders', 'bs-store' ),
			'addresses'    => __( 'Addresses', 'bs-store' ),
			'identity'     => __( 'Personal information', 'bs-store' ),
			'returns'      => __( 'Returns', 'bs-store' ),
			'credit-slips' => __( 'Credit slips', 'bs-store' ),
			'vouchers'     => __( 'Vouchers', 'bs-store' ),
		);
		if ( '1' !== $this->config->get( 'BS_ORDER_RETURN', '0' ) ) {
			unset( $items['returns'] );
		}
		$menu = array();
		foreach ( $items as $section => $label ) {
			$menu[] = array(
				'label'   => $label,
				'url'     => $this->links->my_account( $section ),
				'current' => $section === $current || ( 'order' === $current && 'orders' === $section ) || ( 'address' === $current && 'addresses' === $section ),
			);
		}

		/**
		 * Entries of the My account menu; store extensions (BS Booking) add their own pages here.
		 *
		 * @param array<int,array{label:string,url:string,current:bool}> $menu    Entries.
		 * @param string                                                 $current Current section.
		 */
		return array_values( (array) apply_filters( 'bs_store_account_menu', $menu, $current ) );
	}

	/**
	 * Page title.
	 *
	 * @param string              $route Route.
	 * @param array<string,mixed> $data  Section data.
	 */
	private function title( string $route, array $data ): string {
		return match ( $route ) {
			'account_orders'    => __( 'Order history', 'bs-store' ),
			/* translators: %s: order reference. */
			'account_order'     => empty( $data['order'] ) ? __( 'Order not found', 'bs-store' ) : sprintf( __( 'Order %s', 'bs-store' ), $data['order']['reference'] ),
			'account_addresses' => __( 'My addresses', 'bs-store' ),
			'account_address'   => empty( $data['id_address'] ) ? __( 'New address', 'bs-store' ) : __( 'Edit address', 'bs-store' ),
			'account_identity'  => __( 'Personal information', 'bs-store' ),
			'account_returns'   => __( 'Merchandise returns', 'bs-store' ),
			'account_slips'     => __( 'Credit slips', 'bs-store' ),
			'account_vouchers'  => __( 'My vouchers', 'bs-store' ),
			default             => __( 'My account', 'bs-store' ),
		};
	}

	/**
	 * Text of a notice named in the address after a saved form.
	 *
	 * @param string $key Notice key.
	 */
	private static function notice( string $key ): string {
		return match ( $key ) {
			'saved'   => __( 'Your changes were saved.', 'bs-store' ),
			'deleted' => __( 'The address was deleted.', 'bs-store' ),
			'sent'    => __( 'Your message was sent.', 'bs-store' ),
			'return'  => __( 'Your return request was sent. We will get back to you.', 'bs-store' ),
			default   => '',
		};
	}
}
