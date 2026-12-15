<?php
/**
 * Advanced Parameters → an import of a whole shop from its database (thirty bees, WooCommerce): connection, dry run,
 * chunked run with progress, report, undo.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Log;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Logger;
use BlazingSun\Store\Service\Migration\IdMap;
use BlazingSun\Store\Service\Migration\MediaFetcher;
use BlazingSun\Store\Service\Migration\RowWriter;
use BlazingSun\Store\Service\Migration\ShopImport;
use BlazingSun\Store\Service\Migration\SourceDatabase;
use BlazingSun\Store\Service\Migration\Undo;
use wpdb;

/**
 * The run of each user is an option: step (options | run | done | undo | undone), conn (with the password, removed when
 * the import ends or is closed), source key, keep_ids, dry, base_url, folder, the source layout and ShopImport's state.
 * A subclass names its page (SLUG, ACTION, KIND) and says how to read its kind of shop.
 */
abstract class ImportPage implements CustomScreenInterface {

	/** Address of the page. */
	public const SLUG = '';

	/** Start of the form actions and of the option that holds a run. */
	protected const ACTION = '';

	/** Start of the import keys (rows of the id map), one per kind of shop. */
	protected const KIND = '';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		protected readonly Configuration $config,
		protected readonly string $plugin_file
	) {}

	/**
	 * What the source holds, or why it is not a shop of this kind.
	 *
	 * @param SourceDatabase $source Source database.
	 * @return array<string,mixed>|string
	 */
	abstract protected function inspect( SourceDatabase $source ): array|string;

	/**
	 * Run options taken from the start form (besides the mode).
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	abstract protected function start_options( array $state ): array;

	/**
	 * The importer of a run.
	 *
	 * @param wpdb                $db     Our database.
	 * @param SourceDatabase      $source Source.
	 * @param IdMap               $map    Id map.
	 * @param array<string,mixed> $state  State.
	 */
	abstract protected function importer( wpdb $db, SourceDatabase $source, IdMap $map, array $state ): ShopImport;

	/**
	 * Values the template needs besides the common ones: steps, not_copied, counts, kind.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	abstract protected function view( array $state ): array;

	/**
	 * Adds the form handlers.
	 */
	public function register(): void {
		foreach ( array( 'connect', 'start', 'chunk', 'undo', 'undo_chunk', 'close' ) as $step ) {
			add_action( 'admin_post_' . static::ACTION . '_' . $step, array( $this, 'handle_' . $step ) );
		}
	}

	/**
	 * Address of the page.
	 *
	 * @param array<string,string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => static::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Step 1: checks the connection and reads what the shop holds.
	 */
	public function handle_connect(): void {
		static::check( static::ACTION . '_connect' );
		$posted = self::posted_connection();
		if ( is_string( $posted ) ) {
			static::back( $posted );
		}
		$source = new SourceDatabase( $posted['conn'] );
		$found  = $source->connected() ? $this->inspect( $source ) : 'no_connection';
		if ( ! $source->connected() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed connection must leave a trace (the password is not logged).
			error_log( '[bs-store] Shop import: connecting to ' . $posted['conn']['host'] . ':' . $posted['conn']['port'] . ' failed.' );
		}
		if ( is_string( $found ) ) {
			static::back( 'no_connection' === $found ? $found : 'not_a_shop' );
		}
		$conn = $posted['conn'];
		$this->save(
			$posted + $found + array(
				'step'   => 'options',
				'source' => static::KIND . substr( md5( $conn['host'] . '|' . $conn['port'] . '|' . $conn['name'] . '|' . $conn['prefix'] ), 0, 16 ),
			)
		);
		static::back( '' );
	}

	/**
	 * Step 2: starts a dry run or the import.
	 */
	public function handle_start(): void {
		static::check( static::ACTION . '_start' );
		$state = $this->state();
		if ( ! in_array( $state['step'] ?? '', array( 'options', 'done' ), true ) || ! isset( $state['conn'] ) ) {
			static::back( 'expired' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
		$dry   = 'dry' === sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
		$state = array_merge(
			$state,
			$this->start_options( $state ),
			array(
				'step'     => 'run',
				'dry'      => $dry,
				'index'    => 0,
				'offset'   => 0,
				'report'   => array(),
				'deferred' => array(),
				'done'     => false,
			)
		);
		$this->save( $state );
		static::back( '' );
	}

	/**
	 * Step 3: copies the next chunk.
	 */
	public function handle_chunk(): void {
		static::check( static::ACTION . '_chunk' );
		$state = $this->state();
		if ( 'run' !== ( $state['step'] ?? '' ) ) {
			static::back( 'expired' );
		}
		$source = new SourceDatabase( $state['conn'] );
		if ( ! $source->connected() ) {
			static::back( 'no_connection' );
		}
		global $wpdb;
		$import = $this->importer( $wpdb, $source, new IdMap( $wpdb, (string) $state['source'] ), $state );
		// Failed writes are logged and reported; printed database errors or PHP warnings (WordPress' image code warns
		// about odd EXIF data) would break the redirect, so anything printed is logged instead.
		$shown = $wpdb->hide_errors();
		ob_start();
		$state   = $import->run_chunk( $state );
		$printed = trim( wp_strip_all_tags( (string) ob_get_clean() ) );
		$wpdb->show_errors( $shown );
		if ( '' !== $printed ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- printed output must leave a trace.
			error_log( '[bs-store] Shop import: output during a chunk: ' . substr( $printed, 0, 500 ) );
		}
		if ( $state['done'] ) {
			$state['step'] = 'done';
			if ( ! $state['dry'] ) {
				unset( $state['conn'] );
			}
			$this->log( $state );
		}
		$this->save( $state );
		static::back( '' );
	}

	/**
	 * The shared parts of an importer: file copier, writer, setting names.
	 *
	 * @param wpdb                $db    Our database.
	 * @param IdMap               $map   Id map.
	 * @param array<string,mixed> $state State.
	 * @return array{0:MediaFetcher,1:RowWriter,2:string[]}
	 */
	protected static function parts( wpdb $db, IdMap $map, array $state ): array {
		return array(
			new MediaFetcher( (string) $state['base_url'], (string) $state['folder'] ),
			new RowWriter( $db, $map, (bool) $state['keep_ids'], (bool) $state['dry'] ),
			self::setting_names(),
		);
	}

	/**
	 * Starts taking back the import of a source.
	 */
	public function handle_undo(): void {
		static::check( static::ACTION . '_undo' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check().
		$source    = sanitize_key( wp_unslash( $_POST['source'] ?? '' ) );
		$confirmed = ! empty( $_POST['confirm'] );
		// phpcs:enable
		if ( ! $confirmed ) {
			static::back( 'confirm' );
		}
		if ( ! in_array( $source, array_keys( static::imports() ), true ) ) {
			static::back( 'expired' );
		}
		$this->save(
			array(
				'step'    => 'undo',
				'source'  => $source,
				'handled' => 0,
				'failed'  => 0,
				'total'   => static::imports()[ $source ],
			)
		);
		static::back( '' );
	}

	/**
	 * Takes back the next chunk.
	 */
	public function handle_undo_chunk(): void {
		static::check( static::ACTION . '_undo_chunk' );
		$state = $this->state();
		if ( 'undo' !== ( $state['step'] ?? '' ) ) {
			static::back( 'expired' );
		}
		global $wpdb;
		$result            = ( new Undo( $wpdb, (string) $state['source'] ) )->run_chunk();
		$state['handled'] += $result['handled'];
		$state['failed']  += $result['failed'];
		if ( $result['done'] ) {
			ShopImport::rebuild_categories( $wpdb );
			do_action( 'bs_store_catalog_changed' );
			$state['step'] = 'undone';
			( new Logger( $wpdb, $this->config ) )->add( sprintf( 'Shop import %1$s undone: %2$d rows, %3$d failed.', $state['source'], $state['handled'], $state['failed'] ), $state['failed'] > 0 ? Log::WARNING : Log::INFORMATIVE, 0, 'shop_import' );
		}
		$this->save( $state );
		static::back( '' );
	}

	/**
	 * Closes the run and forgets the connection.
	 */
	public function handle_close(): void {
		static::check( static::ACTION . '_close' );
		delete_option( static::ACTION . '_' . get_current_user_id() );
		static::back( '' );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$state = $this->state();
		$step  = (string) ( $state['step'] ?? 'connect' );
		if ( in_array( $step, array( 'run', 'undo' ), true ) ) {
			$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
			wp_enqueue_script( 'bs-store-csv-import', plugins_url( 'assets/js/admin/csv-import.js', $this->plugin_file ), array(), $version, true );
		}
		unset( $state['conn'] );
		$bs_store = $this->view( $state ) + array(
			'step'    => $step,
			'state'   => $state,
			'action'  => static::ACTION,
			'imports' => 'connect' === $step ? static::imports() : array(),
			'notice'  => static::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/shop-import.php';
	}

	/**
	 * Names of the settings on our settings screens.
	 *
	 * @return string[]
	 */
	protected static function setting_names(): array {
		$names = array();
		foreach ( Screens::all() as $screen ) {
			if ( $screen instanceof SettingsScreen ) {
				$names = array_merge( $names, array_keys( $screen->fields ) );
			}
		}

		return $names;
	}

	/**
	 * Imports of this kind that can be undone: source key => rows recorded.
	 *
	 * @return array<string,int>
	 */
	protected static function imports(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT source, COUNT(*) AS n FROM %i WHERE source LIKE %s GROUP BY source', IdMap::table(), $wpdb->esc_like( static::KIND ) . '%' ), ARRAY_A );

		return array_map( 'intval', array_column( is_array( $rows ) ? $rows : array(), 'n', 'source' ) );
	}

	/**
	 * The connection form, checked.
	 *
	 * @return array{conn:array{host:string,port:int,name:string,user:string,pass:string,prefix:string},base_url:string,folder:string,keep_ids:bool,settings:bool}|string Values, or a notice code.
	 */
	private static function posted_connection(): array|string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by the caller.
		$text   = static fn( string $key ): string => sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) );
		$conn   = array(
			'host'   => $text( 'host' ),
			'port'   => absint( wp_unslash( $_POST['port'] ?? 3306 ) ),
			'name'   => $text( 'name' ),
			'user'   => $text( 'user' ),
			// Passwords may hold any character; it is only handed to the database driver, never printed.
			'pass'   => isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
			'prefix' => $text( 'prefix' ),
		);
		$url    = esc_url_raw( $text( 'base_url' ), array( 'http', 'https' ) );
		$folder = $text( 'folder' );
		$keep   = ! empty( $_POST['keep_ids'] );
		$copy   = ! empty( $_POST['settings'] );
		// phpcs:enable
		$valid = 1 === preg_match( '/^[A-Za-z0-9.\-]+$/', $conn['host'] ) && $conn['port'] > 0 && $conn['port'] < 65536
			&& 1 === preg_match( '/^[A-Za-z0-9_$\-]+$/', $conn['name'] ) && '' !== $conn['user'] && 1 === preg_match( '/^[A-Za-z0-9_]*$/', $conn['prefix'] );
		if ( ! $valid ) {
			return 'bad_connection';
		}
		if ( '' !== $folder && ( ! path_is_absolute( $folder ) || ! is_dir( $folder ) ) ) {
			return 'bad_folder';
		}

		return array(
			'conn'     => $conn,
			'base_url' => '' === $url ? '' : trailingslashit( $url ),
			'folder'   => '' === $folder ? '' : trailingslashit( (string) realpath( $folder ) ),
			'keep_ids' => $keep,
			'settings' => $copy,
		);
	}

	/**
	 * Writes the summary to the store log.
	 *
	 * @param array<string,mixed> $state Finished state.
	 */
	private function log( array $state ): void {
		global $wpdb;
		$sum     = static fn( string $key ): int => (int) array_sum( array_column( $state['report'], $key ) );
		$message = sprintf( 'Shop import %s%s: %d created, %d updated, %d skipped.', $state['source'], $state['dry'] ? ' (dry run)' : '', $sum( 'created' ), $sum( 'updated' ), $sum( 'skipped' ) );
		( new Logger( $wpdb, $this->config ) )->add( $message, $sum( 'skipped' ) > 0 ? Log::WARNING : Log::INFORMATIVE, 0, 'shop_import' );
	}

	/**
	 * The current user's run, empty when there is none.
	 *
	 * @return array<string,mixed>
	 */
	protected function state(): array {
		$state = get_option( static::ACTION . '_' . get_current_user_id(), array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Saves the current user's run.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private function save( array $state ): void {
		update_option( static::ACTION . '_' . get_current_user_id(), $state, false );
	}

	/**
	 * Capability and nonce of a handler.
	 *
	 * @param string $action Nonce action.
	 */
	protected static function check( string $action ): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the page, with a notice code ('' for none).
	 *
	 * @param string $notice Notice code.
	 */
	protected static function back( string $notice ): never {
		wp_safe_redirect( static::url( '' === $notice ? array() : array( 'bs_store_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Text of the "not a shop" notice.
	 */
	abstract protected static function not_a_shop(): string;

	/**
	 * The notice for the code in the address.
	 *
	 * @return array{type:string,text:string}|null
	 */
	protected static function notice(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a fixed message is chosen; nothing is changed.
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		$text = match ( $code ) {
			'bad_connection' => __( 'Fill in the database server, port, database name, user and table prefix (letters, digits and _ only).', 'bs-store' ),
			'bad_folder'     => __( 'The shop folder must be a full path of a folder on this server, for example /var/www/shop.', 'bs-store' ),
			'no_connection'  => __( 'The database could not be reached with these details. Check the server, port, name, user and password.', 'bs-store' ),
			'not_a_shop'     => static::not_a_shop(),
			'confirm'        => __( 'Tick the box that confirms taking the import back.', 'bs-store' ),
			'expired'        => __( 'This import is no longer open. Start again.', 'bs-store' ),
			default          => '',
		};

		return '' === $text ? null : array(
			'type' => 'error',
			'text' => $text,
		);
	}
}
