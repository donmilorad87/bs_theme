<?php
/**
 * Carriers: the list and the carrier editor (general settings, locations and costs with the ranges × zones grid,
 * size / weight / group limits, summary).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\TaxRulesGroup;
use BlazingSun\Store\Model\Zone;
use BlazingSun\Store\Service\CarrierEditor;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ShippingCalculator;

/**
 * Carriers page. Saving goes through Service\CarrierEditor, which copies a carrier that orders already use.
 */
final class CarrierPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-carriers';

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
		add_action( 'admin_post_bs_store_carrier_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_carrier_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Editor fields by card: column => field spec (the spec CrudScreen uses).
	 *
	 * @return array<string,array{title:string,fields:array<string,array<string,mixed>>}>
	 */
	public static function cards(): array {
		$switch = array( 'type' => 'switch' );
		$size   = array( 'type' => 'number' );

		return array(
			'general' => array(
				'title'  => __( 'General settings', 'bs-store' ),
				'fields' => array(
					'name'  => array(
						'label' => __( 'Carrier name', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Shown to customers at checkout.', 'bs-store' ),
					),
					'delay' => array(
						'label' => __( 'Transit time', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Shown next to the carrier, for example "Delivery in 2 to 3 days".', 'bs-store' ),
					),
					'grade' => array(
						'label' => __( 'Speed grade', 'bs-store' ),
						'type'  => 'number',
						'help'  => __( 'From 0 (slowest) to 9 (fastest).', 'bs-store' ),
					),
					'logo'  => array(
						'label' => __( 'Logo', 'bs-store' ),
						'type'  => 'media',
					),
					'url'   => array(
						'label' => __( 'Tracking address', 'bs-store' ),
						'type'  => 'text',
						'help'  => __( 'Web address of the parcel tracking page; write @ where the tracking number goes, for example https://example.com/track?number=@', 'bs-store' ),
					),
				),
			),
			'costs'   => array(
				'title'  => __( 'Shipping locations and costs', 'bs-store' ),
				'fields' => array(
					'shipping_handling'  => array(
						'label' => __( 'Add handling costs', 'bs-store' ),
						'help'  => __( 'Adds the handling charges set under Shipping → Preferences.', 'bs-store' ),
					) + $switch,
					'is_free'            => array(
						'label' => __( 'Free shipping', 'bs-store' ),
						'help'  => __( 'This carrier costs nothing; the prices below are not used.', 'bs-store' ),
					) + $switch,
					'shipping_method'    => array(
						'label'   => __( 'Billing', 'bs-store' ),
						'type'    => 'select',
						'options' => array(
							ShippingCalculator::METHOD_WEIGHT => __( 'By total weight', 'bs-store' ),
							ShippingCalculator::METHOD_PRICE  => __( 'By total price', 'bs-store' ),
						),
					),
					'id_tax_rules_group' => array(
						'label'   => __( 'Tax', 'bs-store' ),
						'type'    => 'select',
						'options' => array( TaxRulesGroup::class, 'name' ),
						'empty'   => __( 'No tax', 'bs-store' ),
						'help'    => __( 'Tax rules added to the shipping cost.', 'bs-store' ),
					),
					'range_behavior'     => array(
						'label'   => __( 'When the order is outside every range', 'bs-store' ),
						'type'    => 'select',
						'options' => array(
							ShippingCalculator::OUT_OF_RANGE_HIGHEST => __( 'Charge the price of the highest range', 'bs-store' ),
							ShippingCalculator::OUT_OF_RANGE_DISABLE => __( 'Do not offer this carrier', 'bs-store' ),
						),
					),
				),
			),
			'limits'  => array(
				'title'  => __( 'Size, weight and group access', 'bs-store' ),
				'fields' => array(
					'max_width'  => array( 'label' => __( 'Maximum package width', 'bs-store' ) ) + $size,
					'max_height' => array( 'label' => __( 'Maximum package height', 'bs-store' ) ) + $size,
					'max_depth'  => array( 'label' => __( 'Maximum package depth', 'bs-store' ) ) + $size,
					'max_weight' => array(
						'label' => __( 'Maximum package weight', 'bs-store' ),
						'help'  => __( 'Sizes in the dimension unit, weight in the weight unit of the shop. 0 means no limit.', 'bs-store' ),
					) + $size,
				),
			),
			'summary' => array(
				'title'  => __( 'Summary', 'bs-store' ),
				'fields' => array(
					'position' => array(
						'label' => __( 'Position', 'bs-store' ),
						'type'  => 'number',
						'help'  => __( 'Carriers are listed from the lowest position up when they are sorted by position.', 'bs-store' ),
					),
					'active'   => array(
						'label' => __( 'Enabled', 'bs-store' ),
						'help'  => __( 'Customers can choose this carrier.', 'bs-store' ),
					) + $switch,
				),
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
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_script( 'bs-store-carrier', plugins_url( 'assets/js/admin/carrier.js', $this->plugin_file ), array(), $version, true );

		if ( 'edit' !== $action && 'new' !== $action ) {
			$bs_store = array(
				'carriers' => Carrier::paginate(
					array(
						'orderby'  => 'position',
						'per_page' => 500,
					)
				)['rows'],
				'default'  => (int) $this->config->get( 'BS_CARRIER_DEFAULT', '0' ),
				'notice'   => $this->notice(),
			);
			require dirname( $this->plugin_file ) . '/templates/admin/carriers.php';
			return;
		}

		$carrier = 'edit' === $action ? Carrier::find( $id ) : new Carrier();
		if ( null === $carrier || 1 === $carrier->get( 'deleted' ) ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$bs_store = $this->editor_data( $carrier );
		require dirname( $this->plugin_file ) . '/templates/admin/carrier.php';
	}

	/**
	 * Saves the editor.
	 */
	public function handle_save(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$id      = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$current = $id > 0 ? Carrier::find( $id ) : null;
		if ( $id > 0 && ( null === $current || 1 === $current->get( 'deleted' ) ) ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		$form    = $this->posted_form();
		$editor  = new CarrierEditor( $this->config );
		$carrier = $editor->build( $current, $form['values'] );
		$errors  = $form['errors'] + $carrier->validate();
		$grid    = CarrierEditor::ranges( $form['from'], $form['to'], $form['fees'], $form['zones'] );
		if ( '' !== $grid['error'] && 1 !== $carrier->get( 'is_free' ) ) {
			$errors['grid'] = $grid['error'];
		}

		if ( array() !== $errors || ! $editor->save( $current, $carrier, $grid['ranges'], $form['zones'], $form['groups'] ) ) {
			// An option, not a transient: with an object cache that only lives for one request a transient is gone after the redirect.
			update_option( $this->form_option(), compact( 'errors', 'id' ) + $form, false );
			$this->redirect(
				$this->url(
					$id > 0 ? array(
						'action' => 'edit',
						'id'     => $id,
					) : array( 'action' => 'new' )
				),
				'failed'
			);
		}
		$this->redirect(
			$this->url(
				array(
					'action' => 'edit',
					'id'     => $carrier->id(),
				)
			),
			'saved'
		);
	}

	/**
	 * Deletes a carrier: the row is only flagged, so orders placed with it keep it.
	 */
	public function handle_delete(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		$carrier = Carrier::find( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 );
		if ( null === $carrier ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		if ( (string) $carrier->id() === $this->config->get( 'BS_CARRIER_DEFAULT' ) ) {
			$this->redirect( $this->url(), 'is_default' );
		}
		$this->redirect( $this->url(), $carrier->delete() ? 'deleted' : 'failed' );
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
	 * Delete link of a carrier.
	 *
	 * @param int $id Carrier id.
	 */
	public static function delete_url( int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bs_store_carrier_delete',
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::SLUG
		);
	}

	/**
	 * What the editor template shows: the saved carrier, or what was typed into a refused form.
	 *
	 * @param Carrier $carrier Carrier being edited (no id for a new one).
	 * @return array<string,mixed>
	 */
	private function editor_data( Carrier $carrier ): array {
		$form = array(
			'values' => array_map( 'strval', ( $carrier->id() > 0 ? array() : array( 'position' => Carrier::next_position() ) ) + $carrier->to_array() ),
			'zones'  => $carrier->id() > 0 ? Association::ids( 'carrier_zone', 'id_carrier', $carrier->id(), 'id_zone' ) : array(),
			// A new carrier is open to every customer group, as in thirty bees.
			'groups' => $carrier->id() > 0 ? Association::ids( 'carrier_group', 'id_carrier', $carrier->id(), 'id_group' ) : array_keys( Group::options( 'name' ) ),
			'from'   => array(),
			'to'     => array(),
			'fees'   => array(),
			'errors' => array(),
		);
		foreach ( $carrier->id() > 0 ? $carrier->ranges() : array() as $i => $range ) {
			$form['from'][ $i ] = (string) $range['delimiter1'];
			$form['to'][ $i ]   = (string) $range['delimiter2'];
			foreach ( $range['prices'] as $zone_id => $price ) {
				$form['fees'][ $zone_id ][ $i ] = (string) $price;
			}
		}

		$failed = get_option( $this->form_option() );
		if ( is_array( $failed ) ) {
			// One use only: a refused form that was abandoned must not show up later.
			delete_option( $this->form_option() );
			if ( $failed['id'] === $carrier->id() ) {
				$form = $failed;
			}
		}

		return $form + array(
			'id'     => $carrier->id(),
			'cards'  => self::cards(),
			'zone'   => Zone::options( 'name' ),
			'group'  => Group::options( 'name' ),
			'unit'   => array(
				ShippingCalculator::METHOD_WEIGHT => (string) $this->config->get( 'BS_WEIGHT_UNIT', 'kg' ),
				ShippingCalculator::METHOD_PRICE  => __( 'price', 'bs-store' ),
			),
			'notice' => $this->notice(),
		);
	}

	/**
	 * The posted editor, cleaned: column values, ticked zones and groups, the grid, and the fields refused.
	 *
	 * @return array{values:array<string,string>,errors:array<string,string>,zones:int[],groups:int[],from:array<int,string>,to:array<int,string>,fees:array<int,array<int,string>>}
	 */
	private function posted_form(): array {
		$values = array();
		$errors = array();
		foreach ( self::cards() as $card ) {
			foreach ( $card['fields'] as $field => $spec ) {
				$value = $this->posted_value( $field, $spec );
				if ( null === $value ) {
					$errors[ $field ] = 'invalid';
				}
				$values[ $field ] = (string) $value;
			}
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller has run guard().
		$fees = array();
		if ( isset( $_POST['fees'] ) && is_array( $_POST['fees'] ) ) {
			foreach ( wp_unslash( $_POST['fees'] ) as $zone_id => $prices ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each price is sanitised below.
				$fees[ absint( $zone_id ) ] = is_array( $prices ) ? array_map( 'sanitize_text_field', array_values( $prices ) ) : array();
			}
		}
		$form = array(
			'values' => $values,
			'errors' => $errors,
			'zones'  => $this->posted_ids( 'zones', Zone::options( 'name' ) ),
			'groups' => $this->posted_ids( 'groups', Group::options( 'name' ) ),
			'from'   => $this->posted_list( 'range_inf' ),
			'to'     => $this->posted_list( 'range_sup' ),
			'fees'   => $fees,
		);
		// phpcs:enable

		return $form;
	}

	/**
	 * A posted field, cleaned. Null when it is not a valid value for its type.
	 *
	 * @param string              $field Column.
	 * @param array<string,mixed> $spec  Field spec.
	 */
	private function posted_value( string $field, array $spec ): ?string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller has run guard().
		if ( 'switch' === $spec['type'] ) {
			return isset( $_POST[ $field ] ) ? '1' : '0';
		}
		$raw = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) : '';
		// phpcs:enable

		return match ( $spec['type'] ) {
			'media'  => (string) absint( $raw ),
			'select' => array_key_exists( $raw, Screens::options( $spec ) ) ? $raw : null,
			'number' => self::number( $raw ),
			default  => 'url' === $field ? esc_url_raw( $raw ) : $raw,
		};
	}

	/**
	 * A typed number of 0 or more with a decimal point ('0' when left empty), or null when it is not one.
	 *
	 * @param string $raw Sanitised input.
	 */
	private static function number( string $raw ): ?string {
		$number = '' === $raw ? '0' : str_replace( ',', '.', $raw );

		return is_numeric( $number ) && (float) $number >= 0 ? $number : null;
	}

	/**
	 * A posted list of texts (one per range column), cleaned.
	 *
	 * @param string $name Field name.
	 * @return array<int,string>
	 */
	private function posted_list( string $name ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has run guard().
		$list = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST[ $name ] ) ) : array();

		return array_values( $list );
	}

	/**
	 * Ticked checkboxes of a list; anything that is not one of the choices is dropped.
	 *
	 * @param string            $name    Field name.
	 * @param array<int,string> $choices Id => label.
	 * @return int[]
	 */
	private function posted_ids( string $name, array $choices ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has run guard().
		$ids = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? array_map( 'absint', wp_unslash( $_POST[ $name ] ) ) : array();

		return array_values( array_intersect( $ids, array_keys( $choices ) ) );
	}

	/**
	 * Option keeping a refused form of the current user until it is shown again.
	 */
	private function form_option(): string {
		return 'bs_store_carrier_form_' . get_current_user_id();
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
	 * @param string $notice saved | deleted | failed | is_default.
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
			'saved'      => array(
				'type' => 'success',
				'text' => __( 'Saved.', 'bs-store' ),
			),
			'deleted'    => array(
				'type' => 'success',
				'text' => __( 'Deleted. Orders placed with this carrier still show it.', 'bs-store' ),
			),
			'is_default' => array(
				'type' => 'error',
				'text' => __( 'This is the default carrier. Choose another default carrier under Shipping → Preferences before deleting it.', 'bs-store' ),
			),
			'failed'     => array(
				'type' => 'error',
				'text' => __( 'Not saved. Check the fields marked below and try again.', 'bs-store' ),
			),
			default      => null,
		};
	}
}
