<?php
/**
 * Products: the list and the product editor, one form split into tabs (Admin\Pages\ProductTabs).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\ProductTabs\TabInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\AdminKpis;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductDuplicator;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\SpecificPriceRuleApplier;

/**
 * Products page. The tabs are the classes in ProductTabs/ that implement TabInterface; see that interface for the save order.
 */
final class ProductPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-products';

	/** The tab a new product is saved from before the other tabs open. */
	public const FIRST_TAB = 'information';

	/** Nonce action of the product search used by the pickers (accessories, packs, specific prices, cart rules). */
	public const SEARCH_NONCE = 'bs_store_product_search';

	/**
	 * Refused input being shown again, or null when the editor shows the saved product.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $old = null;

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
	 * Form handlers, the product search and the bulk actions of the list.
	 */
	public function register(): void {
		foreach ( array( 'save', 'delete', 'duplicate', 'toggle' ) as $action ) {
			add_action( 'admin_post_bs_store_product_' . $action, array( $this, 'handle_' . $action ) );
		}
		add_action( 'wp_ajax_bs_store_product_search', array( $this, 'handle_search' ) );
		// A tab with handlers of its own (forms that save without the product's Save) registers them here.
		foreach ( $this->tabs() as $tab ) {
			if ( method_exists( $tab, 'register' ) ) {
				$tab->register();
			}
		}
		// The hook of a page outside the menu is admin_page_<slug>; it runs before any output, so the bulk handler can redirect.
		add_action( 'load-admin_page_' . self::SLUG, array( $this, 'handle_bulk' ) );
	}

	/**
	 * The editor's tabs in position order.
	 *
	 * @return TabInterface[]
	 */
	public function tabs(): array {
		$tabs    = array();
		$files   = glob( __DIR__ . '/ProductTabs/*.php' );
		$classes = array();
		foreach ( false === $files ? array() : $files as $file ) {
			$classes[] = __NAMESPACE__ . '\\ProductTabs\\' . basename( $file, '.php' );
		}
		/**
		 * Store extensions (BS Booking) add tabs to the product editor: class names implementing TabInterface.
		 *
		 * @param string[] $classes Tab classes.
		 */
		foreach ( (array) apply_filters( 'bs_store_product_tabs', $classes ) as $class ) {
			if ( is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, TabInterface::class ) ) {
				$tabs[] = new $class( $this->config );
			}
		}
		usort( $tabs, static fn( TabInterface $a, TabInterface $b ): int => $a->position() <=> $b->position() );

		return $tabs;
	}

	/**
	 * Value a tab shows in a field: the refused input when a refused form is shown again, else the saved value.
	 * A field missing from a refused form (an unticked box) gives '' or, for a list, an empty array.
	 *
	 * @param string $field Posted field name.
	 * @param mixed  $saved Saved value.
	 * @return mixed
	 */
	public static function old( string $field, $saved ) {
		if ( null === self::$old ) {
			return $saved;
		}

		return self::$old[ $field ] ?? ( is_array( $saved ) ? array() : '' );
	}

	/**
	 * Error messages for columns a tab has set: column => sentence, for the columns the model refuses.
	 *
	 * @param Product              $product Product with the tab's columns set.
	 * @param array<string,string> $labels  Column => field label.
	 * @return array<string,string>
	 */
	public static function column_errors( Product $product, array $labels ): array {
		$errors = array();
		foreach ( array_intersect_key( $product->validate(), $labels ) as $column => $code ) {
			$errors[ $column ] = match ( $code ) {
				/* translators: %s: field label. */
				'required' => sprintf( __( '%s is required.', 'bs-store' ), $labels[ $column ] ),
				/* translators: %s: field label. */
				'too_long' => sprintf( __( '%s is too long.', 'bs-store' ), $labels[ $column ] ),
				/* translators: %s: field label. */
				default    => sprintf( __( '%s is not valid.', 'bs-store' ), $labels[ $column ] ),
			};
		}

		return $errors;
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
	 * Address of a row action (delete, duplicate, toggle), with its nonce.
	 *
	 * @param string $action delete | duplicate | toggle.
	 * @param int    $id     Product id.
	 */
	public static function action_url( string $action, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bs_store_product_' . $action,
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::SLUG
		);
	}

	/**
	 * What a product picker needs: the address and nonce of the search, as data-* attributes for its container.
	 * Other screens can print ProductFields::picker() and load assets/js/admin/product/classes/ProductPicker.js.
	 */
	public static function picker_attributes(): string {
		return sprintf(
			'data-bs-store-picker data-bs-store-picker-url="%s" data-bs-store-picker-nonce="%s" data-bs-store-picker-empty="%s"',
			esc_url( admin_url( 'admin-ajax.php?action=bs_store_product_search' ) ),
			esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ),
			esc_attr__( 'No products found.', 'bs-store' )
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
		wp_enqueue_script_module( 'bs-store-product', plugins_url( 'assets/js/admin/product/bootstrap.js', $this->plugin_file ), array(), $version );

		if ( 'edit' !== $action && 'new' !== $action ) {
			$table = new ProductListTable( new ProductRepository( $this->wpdb() ), $this->config );
			$table->prepare_items();
			$bs_store = array(
				'table'  => $table,
				'notice' => $this->notice(),
				'kpis'   => AdminKpis::for_site()->products(),
			);
			require dirname( $this->plugin_file ) . '/templates/admin/products.php';
			return;
		}

		$product = 'edit' === $action ? Product::find( $id ) : new Product();
		if ( null === $product ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$errors   = $this->take_refused( $product->id() );
		$bs_store = array(
			'product' => $product,
			'tabs'    => $this->tabs(),
			'errors'  => $errors,
			'notice'  => $this->notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/product.php';
		self::$old = null;
	}

	/**
	 * Saves the editor: every tab's save(), the product row once, then every tab's after_save().
	 */
	public function handle_save(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(); each tab sanitises its own fields.
		$input   = wp_unslash( $_POST );
		$id      = absint( $input['id'] ?? 0 );
		$product = $id > 0 ? Product::find( $id ) : new Product();
		if ( null === $product ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$tab  = sanitize_key( (string) ( $input['tab'] ?? self::FIRST_TAB ) );
		$tabs = array_filter( $this->tabs(), static fn( TabInterface $t ): bool => $id > 0 || self::FIRST_TAB === $t->slug() );

		$errors = $this->run_tabs( $tabs, $product, $input, 'save' );
		if ( array() === $errors && ! $product->save() ) {
			$errors[ self::FIRST_TAB ]['form'] = __( 'The product could not be saved. Check the fields and try again.', 'bs-store' );
		}
		if ( array() === $errors ) {
			$errors = $this->run_tabs( $tabs, $product, $input, 'after_save' );
		}
		if ( array() === $errors ) {
			// After every tab: the catalog price rules look at the categories, brand and features just saved.
			global $wpdb;
			( new SpecificPriceRuleApplier( $wpdb ) )->apply_to_product( $product->id() );
		}

		if ( array() !== $errors ) {
			// An option, not a transient: with an object cache that only lives for one request a transient is gone after the redirect.
			update_option(
				$this->form_option(),
				array(
					'id'     => $product->id(),
					'input'  => $input,
					'errors' => $errors,
				),
				false
			);
			$args = $product->id() > 0 ? array(
				'action' => 'edit',
				'id'     => $product->id(),
			) : array( 'action' => 'new' );
			$this->redirect( self::url( $args ) . '#' . (string) array_key_first( $errors ), 'failed' );
		}
		if ( '1' !== (string) ( $input['stay'] ?? '' ) ) {
			$this->redirect( self::url(), 'saved' );
		}
		$this->redirect(
			self::url(
				array(
					'action' => 'edit',
					'id'     => $product->id(),
				)
			) . '#' . $tab,
			'saved'
		);
	}

	/**
	 * Deletes a product and its rows.
	 */
	public function handle_delete(): void {
		$this->guard();
		$product = $this->requested_product();
		$this->redirect( self::url(), $product->delete() ? 'deleted' : 'failed' );
	}

	/**
	 * Copies a product and opens the list (the copy is switched off, as in thirty bees).
	 */
	public function handle_duplicate(): void {
		$this->guard();
		$copy = ( new ProductDuplicator( $this->wpdb() ) )->duplicate( $this->requested_product()->id() );
		$this->redirect( self::url(), $copy['complete'] ? 'duplicated' : 'failed' );
	}

	/**
	 * Switches a product on or off from the list.
	 */
	public function handle_toggle(): void {
		$this->guard();
		$product = $this->requested_product();
		$product->set( 'active', 1 === $product->get( 'active' ) ? 0 : 1 );
		$this->redirect( wp_get_referer() ? wp_get_referer() : self::url(), $product->save() ? 'saved' : 'failed' );
	}

	/**
	 * Bulk enable / disable / delete from the list (checked rows, nonce of the list table).
	 */
	public function handle_bulk(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only decides whether this is a bulk request; the nonce is checked below.
		$action = isset( $_REQUEST['action'] ) && '-1' !== $_REQUEST['action'] ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( '' === $action && isset( $_REQUEST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action2'] ) );
		}
		$ids = isset( $_REQUEST['product'] ) && is_array( $_REQUEST['product'] ) ? array_map( 'absint', wp_unslash( $_REQUEST['product'] ) ) : array();
		// phpcs:enable
		if ( ! in_array( $action, array( 'enable', 'disable', 'delete' ), true ) || array() === $ids ) {
			return;
		}
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bulk-' . ProductListTable::PLURAL );

		$done = true;
		foreach ( array_slice( array_unique( $ids ), 0, 500 ) as $id ) {
			$product = Product::find( $id );
			if ( null === $product ) {
				continue;
			}
			if ( 'delete' === $action ) {
				$done = $product->delete() && $done;
				continue;
			}
			$product->set( 'active', 'enable' === $action ? 1 : 0 );
			$done = $product->save() && $done;
		}
		$this->redirect( self::url(), $done ? ( 'delete' === $action ? 'deleted' : 'saved' ) : 'failed' );
	}

	/**
	 * Product search for the pickers: ?q=text&exclude[]=id → [{id, name, reference}].
	 */
	public function handle_search(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );
		$term    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$exclude = isset( $_GET['exclude'] ) && is_array( $_GET['exclude'] ) ? array_map( 'absint', wp_unslash( $_GET['exclude'] ) ) : array();
		if ( mb_strlen( $term ) < 2 && ! ctype_digit( $term ) ) {
			wp_send_json_success( array() );
		}
		wp_send_json_success( ( new ProductRepository( $this->wpdb() ) )->search( $term, 20, $exclude ) );
	}

	/**
	 * Runs one step of every tab and collects the errors by tab.
	 *
	 * @param TabInterface[]      $tabs    Tabs.
	 * @param Product             $product Product.
	 * @param array<string,mixed> $input   Posted form.
	 * @param string              $step    save | after_save.
	 * @return array<string,array<string,string>> Tab slug => field => message.
	 */
	private function run_tabs( array $tabs, Product $product, array $input, string $step ): array {
		$errors = array();
		foreach ( $tabs as $tab ) {
			$found = 'save' === $step ? $tab->save( $product, $input ) : $tab->after_save( $product, $input );
			if ( array() !== $found ) {
				$errors[ $tab->slug() ] = $found;
			}
		}
		// A column no tab checked but the model still refuses: shown on the first tab.
		if ( 'save' === $step && array() === $errors && array() !== $product->validate() ) {
			$errors[ self::FIRST_TAB ] = self::column_errors( $product, array_combine( array_keys( $product->validate() ), array_keys( $product->validate() ) ) );
		}

		return $errors;
	}

	/**
	 * Loads the refused form of the current user for this product (once) and returns its errors.
	 *
	 * @param int $id Product being shown.
	 * @return array<string,array<string,string>>
	 */
	private function take_refused( int $id ): array {
		self::$old = null;
		$refused   = get_option( $this->form_option() );
		if ( ! is_array( $refused ) ) {
			return array();
		}
		// One use only: a refused form that was abandoned must not show up later.
		delete_option( $this->form_option() );
		if ( (int) ( $refused['id'] ?? -1 ) !== $id ) {
			return array();
		}
		self::$old = (array) $refused['input'];

		return (array) $refused['errors'];
	}

	/**
	 * The product named by ?id=, or the request ends with 404.
	 */
	private function requested_product(): Product {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- every caller has run guard().
		$product = Product::find( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 );
		if ( null === $product ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return $product;
	}

	/**
	 * Option keeping a refused form of the current user until it is shown again.
	 */
	private function form_option(): string {
		return 'bs_store_product_form_' . get_current_user_id();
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
	 * Redirects with a notice code and ends the request. The code goes before a #tab fragment.
	 *
	 * @param string $url    Target address, may end in #tab.
	 * @param string $notice Notice code.
	 */
	private function redirect( string $url, string $notice ): never {
		$parts = explode( '#', $url, 2 );
		wp_safe_redirect( add_query_arg( 'bs_store_notice', $notice, $parts[0] ) . ( isset( $parts[1] ) ? '#' . $parts[1] : '' ) );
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
				'text' => __( 'Deleted.', 'bs-store' ),
			),
			'duplicated' => array(
				'type' => 'success',
				'text' => __( 'Copied. The copy is switched off until you enable it.', 'bs-store' ),
			),
			'failed'     => array(
				'type' => 'error',
				'text' => __( 'Not saved. Check the tabs marked below and try again.', 'bs-store' ),
			),
			default      => null,
		};
	}

	/**
	 * WordPress database object.
	 */
	private function wpdb(): \wpdb {
		global $wpdb;

		return $wpdb;
	}
}
