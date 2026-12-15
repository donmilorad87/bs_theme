<?php
/**
 * The "A/B/X Tests" pages in wp-admin: list, edit form and report.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Controller;

use BlazingSun\AbcxTest\Service\TestService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Passes the admin forms to TestService and picks the template to show.
 */
final class AdminController {

	public const NONCE_ACTION = 'bs_abcx_admin';
	public const PAGE_SLUG    = 'bs-abcx-test';

	private const CAPABILITY = 'manage_options';

	/**
	 * Script module name => array( file, modules it imports ).
	 */
	private const MODULES = array(
		'admin-variant-list' => array( 'assets/js/admin/classes/VariantList.js', array() ),
		'admin-copy-button'  => array( 'assets/js/admin/classes/CopyButton.js', array() ),
		'admin'              => array( 'assets/js/admin/bootstrap.js', array( 'bs-abcx-test/admin-variant-list', 'bs-abcx-test/admin-copy-button' ) ),
	);

	/**
	 * Why the last save was refused, '' when it was not.
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * The form as submitted, shown again after a refused save.
	 *
	 * @var array<string,mixed>
	 */
	private array $submitted = array();

	/**
	 * Hook suffix of the page, set when the menu is built.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param TestService $service     Test logic.
	 * @param string      $plugin_file Absolute path of the plugin's main file.
	 */
	public function __construct(
		private readonly TestService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Adds the page to the admin menu; its forms are handled before anything is printed.
	 */
	public function add_page(): void {
		// In the Blazing Sun Theme menu (listed on its Add-ons page); under Tools when the Blazing Sun theme is not active.
		$parent     = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$hook       = (string) add_submenu_page( $parent, __( 'BS A/B/X Tests', 'bs-abcx-test' ), __( 'BS A/B/X Tests', 'bs-abcx-test' ), self::CAPABILITY, self::PAGE_SLUG, array( $this, 'render_page' ) );
		$this->hook = $hook;
		add_action( 'load-' . $hook, array( $this, 'handle_form' ) );
	}

	/**
	 * Address of one of the plugin's admin screens.
	 *
	 * @param array<string,string|int> $args Query arguments (view, id, notice).
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE_SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Handles save, start, stop and delete.
	 */
	public function handle_form(): void {
		if ( ! isset( $_POST['bs_abcx_action'] ) ) {
			return;
		}
		check_admin_referer( self::NONCE_ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tests.', 'bs-abcx-test' ), '', array( 'response' => 403 ) );
		}

		$action  = sanitize_key( wp_unslash( $_POST['bs_abcx_action'] ) );
		$test_id = isset( $_POST['test_id'] ) ? absint( wp_unslash( $_POST['test_id'] ) ) : 0;

		try {
			if ( 'save' === $action ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is validated in TestService::normalize_input().
				$this->submitted = isset( $_POST['test'] ) && is_array( $_POST['test'] ) ? wp_unslash( $_POST['test'] ) : array();
				$this->service->save_test( $test_id, $this->submitted );
				$notice = 'saved';
			} elseif ( 'delete' === $action ) {
				$this->service->delete_test( $test_id );
				$notice = 'deleted';
			} elseif ( 'start' === $action || 'stop' === $action ) {
				$this->service->set_running( $test_id, 'start' === $action );
				$notice = 'start' === $action ? 'started' : 'stopped';
			} else {
				return;
			}
		} catch ( InvalidArgumentException $error ) {
			$this->error = $error->getMessage(); // The edit form is shown again with this message.
			return;
		} catch ( RuntimeException $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-abcx-test] ' . $error->getMessage() );
			$notice = 'failed';
		}

		wp_safe_redirect( self::url( array( 'notice' => $notice ) ) );
		exit;
	}

