<?php
/**
 * What the checkout, the order confirmation and the guest tracking pages show.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderHistory;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Model\State;
use Closure;

/**
 * Views in the shape of StorefrontPages (template, title, canonical, breadcrumb, … ; never indexed). Texts are not
 * escaped here. $form is the refused form of this request: array{action, errors, input}, or array() for none; the
 * templates print its errors next to the fields and fill the fields with what was typed.
 */
final class CheckoutPages {

	/** Empty refused form. */
	public const NO_FORM = array(
		'action' => '',
		'errors' => array(),
		'input'  => array(),
	);

	/**
	 * Constructor.
	 *
	 * @param Configuration   $config   Store settings.
	 * @param StoreLinks      $links    Store URLs.
	 * @param CheckoutService $checkout Checkout of the request.
	 * @param AccountService  $accounts Customer's rows.
	 * @param CartRuleService $rules    Vouchers.
	 * @param Closure         $orders   fn(): OrderServices.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly StoreLinks $links,
		private readonly CheckoutService $checkout,
		private readonly AccountService $accounts,
		private readonly CartRuleService $rules,
		private readonly Closure $orders
	) {}

	/**
	 * Checkout page: the five steps (one shown) or all sections on one page.
	 *
	 * @param string              $asked  Step asked for (?step=).
	 * @param array<string,mixed> $form   Refused form, array() for none.
	 * @param array<string,mixed> $theirs Links of the theme's account pages: login, register, forgot, profile.
	 * @return array<string,mixed>
	 */
	public function checkout( string $asked, array $form, array $theirs ): array {
		$facts    = $this->checkout->facts();
		$done     = CheckoutRules::completed( $facts );
		$one_page = CheckoutRules::ONE_PAGE === (string) $this->config->get( 'BS_ORDER_PROCESS_TYPE', '0' );
		$step     = CheckoutRules::current_step( $asked, $done );
		$view     = self::page( 'checkout', __( 'Checkout', 'bs-store' ), $this->links->checkout(), $this->links );

		return $view + array(
			'one_page'  => $one_page,
			'step'      => $step,
			'steps'     => $this->steps( $step, $done ),
			'sections'  => $one_page ? CheckoutRules::STEPS : array( $step ),
			'available' => array_combine( CheckoutRules::STEPS, array_map( static fn( string $key ): bool => CheckoutRules::available( $key, $done ), CheckoutRules::STEPS ) ),
			'done'      => $done,
			'facts'     => $facts,
			'form'      => $form + self::NO_FORM,
			'links'     => $theirs,
			'failed'    => false,
		) + $this->cart_part( $facts ) + $this->customer_part() + $this->address_part( $form ) + $this->shipping_part( $done ) + $this->payment_part( $done );
	}

	/**
	 * Order confirmation: the order of the link (id_order + key), or the "waiting for the payment" text.
	 *
	 * @param int    $id_order Order.
	 * @param string $key      Secure key.
	 * @param bool   $pending  status=pending.
	 * @return array<string,mixed>
	 */
	public function confirmation( int $id_order, string $key, bool $pending ): array {
		$services = ( $this->orders )();
		$order    = $services->orders->find_by_key( $id_order, $key );
		$view     = self::page( 'order-confirmation', __( 'Thank you for your order', 'bs-store' ), $this->links->order_confirmation(), $this->links );

		return $view + array(
			'pending'      => $pending && null === $order,
			'order'        => null === $order ? null : OrderPresenter::present( $order ) + array( 'custom' => self::personalisation( (int) $order->get( 'id_cart' ) ) ),
			'instructions' => null === $order ? null : $services->payments->instructions( $order ),
			// Preferences → Custom Code: values for the shop's order confirmation JavaScript.
			'conversion'   => null === $order ? null : OrderConversion::variables( $order ),
			'is_guest'     => $this->checkout->is_guest() || 0 === get_current_user_id(),
			'tracking'     => $this->links->guest_tracking(),
			'account'      => $this->links->my_account( 'orders' ),
		);
	}

