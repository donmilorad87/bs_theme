<?php
/**
 * Catalog price rules: the list and the rule editor with its condition groups.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\AttributeGroup;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Feature;
use BlazingSun\Store\Model\FeatureValue;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\Manufacturer;
use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\SpecificPriceRule;
use BlazingSun\Store\Model\Supplier;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\SpecificPriceRuleApplier;
use wpdb;

/**
 * Saving a rule writes its specific prices for every product it reaches (Service\SpecificPriceRuleApplier).
 */
final class CatalogPriceRulesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-catalog-price-rules';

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
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_price_rule_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_price_rule_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Editor fields: column => field spec (the spec CrudScreen uses). "price" is handled with the leave_base_price box.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function fields(): array {
		return array(
			'name'           => array(
				'label' => __( 'Name', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Only you see it, for example "Winter sale".', 'bs-store' ),
			),
			'id_shop'        => array(
				'label'   => __( 'Shop', 'bs-store' ),
				'type'    => 'select',
				'options' => array( Shop::class, 'name' ),
			),
			'id_currency'    => array(
				'label'   => __( 'Currency', 'bs-store' ),
				'type'    => 'select',
				'options' => array( Currency::class, 'name' ),
				'empty'   => __( 'All currencies', 'bs-store' ),
			),
			'id_country'     => array(
				'label'   => __( 'Country', 'bs-store' ),
				'type'    => 'select',
				'options' => array( Country::class, 'name' ),
				'empty'   => __( 'All countries', 'bs-store' ),
			),
			'id_group'       => array(
				'label'   => __( 'Customer group', 'bs-store' ),
				'type'    => 'select',
				'options' => array( Group::class, 'name' ),
				'empty'   => __( 'All groups', 'bs-store' ),
			),
			'from_quantity'  => array(
				'label' => __( 'From quantity', 'bs-store' ),
				'type'  => 'number',
				'help'  => __( 'The rule applies when the customer buys at least this many.', 'bs-store' ),
			),
			'price'          => array(
				'label' => __( 'Fixed price without tax', 'bs-store' ),
				'type'  => 'number',
				'help'  => __( 'Replaces the product price. Tick "Keep the product price" to only give the discount below.', 'bs-store' ),
			),
			'from'           => array(
				'label' => __( 'From', 'bs-store' ),
				'type'  => 'datetime',
				'help'  => __( 'Leave empty to start now.', 'bs-store' ),
			),
			'to'             => array(
				'label' => __( 'To', 'bs-store' ),
				'type'  => 'datetime',
				'help'  => __( 'Leave empty for no end.', 'bs-store' ),
			),
			'reduction_type' => array(
				'label'   => __( 'Discount type', 'bs-store' ),
				'type'    => 'select',
				'options' => array(
					'percentage' => __( 'Percentage', 'bs-store' ),
					'amount'     => __( 'Amount', 'bs-store' ),
				),
			),
			'reduction'      => array(
				'label' => __( 'Discount', 'bs-store' ),
				'type'  => 'number',
				'help'  => __( 'A percentage (10 = 10 %) or an amount in the rule\'s currency (the default currency when the rule is for all currencies).', 'bs-store' ),
			),
			'reduction_tax'  => array(
				'label'   => __( 'Discount amount', 'bs-store' ),
				'type'    => 'select',
				'options' => array(
					1 => __( 'Includes tax', 'bs-store' ),
					0 => __( 'Without tax', 'bs-store' ),
				),
				'help'    => __( 'Only used for an amount.', 'bs-store' ),
			),
		);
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
				'rules'  => SpecificPriceRule::paginate( array( 'per_page' => 500 ) )['rows'],
				'fields' => self::fields(),
				'notice' => $this->notice(),
			);
			require dirname( $this->plugin_file ) . '/templates/admin/price-rules.php';
			return;
		}

		$rule = 'edit' === $action ? SpecificPriceRule::find( $id ) : new SpecificPriceRule(
			array(
				'from_quantity'  => 1,
				'price'          => -1,
				'reduction_type' => 'percentage',
				'id_shop'        => (int) array_key_first( Shop::options( 'name' ) ),
			)
		);
		if ( null === $rule ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$bs_store = $this->editor_data( $rule );
		require dirname( $this->plugin_file ) . '/templates/admin/price-rule.php';
	}

	/**
	 * Saves the rule and its conditions, then writes its specific prices.
	 */
	public function handle_save(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$rule = $id > 0 ? SpecificPriceRule::find( $id ) : new SpecificPriceRule();
		if ( null === $rule ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$form = $this->posted_form();
		foreach ( $form['values'] as $field => $value ) {
			$rule->set( $field, $value );
		}
		$errors = $form['errors'] + $rule->validate();
		if ( array() === $errors && ! $rule->save() ) {
			$errors['form'] = 'invalid';
		}
		if ( array() !== $errors ) {
			// An option, not a transient: with an object cache that only lives for one request a transient is gone after the redirect.
			update_option( $this->form_option(), compact( 'errors', 'id' ) + $form, false );
			$args = $id > 0 ? array(
				'action' => 'edit',
				'id'     => $id,
			) : array( 'action' => 'new' );
			$this->redirect( self::url( $args ), 'failed' );
		}
		$applier = new SpecificPriceRuleApplier( self::db() );
		$done    = $applier->replace_conditions( $rule->id(), $form['groups'] ) && $applier->apply_rule( $rule->id() );
		$this->redirect(
			self::url(
				array(
					'action' => 'edit',
					'id'     => $rule->id(),
				)
			),
			$done ? 'saved' : 'not_applied'
		);
	}

	/**
	 * Deletes a rule with the prices it wrote.
	 */
	public function handle_delete(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		$rule = SpecificPriceRule::find( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 );
		if ( null === $rule ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$done = ( new SpecificPriceRuleApplier( self::db() ) )->delete_rule( $rule->id() ) && $rule->delete();
		$this->redirect( self::url(), $done ? 'deleted' : 'failed' );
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
	 * Delete link of a rule.
	 *
	 * @param int $id Rule id.
	 */
	public static function delete_url( int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bs_store_price_rule_delete',
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::SLUG
		);
	}

	/**
	 * What a condition can point at, by type: value => label. Attributes and feature values carry their group's name.
	 *
	 * @return array<string,array{label:string,options:array<int,string>}>
	 */
	public static function condition_choices(): array {
		$attribute_groups = AttributeGroup::options( 'name' );
		$features         = Feature::options( 'name' );
		$attributes       = array();
		// shortcut: every attribute and feature value in one select (up to 5 000 each, see ObjectModel::options); switch to a search box for bigger catalogues.
		foreach ( Attribute::paginate( array( 'per_page' => 5000 ) )['rows'] as $row ) {
			$attributes[ $row->id() ] = ( $attribute_groups[ (int) $row->get( 'id_attribute_group' ) ] ?? '' ) . ': ' . $row->get( 'name' );
		}
		$values = array();
		foreach ( FeatureValue::paginate( array( 'per_page' => 5000 ) )['rows'] as $row ) {
			$values[ $row->id() ] = ( $features[ (int) $row->get( 'id_feature' ) ] ?? '' ) . ': ' . $row->get( 'value' );
		}
		asort( $attributes );
		asort( $values );

		return array(
			'category'     => array(
				'label'   => __( 'Category', 'bs-store' ),
				'options' => Category::options( 'name' ),
			),
			'manufacturer' => array(
				'label'   => __( 'Brand', 'bs-store' ),
				'options' => Manufacturer::options( 'name' ),
			),
			'supplier'     => array(
				'label'   => __( 'Supplier', 'bs-store' ),
				'options' => Supplier::options( 'name' ),
			),
			'attribute'    => array(
				'label'   => __( 'Attribute', 'bs-store' ),
				'options' => $attributes,
			),
			'feature'      => array(
				'label'   => __( 'Feature', 'bs-store' ),
				'options' => $values,
			),
		);
	}

	/**
	 * What the editor template shows: the saved rule, or what was typed into a refused form.
	 *
	 * @param SpecificPriceRule $rule Rule being edited (no id for a new one).
	 * @return array<string,mixed>
	 */
	private function editor_data( SpecificPriceRule $rule ): array {
		$values = array();
		foreach ( array_keys( self::fields() ) as $field ) {
			$values[ $field ] = (string) $rule->get( $field );
		}
		$form = array(
			'values' => $values,
			'errors' => array(),
			'groups' => $rule->id() > 0 ? array_values( ( new SpecificPriceRuleApplier( self::db() ) )->conditions( $rule->id() ) ) : array(),
		);

		$failed = get_option( $this->form_option() );
		if ( is_array( $failed ) ) {
			// One use only: a refused form that was abandoned must not show up later.
			delete_option( $this->form_option() );
			if ( $failed['id'] === $rule->id() ) {
				$form = $failed;
			}
		}

		return $form + array(
			'id'      => $rule->id(),
			'fields'  => self::fields(),
			'choices' => self::condition_choices(),
			'notice'  => $this->notice(),
		);
	}

	/**
	 * The posted editor, cleaned: column values, the fields refused, and the condition groups.
	 *
	 * @return array{values:array<string,string>,errors:array<string,string>,groups:array<int,array<int,array{type:string,value:int}>>}
	 */
	private function posted_form(): array {
		$values = array();
		$errors = array();
		foreach ( self::fields() as $field => $spec ) {
			$value = $this->posted_value( $field, $spec );
			if ( null === $value ) {
				$errors[ $field ] = 'invalid';
			}
			$values[ $field ] = (string) $value;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has run guard().
		if ( isset( $_POST['leave_base_price'] ) ) {
			$values['price'] = '-1';
			unset( $errors['price'] );
		}
		if ( 'percentage' === $values['reduction_type'] && (float) $values['reduction'] > 100 ) {
			$errors['reduction'] = 'invalid';
		}
		if ( '' !== $values['from'] && '' !== $values['to'] && $values['to'] < $values['from'] ) {
			$errors['to'] = 'invalid';
		}

		return array(
			'values' => $values,
			'errors' => $errors,
			'groups' => $this->posted_groups(),
		);
	}

	/**
	 * A posted field, cleaned. Null when it is not a valid value for its type.
	 *
	 * @param string              $field Column.
	 * @param array<string,mixed> $spec  Field spec.
	 */
	private function posted_value( string $field, array $spec ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has run guard().
		$raw = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) : '';

		if ( 'select' === $spec['type'] ) {
			return array_key_exists( $raw, Screens::options( $spec ) ) ? $raw : null;
		}
		if ( 'datetime' === $spec['type'] ) {
			// The browser sends "2026-12-08T10:00" for a date-and-time field.
			$raw = str_replace( 'T', ' ', $raw );
			return '' === $raw || 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $raw ) ? $raw : null;
		}
		if ( 'number' === $spec['type'] ) {
			$number = '' === $raw ? '0' : str_replace( ',', '.', $raw );
			return is_numeric( $number ) && (float) $number >= 0 ? $number : null;
		}

		return $raw;
	}

	/**
	 * Posted condition groups: conditions[group][] = "type:id"; unknown types and empty choices are dropped.
	 *
	 * @return array<int,array<int,array{type:string,value:int}>>
	 */
	private function posted_groups(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every caller has run guard(); each value is checked below.
		$posted = isset( $_POST['conditions'] ) && is_array( $_POST['conditions'] ) ? wp_unslash( $_POST['conditions'] ) : array();
		$groups = array();
		foreach ( array_slice( $posted, 0, 100 ) as $conditions ) {
			$group = array();
			foreach ( is_array( $conditions ) ? array_slice( $conditions, 0, 100 ) : array() as $condition ) {
				$parts = explode( ':', sanitize_text_field( (string) $condition ), 2 );
				if ( 2 === count( $parts ) && in_array( $parts[0], SpecificPriceRuleApplier::TYPES, true ) && absint( $parts[1] ) > 0 ) {
					$group[ $parts[0] . ':' . absint( $parts[1] ) ] = array(
						'type'  => $parts[0],
						'value' => absint( $parts[1] ),
					);
				}
			}
			if ( array() !== $group ) {
				$groups[] = array_values( $group );
			}
		}

		return $groups;
	}

	/**
	 * Option keeping a refused form of the current user until it is shown again.
	 */
	private function form_option(): string {
		return 'bs_store_price_rule_form_' . get_current_user_id();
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
	 * @param string $notice saved | deleted | failed | not_applied.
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

		return match ( $code ) {
			'saved'       => array(
				'type' => 'success',
				'text' => __( 'Saved. The rule\'s prices are up to date.', 'bs-store' ),
			),
			'deleted'     => array(
				'type' => 'success',
				'text' => __( 'Deleted. Its prices are removed from the products.', 'bs-store' ),
			),
			'not_applied' => array(
				'type' => 'error',
				'text' => __( 'The rule is saved, but its prices could not be written to every product. Save it again; if this repeats, look at the store log.', 'bs-store' ),
			),
			'failed'      => array(
				'type' => 'error',
				'text' => __( 'Not saved. Check the fields marked below and try again.', 'bs-store' ),
			),
			default       => null,
		};
	}

	/**
	 * WordPress database object.
	 */
	private static function db(): wpdb {
		global $wpdb;

		return $wpdb;
	}
}