	/**
	 * Prints the list, the edit form or the report.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation parameters.
		$view    = '' !== $this->error ? 'edit' : ( isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'list' );
		$test_id = isset( $_REQUEST['test_id'] ) ? absint( wp_unslash( $_REQUEST['test_id'] ) ) : ( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 );
		$notice  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		// phpcs:enable
		$test = $this->service->get_test( $test_id );

		if ( 'report' === $view && null !== $test ) {
			$rows    = $this->service->report( $test->get_id() );
			$bs_abcx = array(
				'test'      => $test,
				'rows'      => $rows,
				'totals'    => $this->service->totals( $rows ),
				'entry_url' => PublicController::entry_url( $test->get_slug() ),
			);
			require dirname( $this->plugin_file ) . '/templates/admin/report.php';
			return;
		}
		if ( 'edit' === $view ) {
			$bs_abcx = $this->edit_view( $test_id );
			require dirname( $this->plugin_file ) . '/templates/admin/edit.php';
			return;
		}

		$bs_abcx = array(
			'notice' => $this->notices()[ $notice ] ?? '',
			'failed' => 'failed' === $notice,
			'tests'  => array(),
		);
		foreach ( $this->service->all_tests() as $listed ) {
			$rows               = $this->service->report( $listed->get_id() );
			$bs_abcx['tests'][] = array(
				'test'      => $listed,
				'labels'    => array_column( $rows, 'label' ),
				'totals'    => $this->service->totals( $rows ),
				'entry_url' => PublicController::entry_url( $listed->get_slug() ),
			);
		}
		require dirname( $this->plugin_file ) . '/templates/admin/list.php';
	}

	/**
	 * Loads the admin style and scripts on the plugin's page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}

		$style  = dirname( $this->plugin_file ) . '/assets/css/admin.css';
		$shared = dirname( $this->plugin_file ) . '/assets/css/bs-admin.css';
		// Every bs-* plugin ships the same file under this handle; WordPress keeps the first one registered.
		wp_register_style( 'bs-plugin-admin', plugins_url( 'assets/css/bs-admin.css', $this->plugin_file ), array(), is_readable( $shared ) ? (string) filemtime( $shared ) : '1.0.0' );
		wp_enqueue_style( 'bs-abcx-test-admin', plugins_url( 'assets/css/admin.css', $this->plugin_file ), array( 'bs-plugin-admin' ), is_readable( $style ) ? (string) filemtime( $style ) : '1.0.0' );

		foreach ( self::MODULES as $name => list( $path, $dependencies ) ) {
			$file = dirname( $this->plugin_file ) . '/' . $path;
			wp_register_script_module( 'bs-abcx-test/' . $name, plugins_url( $path, $this->plugin_file ), $dependencies, is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0' );
		}
		wp_enqueue_script_module( 'bs-abcx-test/admin' );
	}

	/**
	 * Data for the edit form: the saved test, or what was just submitted and refused.
	 *
	 * @param int $test_id 0 for a new test.
	 * @return array{test_id:int,name:string,slug:string,variants:array<int,array{post_id:int,selector:string}>,error:string,entry_base:string,max_variants:int}
	 */
	private function edit_view( int $test_id ): array {
		$test     = $this->service->get_test( $test_id );
		$name     = null === $test ? '' : $test->get_name();
		$slug     = null === $test ? '' : $test->get_slug();
		$variants = array();
		foreach ( null === $test ? array() : $this->service->variants( $test->get_id() ) as $variant ) {
			$variants[] = array(
				'post_id'  => $variant->get_post_id(),
				'selector' => $variant->get_conversion_selector(),
			);
		}

		if ( '' !== $this->error ) {
			$name     = is_scalar( $this->submitted['name'] ?? null ) ? sanitize_text_field( (string) $this->submitted['name'] ) : '';
			$slug     = is_scalar( $this->submitted['slug'] ?? null ) ? sanitize_title( (string) $this->submitted['slug'] ) : '';
			$variants = array();
			foreach ( is_array( $this->submitted['variants'] ?? null ) ? $this->submitted['variants'] : array() as $row ) {
				$variants[] = array(
					'post_id'  => is_array( $row ) ? absint( $row['post_id'] ?? 0 ) : 0,
					'selector' => is_array( $row ) && is_scalar( $row['selector'] ?? null ) ? sanitize_text_field( (string) $row['selector'] ) : '',
				);
			}
		}
		// A test needs two pages, so the form never starts with fewer rows.
		$variants = array_pad(
			$variants,
			2,
			array(
				'post_id'  => 0,
				'selector' => '',
			)
		);

		return array(
			'test_id'      => null === $test ? 0 : $test->get_id(),
			'name'         => $name,
			'slug'         => $slug,
			'variants'     => $variants,
			'error'        => $this->error,
			'entry_base'   => PublicController::entry_url( '' ),
			'max_variants' => TestService::MAX_VARIANTS,
		);
	}

	/**
	 * Messages shown on the list after an action.
	 *
	 * @return array<string,string>
	 */
	private function notices(): array {
		return array(
			'saved'   => __( 'Test saved.', 'bs-abcx-test' ),
			'deleted' => __( 'Test deleted.', 'bs-abcx-test' ),
			'started' => __( 'Test started. Send visitors to its address.', 'bs-abcx-test' ),
			'stopped' => __( 'Test stopped. Its address now sends everyone to page A and nothing is counted.', 'bs-abcx-test' ),
			'failed'  => __( 'The change could not be saved. Try again.', 'bs-abcx-test' ),
		);
	}
}
