<?php
/**
 * Cart rules (vouchers): the list and the editor with thirty bees' tabs Information, Conditions and Actions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Service\CartRuleConditions;
use BlazingSun\Store\Service\CartRuleValidator;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;
use wpdb;

/**
 * Restriction switches (country_restriction, …, product_restriction) follow the lists: a rule is limited to some
 * countries when countries are chosen. The code of an active rule is unique among active rules, whatever its case.
 */
final class CartRulesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-cart-rules';

	/** Nonce of the customer and combination searches. */
	public const SEARCH_NONCE = 'bs_store_cart_rule_search';

	/** Tab of each field, for the error marks. */
	private const TABS = array(
		'name'              => 'information',
		'code'              => 'information',
		'date_to'           => 'conditions',
		'minimum_amount'    => 'conditions',
		'product_groups'    => 'conditions',
		'reduction_percent' => 'actions',
		'reduction_amount'  => 'actions',
		'reduction_max'     => 'actions',
		'reduction_product' => 'actions',
		'gift_product'      => 'actions',
		'actions'           => 'actions',
	);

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
	 * Form handlers and the searches of the editor.
	 */
	public function register(): void {
		foreach ( array( 'save', 'delete', 'toggle' ) as $action ) {
			add_action( 'admin_post_bs_store_cart_rule_' . $action, array( $this, 'handle_' . $action ) );
		}
		add_action( 'wp_ajax_bs_store_cart_rule_customers', array( $this, 'handle_customers' ) );
		add_action( 'wp_ajax_bs_store_cart_rule_combinations', array( $this, 'handle_combinations' ) );
	}

	/**
	 * Prints the list or the editor.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		// phpcs:enable
		if ( 'edit' !== $action && 'new' !== $action ) {
			$bs_store = array(
				'rules'  => CartRule::paginate(
					array(
						'per_page' => 500,
						'orderby'  => 'priority',
					)
				)['rows'],
				'notice' => $this->notice(),
			);
			require dirname( $this->plugin_file ) . '/templates/admin/cart-rules.php';
			return;
		}
		$rule = 'edit' === $action ? CartRule::find( $id ) : $this->new_rule();
		if ( null === $rule ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_script_module( 'bs-store-cart-rule', plugins_url( 'assets/js/admin/cart-rule/bootstrap.js', $this->plugin_file ), array(), $version );
		$bs_store = $this->editor_data( $rule );
		require dirname( $this->plugin_file ) . '/templates/admin/cart-rule.php';
	}

	/**
	 * Saves the rule and its conditions.
	 */
	public function handle_save(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$rule = $id > 0 ? CartRule::find( $id ) : new CartRule();
		if ( null === $rule ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$form = array(
			'values'     => $this->posted_values(),
			'conditions' => $this->posted_conditions(),
		);
		foreach ( self::restriction_flags( $form['conditions'] ) + $form['values'] as $field => $value ) {
			$rule->set( $field, $value );
		}
		$errors = $this->errors( $rule ) + array_map( static fn(): string => __( 'This value is not valid.', 'bs-store' ), $rule->validate() );
		if ( array() === $errors && ! $rule->save() ) {
			$errors['name'] = __( 'The rule could not be saved. Please try again.', 'bs-store' );
		}
		if ( array() !== $errors ) {
			// An option, not a transient: with an object cache that only lives for one request a transient is gone after the redirect.
			update_option( $this->form_option(), compact( 'errors', 'id' ) + $form, false );
			$this->redirect(
				self::url(
					$id > 0 ? array(
						'action' => 'edit',
						'id'     => $id,
					) : array( 'action' => 'new' )
				),
				'failed'
			);
		}
		$done = ( new CartRuleConditions( self::db() ) )->save( $rule->id(), $form['conditions'] );
		$this->redirect(
			self::url(
				array(
					'action' => 'edit',
					'id'     => $rule->id(),
				)
			),
			$done ? 'saved' : 'failed'
		);
	}

	/**
	 * Deletes a rule with its conditions and takes it out of the carts.
	 */
	public function handle_delete(): void {
		$rule = $this->posted_rule();
		$done = ( new CartRuleConditions( self::db() ) )->delete( $rule->id() ) && $rule->delete();
		$this->redirect( self::url(), $done ? 'deleted' : 'failed' );
	}

	/**
	 * Switches a rule on or off from the list.
	 */
	public function handle_toggle(): void {
		$rule = $this->posted_rule();
		$rule->set( 'active', 1 - (int) $rule->get( 'active' ) );
		if ( 1 === (int) $rule->get( 'active' ) && $this->code_taken( (string) $rule->get( 'code' ), $rule->id() ) ) {
			$this->redirect( self::url(), 'code_taken' );
		}
		$this->redirect( self::url(), $rule->save() ? 'saved' : 'failed' );
	}

	/**
	 * Customer search for the "Limit to a single customer" picker: ?q=text → [{id, name, reference: e-mail}].
	 */
	public function handle_customers(): void {
		$term = $this->search_term();
		$like = '%' . self::db()->esc_like( $term ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = self::db()->get_results( self::db()->prepare( 'SELECT id_customer, firstname, lastname, email FROM %i WHERE deleted = 0 AND (firstname LIKE %s OR lastname LIKE %s OR email LIKE %s OR id_customer = %d) ORDER BY lastname, firstname LIMIT 20', Customer::table(), $like, $like, $like, (int) $term ), ARRAY_A );
		wp_send_json_success(
			array_map(
				static fn( array $row ): array => array(
					'id'        => (int) $row['id_customer'],
					'name'      => trim( $row['firstname'] . ' ' . $row['lastname'] ),
					'reference' => (string) $row['email'],
				),
				is_array( $rows ) ? $rows : array()
			)
		);
	}

	/**
	 * Combinations of a product for the free gift: ?id_product=n → [{id, name}].
	 */
	public function handle_combinations(): void {
		$this->search_term();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in search_term().
		$id   = isset( $_GET['id_product'] ) ? absint( wp_unslash( $_GET['id_product'] ) ) : 0;
		$list = array();
		foreach ( self::combination_options( $id ) as $value => $label ) {
			$list[] = array(
				'id'   => $value,
				'name' => $label,
			);
		}
		wp_send_json_success( $list );
	}

	/**
	 * Address of the page.
	 *
	 * @param array<string,int|string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Delete or toggle link of a rule.
	 *
	 * @param string $action delete | toggle.
	 * @param int    $id     Rule id.
	 */
	public static function action_url( string $action, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bs_store_cart_rule_' . $action,
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::SLUG
		);
	}

	/**
	 * Combinations of a product: id => "Group: value, Group: value".
	 *
	 * @param int $id_product Product.
	 * @return array<int,string>
	 */
	public static function combination_options( int $id_product ): array {
		if ( $id_product <= 0 ) {
			return array();
		}
		$products = new ProductRepository( self::db() );
		$names    = array();
		foreach ( $products->attribute_values( $id_product ) as $value ) {
			$names[ $value['id_attribute'] ] = $value['group_name'] . ': ' . $value['name'];
		}
		$options = array();
		foreach ( $products->combinations( $id_product ) as $combination ) {
			$parts = array_map( static fn( int $id ): string => $names[ $id ] ?? '#' . $id, $combination['attributes'] );

			$options[ (int) $combination['id_product_attribute'] ] = array() === $parts ? '#' . $combination['id_product_attribute'] : implode( ', ', $parts );
		}

		return $options;
	}

	/**
	 * The attributes of the customer search box (the product picker's script with another address).
	 */
	public static function customer_picker_attributes(): string {
		return sprintf(
			'data-bs-store-picker data-bs-store-picker-single="1" data-bs-store-picker-exclude="0" data-bs-store-picker-url="%s" data-bs-store-picker-nonce="%s" data-bs-store-picker-empty="%s"',
			esc_url( admin_url( 'admin-ajax.php?action=bs_store_cart_rule_customers' ) ),
			esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ),
			esc_attr__( 'No customers found.', 'bs-store' )
		);
	}

	/**
	 * A new rule with thirty bees' defaults: valid from now for a month, one use, the default currency.
	 */
	private function new_rule(): CartRule {
		$currency = (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' );
		$now      = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local time, as the rule dates are stored.

		return new CartRule(
			array(
				'date_from'               => gmdate( 'Y-m-d H:i:00', $now ),
				'date_to'                 => gmdate( 'Y-m-d H:i:00', $now + MONTH_IN_SECONDS ),
				'minimum_amount_currency' => $currency,
				'reduction_currency'      => $currency,
				'reduction_max_currency'  => $currency,
			)
		);
	}

	/**
	 * What the editor template shows: the saved rule, or what was typed into a refused form.
	 *
	 * @param CartRule $rule Rule being edited (no id for a new one).
	 * @return array<string,mixed>
	 */
	private function editor_data( CartRule $rule ): array {
		$values = array();
		foreach ( array_keys( CartRule::definition()['fields'] ) as $field ) {
			$values[ $field ] = (string) $rule->get( $field );
		}
		$form   = array(
			'values'     => $values,
			'conditions' => ( new CartRuleConditions( self::db() ) )->load( $rule->id() ),
			'errors'     => array(),
		);
		$failed = get_option( $this->form_option() );
		if ( is_array( $failed ) ) {
			// One use only: a refused form that was abandoned must not show up later.
			delete_option( $this->form_option() );
			if ( $failed['id'] === $rule->id() ) {
				$form = array(
					'values'     => array_map( 'strval', $failed['values'] ) + $values,
					'conditions' => $failed['conditions'],
					'errors'     => $failed['errors'],
				);
			}
		}

		return $form + array(
			'id'         => $rule->id(),
			'tab_errors' => $this->errors_by_tab( $form['errors'] ),
			'options'    => CartRuleOptions::all( $rule->id(), '1' === $this->config->get( 'BS_MULTISHOP_FEATURE_ACTIVE', '0' ) ),
			'labels'     => $this->labels( $form['values'], $form['conditions'] ),
			'notice'     => $this->notice(),
		);
	}

	/**
	 * Names shown for what the pickers hold: the customer, the products and the gift's combinations.
	 *
	 * @param array<string,string> $values     Field values.
	 * @param array<string,mixed>  $conditions Conditions.
	 * @return array<string,mixed>
	 */
	private function labels( array $values, array $conditions ): array {
		$products = new ProductRepository( self::db() );
		$customer = (int) $values['id_customer'] > 0 ? Customer::find( (int) $values['id_customer'] ) : null;
		$groups   = array();
		foreach ( (array) $conditions['product_groups'] as $index => $group ) {
			$ids = array();
			foreach ( $group['rules'] as $rule ) {
				$ids = 'products' === $rule['type'] ? array_merge( $ids, $rule['values'] ) : $ids;
			}
			$groups[ $index ] = $products->labels( $ids );
		}

		return array(
			'customer'       => null === $customer ? array() : array(
				array(
					'id'        => $customer->id(),
					'name'      => trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
					'reference' => (string) $customer->get( 'email' ),
				),
			),
			'product'        => $products->labels( array( (int) $values['reduction_product'] ) ),
			'gift'           => $products->labels( array( (int) $values['gift_product'] ) ),
			'combinations'   => self::combination_options( (int) $values['gift_product'] ),
			'group_products' => $groups,
		);
	}

	/**
	 * The rule's own columns from the posted form, cleaned.
	 *
	 * @return array<string,string>
	 */
	private function posted_values(): array {
		$text   = fn( string $name ): string => $this->posted_text( $name );
		$number = fn( string $name ): string => (string) ( ProductFields::decimal( $this->posted_text( $name ) ) ?? -1 );
		$flag   = fn( string $name ): string => '1' === $this->posted_text( $name ) ? '1' : '0';
		$values = array(
			'name'                               => $text( 'name' ),
			'description'                        => sanitize_textarea_field( $this->posted_text( 'description', false ) ),
			'code'                               => trim( $text( 'code' ) ),
			'highlight'                          => $flag( 'highlight' ),
			'partial_use'                        => $flag( 'partial_use' ),
			'priority'                           => (string) absint( $text( 'priority' ) ),
			'active'                             => $flag( 'active' ),
			'id_customer'                        => (string) ( $this->posted_ids( 'id_customer' )[0] ?? 0 ),
			'date_from'                          => $this->posted_date( 'date_from' ),
			'date_to'                            => $this->posted_date( 'date_to' ),
			'minimum_amount'                     => $number( 'minimum_amount' ),
			'minimum_amount_currency'            => (string) absint( $text( 'minimum_amount_currency' ) ),
			'minimum_amount_tax'                 => $flag( 'minimum_amount_tax' ),
			'minimum_amount_shipping'            => $flag( 'minimum_amount_shipping' ),
			'minimum_amount_product_restriction' => $flag( 'minimum_amount_product_restriction' ),
			'quantity'                           => (string) absint( $text( 'quantity' ) ),
			'quantity_per_user'                  => (string) absint( $text( 'quantity_per_user' ) ),
			'cart_rule_restriction'              => $flag( 'cart_rule_restriction' ),
			'free_shipping'                      => $flag( 'free_shipping' ),
			'reduction_currency'                 => (string) absint( $text( 'reduction_currency' ) ),
			'reduction_tax'                      => $flag( 'reduction_tax' ),
			'reduction_max'                      => $number( 'reduction_max' ),
			'reduction_max_currency'             => (string) absint( $text( 'reduction_max_currency' ) ),
			'reduction_max_tax'                  => $flag( 'reduction_max_tax' ),
		);

		return $values + $this->posted_actions( $number );
	}

	/**
	 * The discount and the gift from the Actions tab.
	 *
	 * @param callable $number Reads a posted number (-1 when it is not one).
	 * @return array<string,string>
	 */
	private function posted_actions( callable $number ): array {
		$discount = $this->posted_text( 'apply_discount' );
		$apply_to = $this->posted_text( 'apply_to' );
		$gift     = '1' === $this->posted_text( 'send_gift' ) ? ( $this->posted_ids( 'gift_product' )[0] ?? 0 ) : 0;
		$product  = match ( $apply_to ) {
			'product'  => $this->posted_ids( 'reduction_product' )[0] ?? -99,
			'cheapest' => CartRule::APPLY_CHEAPEST,
			'selected' => CartRule::APPLY_SELECTED,
			default    => CartRule::APPLY_ORDER,
		};

		return array(
			'reduction_percent'      => 'percent' === $discount ? $number( 'reduction_percent' ) : '0',
			'reduction_amount'       => 'amount' === $discount ? $number( 'reduction_amount' ) : '0',
			'reduction_product'      => 'off' === $discount ? '0' : (string) $product,
			'gift_product'           => (string) $gift,
			'gift_product_attribute' => (string) ( $gift > 0 ? absint( $this->posted_text( 'gift_product_attribute' ) ) : 0 ),
		);
	}

	/**
	 * The conditions from the Conditions tab.
	 *
	 * @return array<string,mixed>
	 */
	private function posted_conditions(): array {
		return array(
			'groups'         => $this->posted_ids( 'groups' ),
			'countries'      => $this->posted_ids( 'countries' ),
			'carriers'       => $this->posted_ids( 'carriers' ),
			'shops'          => $this->posted_ids( 'shops' ),
			'combinable'     => '1' === $this->posted_text( 'cart_rule_restriction' ) ? $this->posted_ids( 'combinable' ) : array(),
			'product_groups' => $this->posted_product_groups(),
		);
	}

	/**
	 * Posted product selection groups: product_groups[n][quantity], [products][], [categories][], … and [remove].
	 * A group without any chosen item is dropped.
	 *
	 * @return array<int,array{quantity:int,rules:array<int,array{type:string,values:int[]}>}>
	 */
	private function posted_product_groups(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every caller has run guard(); each value is cast below.
		$posted = isset( $_POST['product_groups'] ) && is_array( $_POST['product_groups'] ) ? wp_unslash( $_POST['product_groups'] ) : array();
		$groups = array();
		foreach ( array_slice( $posted, 0, CartRuleConditions::MAX_ITEMS ) as $group ) {
			if ( ! is_array( $group ) || ! empty( $group['remove'] ) ) {
				continue;
			}
			$rules = array();
			foreach ( CartRuleValidator::TYPES as $type ) {
				$values = array_values( array_unique( array_filter( array_map( 'absint', is_array( $group[ $type ] ?? null ) ? array_filter( $group[ $type ], 'is_scalar' ) : array() ) ) ) );
				if ( array() !== $values ) {
					$rules[] = array(
						'type'   => $type,
						'values' => array_slice( $values, 0, CartRuleConditions::MAX_ITEMS ),
					);
				}
			}
			if ( array() !== $rules ) {
				$groups[] = array(
					'quantity' => max( 1, absint( is_scalar( $group['quantity'] ?? null ) ? $group['quantity'] : 1 ) ),
					'rules'    => $rules,
				);
			}
		}

		return $groups;
	}

	/**
	 * The restriction switches that follow the condition lists.
	 *
	 * @param array<string,mixed> $conditions Conditions.
	 * @return array<string,int>
	 */
	private static function restriction_flags( array $conditions ): array {
		return array(
			'group_restriction'   => array() === $conditions['groups'] ? 0 : 1,
			'country_restriction' => array() === $conditions['countries'] ? 0 : 1,
			'carrier_restriction' => array() === $conditions['carriers'] ? 0 : 1,
			'shop_restriction'    => array() === $conditions['shops'] ? 0 : 1,
			'product_restriction' => array() === $conditions['product_groups'] ? 0 : 1,
		);
	}

	/**
	 * What the form refuses beyond the model's own checks.
	 *
	 * @param CartRule $rule Rule with the posted values.
	 * @return array<string,string> Field => message.
	 */
	private function errors( CartRule $rule ): array {
		$percent = (float) $rule->get( 'reduction_percent' );
		$target  = (int) $rule->get( 'reduction_product' );
		$checks  = array(
			'code'              => (int) $rule->get( 'active' ) === 1 && $this->code_taken( (string) $rule->get( 'code' ), $rule->id() ) ? __( 'Another active cart rule already has this code.', 'bs-store' ) : '',
			'date_to'           => '' === (string) $rule->get( 'date_from' ) || '' === (string) $rule->get( 'date_to' ) || $rule->get( 'date_to' ) < $rule->get( 'date_from' ) ? __( 'Fill in both dates; the end must come after the start.', 'bs-store' ) : '',
			'minimum_amount'    => (float) $rule->get( 'minimum_amount' ) < 0 ? __( 'Type a number of 0 or more.', 'bs-store' ) : '',
			'reduction_percent' => $percent < 0 || $percent > 100 ? __( 'Type a percentage between 0 and 100.', 'bs-store' ) : '',
			'reduction_amount'  => (float) $rule->get( 'reduction_amount' ) < 0 ? __( 'Type an amount of 0 or more.', 'bs-store' ) : '',
			'reduction_max'     => (float) $rule->get( 'reduction_max' ) < 0 ? __( 'Type an amount of 0 or more.', 'bs-store' ) : '',
			'reduction_product' => $this->target_error( $rule, $target, $percent ),
			'gift_product'      => $this->gift_error( $rule ),
			'actions'           => 0 === (int) $rule->get( 'free_shipping' ) && $percent <= 0 && (float) $rule->get( 'reduction_amount' ) <= 0 && 0 === (int) $rule->get( 'gift_product' ) ? __( 'Choose at least one action: free shipping, a discount or a free gift.', 'bs-store' ) : '',
		);

		return array_filter( $checks );
	}

	/**
	 * What is wrong with the free gift, '' when nothing: a product, and one of its combinations when it has some.
	 *
	 * @param CartRule $rule Rule.
	 */
	private function gift_error( CartRule $rule ): string {
		$product = (int) $rule->get( 'gift_product' );
		if ( '1' === $this->posted_text( 'send_gift' ) && 0 === $product ) {
			return __( 'Choose the product to give.', 'bs-store' );
		}
		$combinations = self::combination_options( $product );
		$chosen       = (int) $rule->get( 'gift_product_attribute' );
		if ( ( array() === $combinations && 0 !== $chosen ) || ( array() !== $combinations && ! isset( $combinations[ $chosen ] ) ) ) {
			return __( 'Choose one of the gift product\'s combinations.', 'bs-store' );
		}

		return '';
	}

	/**
	 * What is wrong with "Apply a discount to", '' when nothing.
	 *
	 * @param CartRule $rule    Rule.
	 * @param int      $target  reduction_product.
	 * @param float    $percent reduction_percent.
	 */
	private function target_error( CartRule $rule, int $target, float $percent ): string {
		if ( -99 === $target ) {
			return __( 'Choose the product the discount is for.', 'bs-store' );
		}
		if ( $target < 0 && $percent <= 0 ) {
			return __( 'The cheapest product and the selected products can only get a percentage.', 'bs-store' );
		}
		if ( $target < 0 && 0 === (int) $rule->get( 'product_restriction' ) ) {
			return __( 'Add a product selection on the Conditions tab first.', 'bs-store' );
		}

		return '';
	}

	/**
	 * Whether another active rule has this code (case-insensitive).
	 *
	 * @param string $code Code.
	 * @param int    $id   The rule itself, 0 for a new one.
	 */
	private function code_taken( string $code, int $id ): bool {
		if ( '' === $code ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		return (int) self::db()->get_var( self::db()->prepare( 'SELECT COUNT(*) FROM %i WHERE active = 1 AND LOWER(code) = LOWER(%s) AND id_cart_rule <> %d', CartRule::table(), $code, $id ) ) > 0;
	}

	/**
	 * Errors grouped by tab.
	 *
	 * @param array<string,string> $errors Field => message.
	 * @return array<string,array<string,string>>
	 */
	private function errors_by_tab( array $errors ): array {
		$by_tab = array();
		foreach ( $errors as $field => $message ) {
			$by_tab[ self::TABS[ $field ] ?? 'information' ][ $field ] = $message;
		}

		return $by_tab;
	}

	/**
	 * A posted text field, cleaned ('' when missing).
	 *
	 * @param string $name     Field name.
	 * @param bool   $one_line True for sanitize_text_field(), false to keep line breaks (cleaned by the caller).
	 */
	private function posted_text( string $name, bool $one_line = true ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every caller has run guard(); cleaned below or by the caller.
		$raw = isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? (string) wp_unslash( $_POST[ $name ] ) : '';

		return $one_line ? sanitize_text_field( $raw ) : $raw;
	}

	/**
	 * Posted list of ids.
	 *
	 * @param string $name Field name.
	 * @return int[]
	 */
	private function posted_ids( string $name ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every caller has run guard(); only scalars are kept, each cast with absint().
		$raw = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? array_map( 'absint', array_filter( wp_unslash( $_POST[ $name ] ), 'is_scalar' ) ) : array();

		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) ), 0, CartRuleConditions::MAX_ITEMS );
	}

	/**
	 * Posted date and time ("2026-12-08T10:00" from the browser), '' when it is not one.
	 *
	 * @param string $name Field name.
	 */
	private function posted_date( string $name ): string {
		$raw = str_replace( 'T', ' ', $this->posted_text( $name ) );

		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $raw ) ? substr( $raw . ':00', 0, 19 ) : '';
	}

	/**
	 * The rule named by a list link, after the capability and nonce checks.
	 */
	private function posted_rule(): CartRule {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		$rule = CartRule::find( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 );
		if ( null === $rule ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return $rule;
	}

	/**
	 * The search term of an AJAX search, after the capability and nonce checks.
	 */
	private function search_term(): string {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		return isset( $_GET['q'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['q'] ) ), 0, 100 ) : '';
	}

	/**
	 * Option keeping a refused form of the current user until it is shown again.
	 */
	private function form_option(): string {
		return 'bs_store_cart_rule_form_' . get_current_user_id();
	}

	/**
	 * Stops the request unless the user may manage the store and sent a valid nonce.
	 */
	private function guard(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
	}

	/**
	 * Redirects with a notice code and ends the request.
	 *
	 * @param string $url    Target address.
	 * @param string $notice saved | deleted | failed | code_taken.
	 */
	private function redirect( string $url, string $notice ): never {
		wp_safe_redirect( add_query_arg( 'bs_store_notice', $notice, $url ) );
		exit;
	}

	/**
	 * Notice for the code a redirect left in the address.
	 *
	 * @return array{type:string,text:string}|null
	 */
	private function notice(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of four fixed messages.
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		$text = match ( $code ) {
			'saved'      => __( 'Saved.', 'bs-store' ),
			'deleted'    => __( 'Deleted. The rule is also taken out of the carts that held it.', 'bs-store' ),
			'code_taken' => __( 'Not switched on: another active cart rule already has this code.', 'bs-store' ),
			'failed'     => __( 'Not saved. Check the fields marked below and try again.', 'bs-store' ),
			default      => '',
		};

		return '' === $text ? null : array(
			'type' => in_array( $code, array( 'saved', 'deleted' ), true ) ? 'success' : 'error',
			'text' => $text,
		);
	}

	/**
	 * WordPress database object.
	 */
	private static function db(): wpdb {
		global $wpdb;

		return $wpdb;
	}
}
