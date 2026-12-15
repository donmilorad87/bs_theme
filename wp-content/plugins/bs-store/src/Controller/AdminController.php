<?php
/**
 * wp-admin side of the store: the add-on page with the on/off switch, the store menus and the shared list / form handling.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\ListTable;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StoreHtml;

/**
 * Every screen in Admin\Screens is served by this one controller.
 */
final class AdminController {

	public const ADDON_PAGE     = 'bs-store';
	public const OPTION_ENABLED = 'bs_store_enabled';
	public const CAPABILITY     = 'manage_options';

	/**
	 * Hook suffixes of the store's pages, filled when the menu is built.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	/**
	 * Page objects of the custom screens, by slug.
	 *
	 * @var array<string,CustomScreenInterface>
	 */
	private array $handlers = array();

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
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_pages' ), 20 );
		add_action( 'admin_init', array( $this, 'register_custom_screens' ) );
		add_action( 'all_admin_notices', array( $this, 'render_navigation' ) );
		add_filter( 'parent_file', array( $this, 'highlight_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		foreach ( array( 'enable', 'save', 'delete', 'toggle', 'settings', 'bulk' ) as $action ) {
			add_action( 'admin_post_bs_store_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	/**
	 * Builds the page objects of the custom screens and lets them add their form handlers.
	 * On admin_init: early enough for admin-post.php and admin-ajax.php, late enough for translated titles.
	 */
	public function register_custom_screens(): void {
		foreach ( self::enabled() ? Screens::all() : array() as $screen ) {
			if ( $screen instanceof CustomScreen ) {
				$this->handlers[ $screen->slug ] = new $screen->handler( $this->config, $this->plugin_file );
				$this->handlers[ $screen->slug ]->register();
			}
		}
	}

	/**
	 * Whether the store is switched on.
	 */
	public static function enabled(): bool {
		return '1' === get_option( self::OPTION_ENABLED, '0' );
	}

	/**
	 * Address of a screen.
	 *
	 * @param CrudScreen|SettingsScreen|CustomScreen $screen Screen.
	 * @param array<string,int|string>               $args   Extra query arguments.
	 */
	public static function screen_url( CrudScreen|SettingsScreen|CustomScreen $screen, array $args = array() ): string {
		return add_query_arg( array( 'page' => $screen->slug ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Address that deletes a row or flips one of its switches (checked in handle_delete / handle_toggle).
	 *
	 * @param string                   $action delete | toggle.
	 * @param CrudScreen               $screen Screen.
	 * @param int                      $id     Row id.
	 * @param array<string,int|string> $args   Extra query arguments.
	 */
	public static function action_url( string $action, CrudScreen $screen, int $id, array $args = array() ): string {
		$url = add_query_arg(
			array(
				'action' => 'bs_store_' . $action,
				'screen' => $screen->slug,
				'id'     => $id,
			) + $args,
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, $screen->slug );
	}

	/**
	 * Adds the add-on page (Blazing Sun Theme → Add-ons; Tools without the theme) and, while the store is on, every store screen as a page outside the menu.
	 */
	public function add_pages(): void {
		$parent        = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hooks[] = (string) add_submenu_page( $parent, __( 'BS Store', 'bs-store' ), __( 'BS Store', 'bs-store' ), self::CAPABILITY, self::ADDON_PAGE, array( $this, 'render_addon' ) );
		if ( ! self::enabled() ) {
			return;
		}

		foreach ( Screens::all() as $screen ) {
			// Store screens have no entry in the WordPress menu: they are reached through the store's own navigation bar.
			$hook          = (string) add_submenu_page( '', $screen->title, $screen->title, self::CAPABILITY, $screen->slug, array( $this, 'render' ) );
			$this->hooks[] = $hook;
			// WordPress finds no title for a page outside the menu and then warns while printing the header.
			add_action(
				'load-' . $hook,
				static function () use ( $screen ): void {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the documented way to title a page that has no menu entry.
					$GLOBALS['title'] = $screen->title;
				}
			);
		}
	}

	/**
	 * Keeps "Blazing Sun Theme → Add-ons" open in the WordPress menu while a store screen is shown.
	 *
	 * @param string $parent_file Menu entry WordPress would highlight.
	 */
	public function highlight_menu( string $parent_file ): string {
		if ( null === $this->current_screen() ) {
			return $parent_file;
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the documented way to highlight a submenu entry for a page outside the menu.
		$GLOBALS['submenu_file'] = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'bs-addons' : self::ADDON_PAGE;

		return isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
	}

	/**
	 * Prints the store's navigation bar above every store screen (and above the add-on page while the store is on).
	 */
	public function render_navigation(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether the bar is shown.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$current = $this->current_screen();
		if ( ! self::enabled() || ! current_user_can( self::CAPABILITY ) || ( null === $current && self::ADDON_PAGE !== $page ) ) {
			return;
		}
		$bs_store = array(
			'sections' => Screens::sections(),
			'current'  => $current,
			'home'     => add_query_arg( 'page', self::ADDON_PAGE, admin_url( 'admin.php' ) ),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/navigation.php';
	}

	/**
	 * The store screen being shown, if any.
	 */
	private function current_screen(): CrudScreen|SettingsScreen|CustomScreen|null {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which page is open.
		return self::enabled() ? Screens::find( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) : null;
	}

	/**
	 * Loads the shared admin style and the confirm script on the store's pages only.
	 *
	 * @param string $hook Hook suffix of the current page.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_style( 'bs-store-admin', plugins_url( 'assets/css/store-admin.css', $this->plugin_file ), array(), $this->asset_version( 'assets/css/store-admin.css', $version ) );
		wp_enqueue_style( 'bs-plugin-admin', plugins_url( 'assets/css/bs-admin.css', $this->plugin_file ), array(), $this->asset_version( 'assets/css/bs-admin.css', $version ) );
		wp_enqueue_media();
		wp_enqueue_script( 'bs-store-admin', plugins_url( 'assets/js/admin/bootstrap.js', $this->plugin_file ), array(), $this->asset_version( 'assets/js/admin/bootstrap.js', $version ), true );
	}

	/**
	 * Prints the add-on page.
	 */
	public function render_addon(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$bs_store = array(
			'enabled' => self::enabled(),
			'notice'  => $this->notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/addon.php';
	}

	/**
	 * Prints a store screen: a settings form, a list, or the form of one row.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$screen = Screens::find( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$parent = isset( $_GET['parent'] ) ? absint( wp_unslash( $_GET['parent'] ) ) : 0;
		// phpcs:enable
		if ( null === $screen || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		if ( $screen instanceof CustomScreen ) {
			if ( isset( $this->handlers[ $screen->slug ] ) ) {
				$this->handlers[ $screen->slug ]->render();
			}
		} elseif ( $screen instanceof SettingsScreen ) {
			$this->render_form( $screen, null, 0 );
		} elseif ( 'edit' === $action || 'new' === $action ) {
			$row = 'edit' === $action ? $screen->model::find( $id ) : new $screen->model();
			if ( null === $row ) {
				wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
			}
			$this->render_form( $screen, $row, $parent );
		} else {
			$bs_store = array(
				'screen' => $screen,
				'table'  => new ListTable( $screen, $parent ),
				'notice' => $this->notice(),
				'parent' => $parent,
				'kpis'   => null !== $screen->kpis ? (array) ( $screen->kpis )() : array(),
			);
			$bs_store['table']->prepare_items();
			require dirname( $this->plugin_file ) . '/templates/admin/list.php';
		}
	}

	/**
	 * Switches the store on or off.
	 */
	public function handle_enable(): void {
		$this->guard( self::ADDON_PAGE );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		update_option( self::OPTION_ENABLED, isset( $_POST['enabled'] ) ? '1' : '0' );
		$this->redirect( add_query_arg( 'page', self::ADDON_PAGE, admin_url( 'admin.php' ) ), 'saved' );
	}

	/**
	 * Saves a settings screen.
	 */
	public function handle_settings(): void {
		$screen = $this->posted_screen();
		if ( ! $screen instanceof SettingsScreen ) {
			wp_die( esc_html__( 'Unknown screen.', 'bs-store' ), '', array( 'response' => 400 ) );
		}
		$done = true;
		foreach ( $screen->fields as $name => $spec ) {
			$value = $this->posted_value( (string) $name, $spec );
			// Optional 'check' in the field spec: a callable that refuses a value (the old value is kept).
			if ( null !== $value && isset( $spec['check'] ) && ! $spec['check']( $value ) ) {
				$done = false;
				continue;
			}
			if ( null !== $value ) {
				$done = $this->config->set( (string) $name, $value ) && $done;
			}
		}
		$this->redirect( self::screen_url( $screen ), $done ? 'saved' : 'failed' );
	}

	/**
	 * Saves one row of a list screen.
	 */
	public function handle_save(): void {
		$screen = $this->posted_screen();
		if ( ! $screen instanceof CrudScreen ) {
			wp_die( esc_html__( 'Unknown screen.', 'bs-store' ), '', array( 'response' => 400 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_screen().
		$id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$parent = isset( $_POST['parent'] ) ? absint( wp_unslash( $_POST['parent'] ) ) : 0;
		// phpcs:enable
		$row = $id > 0 ? $screen->model::find( $id ) : new $screen->model();
		if ( null === $row ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		$errors = array();
		$links  = array();
		foreach ( $screen->fields as $field => $spec ) {
			if ( 'multiselect' === $spec['type'] ) {
				$links[ $field ] = $this->posted_ids( $field, $spec );
				continue;
			}
			$value = $this->posted_value( $field, $spec );
			if ( null === $value ) {
				$errors[ $field ] = 'invalid';
				continue;
			}
			$row->set( $field, $value );
		}
		if ( '' !== $screen->parent_field ) {
			$row->set( $screen->parent_field, $parent );
		}
		$errors += $row->validate();

		if ( array() !== $errors || ! $row->save() ) {
			$values = array();
			foreach ( $screen->fields as $field => $spec ) {
				$values[ $field ] = $links[ $field ] ?? $row->get( $field );
			}
			// An option, not a transient: with an object cache that only lives for one request a transient is gone after the redirect.
			update_option( 'bs_store_form_' . get_current_user_id(), compact( 'errors', 'values', 'id' ) + array( 'screen' => $screen->slug ), false );
			$args = $id > 0 ? array(
				'action' => 'edit',
				'id'     => $id,
			) : array( 'action' => 'new' );
			$this->redirect( self::screen_url( $screen, $args + ( $parent > 0 ? array( 'parent' => $parent ) : array() ) ), 'failed' );
		}
		$done = true;
		foreach ( $links as $field => $ids ) {
			list( $table, $own_column, $link_column ) = $screen->fields[ $field ]['association'];
			$done                                     = Association::replace( $table, $own_column, $row->id(), $link_column, $ids ) && $done;
		}
		// "Save and stay" (form footer) comes back to the same form.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in posted_screen().
		$stay = isset( $_POST['bs_store_stay'] ) ? self::screen_url(
			$screen,
			array(
				'action' => 'edit',
				'id'     => $row->id(),
			) + ( $parent > 0 ? array( 'parent' => $parent ) : array() )
		) : '';
		$this->redirect( '' !== $stay ? $stay : $this->list_url( $screen, $parent ), $done ? 'saved' : 'failed' );
	}

	/**
	 * Bulk action of a list (ListTable::bulk_choices()): deletes the ticked rows, or switches one yes/no column of them.
	 */
	public function handle_bulk(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard() with WordPress' list nonce "bulk-<slug>".
		$slug = isset( $_POST['page'] ) ? sanitize_key( wp_unslash( $_POST['page'] ) ) : '';
		$this->guard( 'bulk-' . $slug );
		$bulk = isset( $_POST['bs_bulk'] ) ? sanitize_key( wp_unslash( $_POST['bs_bulk'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) : array();
		// phpcs:enable
		$screen = Screens::find( $slug );
		if ( ! $screen instanceof CrudScreen || ! array_key_exists( $bulk, ( new ListTable( $screen ) )->bulk_choices() ) ) {
			wp_die( esc_html__( 'Unknown action.', 'bs-store' ), '', array( 'response' => 400 ) );
		}
		$done = array() !== $ids;
		foreach ( $ids as $id ) {
			$row = $screen->model::find( $id );
			if ( null === $row ) {
				continue;
			}
			if ( 'delete' === $bulk ) {
				$done = $row->delete() && $done;
				continue;
			}
			list( $state, $field ) = explode( '-', $bulk, 2 );
			$row->set( $field, 'on' === $state ? 1 : 0 );
			$done = $row->save() && $done;
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed bulk change must leave a trace.
			error_log( '[bs-store] Bulk action ' . $bulk . ' on ' . $slug . ' did not complete for every row (ids ' . implode( ',', $ids ) . ').' );
		}
		$this->redirect( self::screen_url( $screen ), $done ? ( 'delete' === $bulk ? 'deleted' : 'saved' ) : 'failed' );
	}

	/**
	 * Deletes one row.
	 */
	public function handle_delete(): void {
		list( $screen, $row, $parent ) = $this->requested_row();
		$this->redirect( $this->list_url( $screen, $parent ), $row->delete() ? 'deleted' : 'failed' );
	}

	/**
	 * Flips a yes/no column of one row.
	 */
	public function handle_toggle(): void {
		list( $screen, $row, $parent ) = $this->requested_row();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in requested_row().
		$field = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';
		if ( ObjectModel::TYPE_BOOL !== ( $screen->model::definition()['fields'][ $field ]['type'] ?? '' ) ) {
			wp_die( esc_html__( 'This column cannot be switched.', 'bs-store' ), '', array( 'response' => 400 ) );
		}
		$row->set( $field, 1 === $row->get( $field ) ? 0 : 1 );
		$this->redirect( $this->list_url( $screen, $parent ), $row->save() ? 'saved' : 'failed' );
	}

	/**
	 * Prints the form of a settings screen ($row null) or of one row.
	 *
	 * @param CrudScreen|SettingsScreen $screen Screen.
	 * @param ObjectModel|null          $row    Row being edited.
	 * @param int                       $parent_id Parent id for a child screen.
	 */
	private function render_form( CrudScreen|SettingsScreen $screen, ?ObjectModel $row, int $parent_id ): void {
		$errors = array();
		$typed  = array();
		$failed = get_option( 'bs_store_form_' . get_current_user_id() );
		if ( is_array( $failed ) ) {
			// One use only: a refused form that was abandoned must not show up later.
			delete_option( 'bs_store_form_' . get_current_user_id() );
		}
		if ( is_array( $failed ) && $row instanceof ObjectModel && $failed['screen'] === $screen->slug && $failed['id'] === $row->id() ) {
			// Show what was typed, with the reasons it was refused.
			foreach ( array_intersect_key( $failed['values'], $screen->fields ) as $field => $value ) {
				if ( ! is_array( $value ) ) {
					$row->set( $field, $value );
				}
			}
			$errors = $failed['errors'];
			$typed  = array_filter( $failed['values'], 'is_array' );
		}

		$values = array();
		foreach ( $screen->fields as $field => $spec ) {
			if ( 'multiselect' === $spec['type'] ) {
				// Links typed into a refused form win; otherwise the saved ones.
				$values[ $field ] = $typed[ $field ] ?? ( null !== $row && $row->id() > 0 ? Association::ids( $spec['association'][0], $spec['association'][1], $row->id(), $spec['association'][2] ) : array_map( 'intval', is_callable( $spec['default'] ?? null ) ? ( $spec['default'] )() : (array) ( $spec['default'] ?? array() ) ) );
				continue;
			}
			$values[ $field ] = null === $row ? (string) $this->config->get( (string) $field, '' ) : (string) $row->get( $field );
		}

		$children = array();
		foreach ( null !== $row && $row->id() > 0 ? Screens::all() : array() as $child ) {
			if ( $child instanceof CrudScreen && $child->parent_slug === $screen->slug ) {
				$table = new ListTable( $child, $row->id() );
				$table->prepare_items();
				$children[] = compact( 'child', 'table' );
			}
		}

		$bs_store = array(
			'screen'   => $screen,
			'row'      => $row,
			'parent'   => $parent_id,
			'values'   => $values,
			'errors'   => $errors,
			'children' => $children,
			'notice'   => $this->notice(),
			'back'     => $screen instanceof CrudScreen ? $this->list_url( $screen, $parent_id ) : '',
		);
		require dirname( $this->plugin_file ) . '/templates/admin/form.php';
	}

	/**
	 * Where a row's list is shown: its own screen, or the parent's form for a child screen.
	 *
	 * @param CrudScreen $screen Screen.
	 * @param int        $parent_id Parent id for a child screen.
	 */
	private function list_url( CrudScreen $screen, int $parent_id ): string {
		$parent_screen = '' !== $screen->parent_slug ? Screens::find( $screen->parent_slug ) : null;
		if ( null === $parent_screen ) {
			return self::screen_url( $screen );
		}

		return self::screen_url(
			$parent_screen,
			array(
				'action' => 'edit',
				'id'     => $parent_id,
			)
		);
	}

	/**
	 * A posted field, cleaned. Null when a select was sent a value that is not one of its choices.
	 *
	 * @param string              $field Field name.
	 * @param array<string,mixed> $spec  Field spec.
	 */
	private function posted_value( string $field, array $spec ): ?string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller has run posted_screen().
		if ( 'switch' === $spec['type'] ) {
			return isset( $_POST[ $field ] ) ? '1' : '0';
		}
		$raw = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? wp_unslash( (string) $_POST[ $field ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised on the next line by field type.
		// phpcs:enable
		$value = match ( $spec['type'] ) {
			'html'     => StoreHtml::clean( $raw, '1' === $this->config->get( 'BS_ALLOW_HTML_IFRAME', '0' ) ),
			'textarea' => sanitize_textarea_field( $raw ),
			'media'    => (string) absint( $raw ),
			// The browser sends "2026-12-08T10:00" for a date-and-time field.
			'datetime' => str_replace( 'T', ' ', sanitize_text_field( $raw ) ),
			'color'    => (string) sanitize_hex_color( $raw ),
			default    => sanitize_text_field( $raw ),
		};
		if ( 'select' === $spec['type'] && ! array_key_exists( $value, Screens::options( $spec ) ) ) {
			return null;
		}
		if ( 'color' === $spec['type'] && '' === $value ) {
			return null;
		}
		if ( in_array( $spec['type'], array( 'date', 'datetime' ), true ) && '' !== $value && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * The ticked choices of a posted multiselect field; anything that is not one of its choices is dropped.
	 *
	 * @param string              $field Field name.
	 * @param array<string,mixed> $spec  Field spec.
	 * @return int[]
	 */
	private function posted_ids( string $field, array $spec ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has run posted_screen().
		$ids = isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) ? array_map( 'absint', wp_unslash( $_POST[ $field ] ) ) : array();

		return array_values( array_intersect( $ids, array_keys( Screens::options( $spec ) ) ) );
	}

	/**
	 * Checks permission and nonce of a posted form and returns its screen.
	 */
	private function posted_screen(): CrudScreen|SettingsScreen|CustomScreen|null {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified two lines below, with the slug as the nonce action.
		$slug = isset( $_POST['screen'] ) ? sanitize_key( wp_unslash( $_POST['screen'] ) ) : '';
		$this->guard( $slug );

		return Screens::find( $slug );
	}

	/**
	 * Checks permission and nonce of a delete / toggle link and loads its row.
	 *
	 * @return array{0:CrudScreen,1:ObjectModel,2:int} Screen, row, parent id.
	 */
	private function requested_row(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in guard(), with the slug as the nonce action.
		$slug   = isset( $_GET['screen'] ) ? sanitize_key( wp_unslash( $_GET['screen'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$parent = isset( $_GET['parent'] ) ? absint( wp_unslash( $_GET['parent'] ) ) : 0;
		// phpcs:enable
		$this->guard( $slug );
		$screen = Screens::find( $slug );
		$row    = $screen instanceof CrudScreen ? $screen->model::find( $id ) : null;
		if ( null === $row ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return array( $screen, $row, $parent );
	}

	/**
	 * Stops the request unless the user may manage the store and sent a valid nonce.
	 *
	 * @param string $nonce_action Nonce action: the screen slug.
	 */
	private function guard( string $nonce_action ): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Redirects back to a store page with a notice code and ends the request.
	 *
	 * @param string $url    Target address.
	 * @param string $notice saved | deleted | failed.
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
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of three fixed messages.
		$code    = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		$notices = array(
			'saved'   => array( 'success', __( 'Saved.', 'bs-store' ) ),
			'deleted' => array( 'success', __( 'Deleted.', 'bs-store' ) ),
			'failed'  => array( 'error', __( 'Not saved. Check the fields marked below and try again.', 'bs-store' ) ),
		);

		return isset( $notices[ $code ] ) ? array(
			'type' => $notices[ $code ][0],
			'text' => $notices[ $code ][1],
		) : null;
	}

	/**
	 * Version of an asset: its change time, so browsers (and nginx's 30-day cache) fetch it again after every edit;
	 * the plugin version when the file cannot be read.
	 *
	 * @param string $file    Path inside the plugin.
	 * @param string $version Plugin version.
	 */
	private function asset_version( string $file, string $version ): string {
		$time = @filemtime( dirname( $this->plugin_file ) . '/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file falls back to the plugin version.

		return false === $time ? $version : $version . '.' . $time;
	}
}