	/**
	 * Guest order tracking: the form, and the order once reference and email match.
	 *
	 * @param array{reference:string,email:string}|null $asked  What was typed, null before a search.
	 * @param string                                    $forgot Theme's "forgot password" page ('' when none).
	 * @return array<string,mixed>
	 */
	public function tracking( ?array $asked, string $forgot ): array {
		$order = null === $asked ? null : $this->accounts->order_by_reference( $asked['reference'], $asked['email'] );
		$view  = self::page( 'guest-tracking', __( 'Track your order', 'bs-store' ), $this->links->guest_tracking(), $this->links );
		$error = '';
		$owner = null === $order ? null : Customer::find( (int) $order->get( 'id_customer' ) );
		if ( null !== $asked && null === $order ) {
			$error = __( 'No order matches this reference and email address.', 'bs-store' );
		} elseif ( null !== $owner && 1 !== (int) $owner->get( 'is_guest' ) ) {
			// Like thirty bees: a registered customer's orders are shown in "My account" only.
			$order = null;
			$error = __( 'This order belongs to an account. Please sign in to see it.', 'bs-store' );
		}

		return $view + array(
			'asked'   => $asked ?? array(
				'reference' => '',
				'email'     => '',
			),
			'error'   => $error,
			'order'   => null === $order ? null : $this->order_part( $order ),
			'forgot'  => $forgot,
			'account' => $this->links->my_account(),
		);
	}

	/**
	 * Personalisation of the products of an order's cart, for display.
	 *
	 * @param int $id_cart Cart the order was made from.
	 * @return array<int,array{product:string,name:string,value:string}>
	 */
	private static function personalisation( int $id_cart ): array {
		global $wpdb;

		return CartService::customization_texts( array_merge( ...array_values( ( new CustomizationService( $wpdb ) )->for_cart( $id_cart ) ) ) );
	}

	/**
	 * An order for display with its status history and messages.
	 *
	 * @param Order $order Order.
	 * @return array<string,mixed>
	 */
	public function order_part( Order $order ): array {
		$services = ( $this->orders )();

		return OrderPresenter::present( $order ) + array(
			'id_order' => $order->id(),
			'history'  => self::history( $order ),
			'messages' => $services->messages->messages( $order, false ),
			'gift'     => 1 === (int) $order->get( 'gift' ) ? (string) $order->get( 'gift_message' ) : null,
			// The personalisation stays with the cart the order was made from.
			'custom'   => self::personalisation( (int) $order->get( 'id_cart' ) ),
		);
	}

	/**
	 * Status history of an order, oldest first.
	 *
	 * @param Order $order Order.
	 * @return array<int,array{date:string,state:string}>
	 */
	public static function history( Order $order ): array {
		$rows = array();
		foreach ( OrderHistory::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'orderby'  => 'id_order_history',
				'per_page' => 500,
			)
		)['rows'] as $row ) {
			$state  = OrderState::find( (int) $row->get( 'id_order_state' ) );
			$rows[] = array(
				'date'  => mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $row->get( 'date_add' ) ),
				'state' => null === $state ? '' : (string) $state->get( 'name' ),
			);
		}

		return $rows;
	}

	/**
	 * Common keys of a customer page.
	 *
	 * @param string                                    $template  Template.
	 * @param string                                    $title     Title.
	 * @param string                                    $canonical Address.
	 * @param StoreLinks                                $links     Store URLs.
	 * @param array<int,array{label:string,url:string}> $parents   Crumbs between the store and this page.
	 * @return array<string,mixed>
	 */
	public static function page( string $template, string $title, string $canonical, StoreLinks $links, array $parents = array() ): array {
		$crumbs = array_merge(
			array(
				array(
					'label' => __( 'Home', 'bs-store' ),
					'url'   => home_url( '/' ),
				),
				array(
					'label' => __( 'Shop', 'bs-store' ),
					'url'   => $links->home(),
				),
			),
			$parents,
			array(
				array(
					'label' => $title,
					'url'   => $canonical,
				),
			)
		);

		return array(
			'template'         => $template,
			'title'            => $title,
			'canonical'        => $canonical,
			'breadcrumb'       => $crumbs,
			'noindex'          => true,
			'schema'           => array(),
			'meta_title'       => '',
			'meta_description' => '',
			'image'            => 0,
			'og_type'          => 'website',
		);
	}

	/**
	 * Countries and states the address form offers.
	 *
	 * @return array{countries:array<int,array<string,mixed>>,states:array<int,array<int,string>>,default_country:int}
	 */
	public static function address_choices( Configuration $config ): array {
		$countries = array();
		foreach ( Country::paginate( self::all_active( 'name' ) )['rows'] as $country ) {
			$countries[ $country->id() ] = array(
				'name'       => (string) $country->get( 'name' ),
				'has_states' => 1 === (int) $country->get( 'contains_states' ),
				'needs_dni'  => 1 === (int) $country->get( 'need_identification_number' ),
				'zip_format' => (string) $country->get( 'zip_code_format' ),
			);
		}
		$states = array();
		foreach ( State::paginate( self::all_active( 'name' ) )['rows'] as $state ) {
			$states[ (int) $state->get( 'id_country' ) ][ $state->id() ] = (string) $state->get( 'name' );
		}

		return array(
			'countries'       => $countries,
			'states'          => array_intersect_key( $states, $countries ),
			'default_country' => (int) $config->get( 'BS_COUNTRY_DEFAULT', '0' ),
		);
	}

	/**
	 * Form values of an address (what was typed when the form was refused, else the saved address).
	 *
	 * @param Address|null        $address Saved address.
	 * @param array<string,mixed> $typed   Typed values, array() for none.
	 * @return array<string,string>
	 */
	public static function address_values( ?Address $address, array $typed ): array {
		$values = array();
		foreach ( AccountService::ADDRESS_FIELDS as $field ) {
			$values[ $field ] = array() !== $typed ? ( is_scalar( $typed[ $field ] ?? null ) ? (string) $typed[ $field ] : '' ) : ( null === $address ? '' : (string) $address->get( $field ) );
		}

		return $values;
	}

	/**
	 * An empty address form starts with the customer's name, as thirty bees does.
	 *
	 * @param array<string,string> $values   Form values.
	 * @param mixed                $customer Store customer (Model\Customer) or null.
	 * @return array<string,string>
	 */
	public static function with_name( array $values, $customer ): array {
		if ( null === $customer || '' !== $values['firstname'] . $values['lastname'] ) {
			return $values;
		}
		$values['firstname'] = (string) $customer->get( 'firstname' );
		$values['lastname']  = (string) $customer->get( 'lastname' );

		return $values;
	}

	/**
	 * Marks the carrier the cart uses; when only one carrier can deliver, it is chosen already.
	 *
	 * @param array<int,array<string,mixed>> $carriers Available carriers.
	 * @param int                            $chosen   Carrier the totals were worked out with.
	 * @param int                            $saved    Carrier saved on the cart, 0 for none.
	 * @return array<int,array<string,mixed>>
	 */
	public static function mark_chosen( array $carriers, int $chosen, int $saved ): array {
		$only = 1 === count( $carriers );

		return array_map( static fn( array $carrier ): array => $carrier + array( 'selected' => $only || ( (int) $carrier['id_carrier'] === $chosen && $saved === $chosen ) ), $carriers );
	}

	/**
	 * Steps for the progress list.
	 *
	 * @param string             $step Current step.
	 * @param array<string,bool> $done Complete steps.
	 * @return array<int,array{key:string,label:string,url:string,done:bool,current:bool,reachable:bool}>
	 */
	private function steps( string $step, array $done ): array {
		$labels = array(
			CheckoutRules::STEP_SUMMARY  => __( 'Summary', 'bs-store' ),
			CheckoutRules::STEP_LOGIN    => __( 'Sign in', 'bs-store' ),
			CheckoutRules::STEP_ADDRESS  => __( 'Address', 'bs-store' ),
			CheckoutRules::STEP_SHIPPING => __( 'Delivery', 'bs-store' ),
			CheckoutRules::STEP_PAYMENT  => __( 'Payment', 'bs-store' ),
		);
		$list   = array();
		foreach ( $labels as $key => $label ) {
			$list[] = array(
				'key'       => $key,
				'label'     => $label,
				'url'       => $this->links->checkout_step( $key ),
				'done'      => ! empty( $done[ $key ] ),
				'current'   => $key === $step,
				'reachable' => CheckoutRules::available( $key, $done ),
			);
		}

		return $list;
	}

	/**
	 * Cart lines, totals, vouchers and what blocks the order.
	 *
	 * @param array<string,mixed> $facts Facts.
	 * @return array<string,mixed>
	 */
	private function cart_part( array $facts ): array {
		$cart    = $this->checkout->cart();
		$summary = $this->checkout->carts()->summary( array(), $this->checkout->discounts() );
		$minimum = $facts['below_minimum'] && null !== $cart ? CheckoutRules::refusal_message( 'minimum', OrderPresenter::money( $this->checkout->minimum(), (int) $cart->get( 'id_currency' ) ) ) : '';

		return array(
			'summary'     => $summary,
			'vouchers'    => null === $cart ? array() : $this->rules->vouchers( $cart->id(), ! empty( $summary['prices_include_tax'] ) ),
			'offers'      => $this->rules->highlighted_for_customer( null === $this->checkout->customer() ? 0 : $this->checkout->customer()->id() ),
			'cart_errors' => array_values( array_filter( array_merge( $this->checkout->carts()->check_quantities(), array( $minimum ) ) ) ),
			'cart_url'    => $this->links->cart(),
			'shop_url'    => $this->links->home(),
		);
	}

	/**
	 * Who orders.
	 *
	 * @return array<string,mixed>
	 */
	private function customer_part(): array {
		$customer = $this->checkout->customer();

		return array(
			'customer'      => null === $customer ? null : array(
				'name'     => trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
				'email'    => (string) $customer->get( 'email' ),
				'is_guest' => $this->checkout->is_guest(),
			),
			'logged_in'     => get_current_user_id() > 0,
			'guest_enabled' => '1' === $this->config->get( 'BS_GUEST_CHECKOUT_ENABLED', '0' ),
			'newsletter'    => '0' !== $this->config->get( 'BS_CUSTOMER_NWSL', '1' ),
		);
	}

	/**
	 * Addresses: the customer's saved ones to choose from, the forms of a guest or a customer without addresses.
	 *
	 * @param array<string,mixed> $form Refused form.
	 * @return array<string,mixed>
	 */
	private function address_part( array $form ): array {
		$cart     = $this->checkout->cart();
		$customer = $this->checkout->customer();
		$guest    = $this->checkout->is_guest();
		$owner    = null === $customer ? 0 : $customer->id();
		$saved    = null === $customer || $guest ? array() : $this->accounts->addresses( $owner );
		$delivery = null === $cart ? null : $this->accounts->address( $owner, (int) $cart->get( 'id_address_delivery' ) );
		$invoice  = null === $cart ? null : $this->accounts->address( $owner, (int) $cart->get( 'id_address_invoice' ) );
		$typed    = 'address' === ( $form['action'] ?? '' ) ? (array) $form['input'] : array();
		$list     = array();
		foreach ( $saved as $address ) {
			$list[ $address->id() ] = array(
				'alias' => (string) $address->get( 'alias' ),
				'lines' => OrderPresenter::address_lines( $address ),
				'edit'  => $this->links->my_account(
					'address',
					array(
						'id_address' => $address->id(),
						'back'       => 'checkout',
					)
				),
			);
		}

		return array(
			'saved_addresses' => $list,
			'id_delivery'     => null === $delivery ? (int) array_key_first( $list ) : $delivery->id(),
			'id_invoice'      => null === $invoice ? 0 : $invoice->id(),
			'same_address'    => array() !== $typed ? ! empty( $typed['same_address'] ) : ( null === $invoice || null === $delivery || $invoice->id() === $delivery->id() ),
			'delivery'        => self::with_name( self::address_values( $guest ? $delivery : null, (array) ( $typed['delivery'] ?? array() ) ), $customer ),
			'invoice'         => self::address_values( $guest && null !== $invoice && null !== $delivery && $invoice->id() !== $delivery->id() ? $invoice : null, (array) ( $typed['invoice'] ?? array() ) ),
			'new_address'     => $this->links->my_account( 'address', array( 'back' => 'checkout' ) ),
			'choices'         => self::address_choices( $this->config ),
			'b2b'             => '1' === $this->config->get( 'BS_B2B_ENABLE', '0' ),
			'phone_required'  => '1' === $this->config->get( 'BS_ONE_PHONE_AT_LEAST', '1' ),
		);
	}

	/**
	 * Carriers with their prices and delays, gift wrapping, recyclable packaging, sending what is in stock first.
	 *
	 * @param array<string,bool> $done Complete steps.
	 * @return array<string,mixed>
	 */
	private function shipping_part( array $done ): array {
		$cart    = $this->checkout->cart();
		$ready   = null !== $cart && CheckoutRules::available( CheckoutRules::STEP_SHIPPING, $done );
		$carts   = $this->checkout->carts();
		$chosen  = $ready ? (int) $carts->totals( $this->checkout->discounts() )['id_carrier'] : 0;
		$wrapped = (float) str_replace( ',', '.', (string) $this->config->get( 'BS_GIFT_WRAPPING_PRICE', '0' ) );

		return array(
			'carriers'   => $ready ? self::mark_chosen( $carts->available_carriers( $this->checkout->discounts() ), $chosen, (int) $cart->get( 'id_carrier' ) ) : array(),
			'gift'       => array(
				'offered' => '1' === $this->config->get( 'BS_GIFT_WRAPPING', '0' ),
				'price'   => null === $cart || $wrapped <= 0 ? '' : OrderPresenter::money( $wrapped, (int) $cart->get( 'id_currency' ) ),
				'checked' => null !== $cart && 1 === (int) $cart->get( 'gift' ),
				'message' => null === $cart ? '' : (string) $cart->get( 'gift_message' ),
			),
			'recyclable' => array(
				'offered' => '1' === $this->config->get( 'BS_RECYCLABLE_PACK', '0' ),
				'checked' => null !== $cart && 1 === (int) $cart->get( 'recyclable' ),
			),
			'separate'   => array(
				'offered' => '1' === $this->config->get( 'BS_SHIP_WHEN_AVAILABLE', '0' ),
				'checked' => null !== $cart && 1 === (int) $cart->get( 'allow_seperated_package' ),
			),
		);
	}

	/**
	 * Payment methods (only once every step before payment is complete), terms of service, note.
	 *
	 * @param array<string,bool> $done Complete steps.
	 * @return array<string,mixed>
	 */
	private function payment_part( array $done ): array {
		$cart    = $this->checkout->cart();
		$methods = array();
		if ( null !== $cart && CheckoutRules::available( CheckoutRules::STEP_PAYMENT, $done ) ) {
			$services = ( $this->orders )();
			foreach ( $services->payments->available_methods( $cart, $services->orders->totals_for( $cart ) ) as $id => $method ) {
				$methods[ $id ] = array(
					'title'       => $method->title(),
					'description' => $method->description(),
				);
			}
		}
		$page = (int) $this->config->get( 'BS_CONDITIONS_CMS_ID', '0' );

		return array(
			'methods' => $methods,
			'tos'     => array(
				'required' => '1' === $this->config->get( 'BS_CONDITIONS', '1' ),
				'url'      => $page > 0 && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '',
			),
			'note'    => $this->checkout->note(),
		);
	}

	/**
	 * Paging arguments for every active row of a reference table.
	 *
	 * @param string $orderby Column.
	 * @return array<string,mixed>
	 */
	private static function all_active( string $orderby ): array {
		return array(
			'where'    => array( 'active' => 1 ),
			'orderby'  => $orderby,
			// shortcut: reference tables (244 countries, ~300 states) fit one page; raise if a shop imports more.
			'per_page' => 5000,
		);
	}
}
