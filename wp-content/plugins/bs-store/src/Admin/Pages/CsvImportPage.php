<?php
/**
 * Advanced Parameters → CSV Import: upload a file, map its columns, import it in chunks, read the result.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Log;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CsvImport\ColumnMapper;
use BlazingSun\Store\Service\CsvImport\CsvReader;
use BlazingSun\Store\Service\CsvImport\ImporterInterface;
use BlazingSun\Store\Service\CsvImport\ImportRunner;
use BlazingSun\Store\Service\Logger;

/**
 * The import of each user is an option holding ImportRunner's state plus: entity, name, step (map | run | done),
 * delete_all, send_emails, size. The file sits in a private folder under uploads with an unguessable name
 * (the folder also refuses web access on Apache); it is deleted when the import ends or is cancelled.
 */
final class CsvImportPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-csv-import';

	private const OPTION = 'bs_store_csv_import_';

	/** Lines shown in the preview. */
	private const PREVIEW = 10;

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
	 * Adds the form handlers.
	 */
	public function register(): void {
		foreach ( array( 'upload', 'start', 'chunk', 'cancel', 'sample' ) as $step ) {
			add_action( 'admin_post_bs_store_import_' . $step, array( $this, 'handle_' . $step ) );
		}
	}

	/**
	 * Address of the page.
	 *
	 * @param array<string,string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Address of a sample file.
	 *
	 * @param string $entity Entity.
	 */
	public static function sample_url( string $entity ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bs_store_import_sample',
					'entity' => $entity,
				),
				admin_url( 'admin-post.php' )
			),
			'bs_store_import_sample'
		);
	}

	/**
	 * Step 1: stores the uploaded file and the chosen options.
	 */
	public function handle_upload(): void {
		self::check( 'bs_store_import_upload' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check().
		$entity   = sanitize_key( wp_unslash( $_POST['entity'] ?? '' ) );
		$sep      = self::separator( sanitize_text_field( wp_unslash( $_POST['separator'] ?? '' ) ), ';' );
		$multiple = self::separator( sanitize_text_field( wp_unslash( $_POST['multiple_separator'] ?? '' ) ), ',' );
		$flags    = array();
		foreach ( array( 'delete_all', 'reference_key', 'force_ids', 'send_emails' ) as $flag ) {
			$flags[ $flag ] = ! empty( $_POST[ $flag ] );
		}
		// phpcs:enable
		if ( ! isset( ImportRunner::entities()[ $entity ] ) || $sep === $multiple ) {
			self::back( 'bad_options' );
		}
		$this->clear( $this->state() );
		$stored = self::store_upload();
		if ( is_string( $stored ) ) {
			self::back( $stored );
		}
		$this->save(
			array_merge(
				ImportRunner::initial_state( $stored['file'], $sep, $multiple, array(), 1 ),
				$flags,
				array(
					'entity' => $entity,
					'name'   => $stored['name'],
					'size'   => $stored['size'],
					'step'   => 'map',
				)
			)
		);
		self::back( '' );
	}

	/**
	 * Step 2: checks the mapping, deletes the old rows when asked, and starts the import.
	 */
	public function handle_start(): void {
		self::check( 'bs_store_import_start' );
		$state = $this->state();
		if ( 'map' !== ( $state['step'] ?? '' ) ) {
			self::back( 'expired' );
		}
		$importer = $this->importer( (string) $state['entity'] );
		$preview  = self::preview( $state );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check().
		$posted           = isset( $_POST['mapping'] ) && is_array( $_POST['mapping'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['mapping'] ) ) : array();
		$state['mapping'] = ColumnMapper::clean_mapping( $posted, $importer->columns(), $preview['count'] );
		$state['skip']    = absint( wp_unslash( $_POST['skip'] ?? 1 ) );
		$confirmed        = ! empty( $_POST['delete_confirm'] );
		// phpcs:enable
		$this->save( $state );
		if ( array() !== ColumnMapper::missing_required( $state['mapping'], $importer->columns() ) ) {
			self::back( 'missing' );
		}
		if ( $state['delete_all'] && ! $confirmed ) {
			self::back( 'confirm' );
		}
		if ( $state['delete_all'] && ! $importer->delete_all() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] CSV import: deleting all ' . $state['entity'] . ' failed.' );
			self::back( 'delete_failed' );
		}
		$state['step'] = 'run';
		$this->save( $state );
		self::back( '' );
	}

	/**
	 * Step 3: imports the next chunk of lines.
	 */
	public function handle_chunk(): void {
		self::check( 'bs_store_import_chunk' );
		$state = $this->state();
		if ( 'run' !== ( $state['step'] ?? '' ) ) {
			self::back( 'expired' );
		}
		if ( empty( $state['send_emails'] ) ) {
			add_filter( 'wp_send_new_user_notification_to_user', '__return_false' );
			add_filter( 'wp_send_new_user_notification_to_admin', '__return_false' );
		}
		$state = ( new ImportRunner( $this->importer( (string) $state['entity'] ) ) )->run_chunk( $state );
		if ( $state['done'] ) {
			$state['step'] = 'done';
			$this->log( $state );
			self::delete_file( (string) $state['file'] );
		}
		$this->save( $state );
		self::back( '' );
	}

	/**
	 * Cancels the import (or closes its result) and deletes the file.
	 */
	public function handle_cancel(): void {
		self::check( 'bs_store_import_cancel' );
		$this->clear( $this->state() );
		self::back( '' );
	}

	/**
	 * Sends a sample file of an entity.
	 */
	public function handle_sample(): void {
		self::check( 'bs_store_import_sample' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in check().
		$entity   = sanitize_key( wp_unslash( $_GET['entity'] ?? '' ) );
		$importer = isset( ImportRunner::entities()[ $entity ] ) ? $this->importer( $entity ) : null;
		if ( null === $importer ) {
			wp_die( esc_html__( 'Unknown kind of import.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $entity . '_import.csv"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download, not HTML; the content is the plugin's own column list.
		echo "\xEF\xBB\xBF" . ImportRunner::sample( $importer, ';' );
		exit;
	}

	/**
	 * Prints the page for the current step.
	 */
	public function render(): void {
		$state = $this->state();
		$step  = (string) ( $state['step'] ?? 'upload' );
		if ( 'run' === $step ) {
			$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
			wp_enqueue_script( 'bs-store-csv-import', plugins_url( 'assets/js/admin/csv-import.js', $this->plugin_file ), array(), $version, true );
		}
		$importer = isset( $state['entity'] ) ? $this->importer( (string) $state['entity'] ) : null;
		$preview  = 'map' === $step ? self::preview( $state ) : null;
		$columns  = null === $importer ? array() : $importer->columns();
		$bs_store = array(
			'step'     => $step,
			'state'    => $state,
			'entities' => ImportRunner::entities(),
			'columns'  => $columns,
			'preview'  => $preview,
			'mapping'  => null === $preview ? array() : self::mapping( $state, $preview, $columns ),
			'max_size' => wp_max_upload_size(),
			'notice'   => self::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/csv-import.php';
	}

	/**
	 * The importer of an entity, with the services it needs.
	 *
	 * @param string $entity Entity.
	 */
	private function importer( string $entity ): ImporterInterface {
		global $wpdb;
		$needs_stock = in_array( $entity, array( 'products', 'combinations' ), true );
		$importer    = ImportRunner::importer( $entity, $wpdb, $needs_stock ? StockManagementPage::services( $this->config )[1] : null, $this->config );
		if ( null === $importer ) {
			self::back( 'expired' );
		}

		return $importer;
	}

	/**
	 * The first lines of the file, the header and the widest line's column count.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array{rows:array<int,array<int,string>>,header:array<int,string>,count:int}
	 */
	private static function preview( array $state ): array {
		$rows = array_values( array_filter( CsvReader::read( (string) $state['file'], (string) $state['separator'], 0, self::PREVIEW + 5 )['rows'] ) );
		$rows = array_slice( $rows, 0, self::PREVIEW );

		return array(
			'rows'   => $rows,
			'header' => $rows[0] ?? array(),
			'count'  => array() === $rows ? 0 : max( array_map( 'count', $rows ) ),
		);
	}

	/**
	 * The mapping shown: the one chosen before, else guessed from the header.
	 *
	 * @param array<string,mixed>                 $state   State.
	 * @param array{header:array<int,string>}     $preview Preview.
	 * @param array<string,array<string,mixed>>   $columns Importer columns.
	 * @return array<int,string>
	 */
	private static function mapping( array $state, array $preview, array $columns ): array {
		return array() !== $state['mapping'] ? (array) $state['mapping'] : ColumnMapper::auto_map( $preview['header'], $columns );
	}

	/**
	 * Moves the upload into the private folder after checking it.
	 *
	 * @return array{file:string,name:string,size:int}|string Stored file, or a notice code.
	 */
	private static function store_upload(): array|string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; the temporary path is checked with is_uploaded_file().
		$upload = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : array();
		// phpcs:enable
		$tmp  = (string) ( $upload['tmp_name'] ?? '' );
		$name = sanitize_file_name( (string) ( $upload['name'] ?? '' ) );
		$size = (int) ( $upload['size'] ?? 0 );
		if ( UPLOAD_ERR_OK !== (int) ( $upload['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return UPLOAD_ERR_INI_SIZE === (int) ( $upload['error'] ?? 0 ) ? 'too_big' : 'upload_failed';
		}
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'csv', 'txt' ), true ) || ! CsvReader::looks_like_text( $tmp ) ) {
			return 'bad_file';
		}
		if ( $size > wp_max_upload_size() ) {
			return 'too_big';
		}
		$folder = self::folder();
		$file   = '' === $folder ? '' : $folder . '/' . wp_generate_password( 32, false ) . '.csv';
		if ( '' === $file || ! move_uploaded_file( $tmp, $file ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] CSV import: the upload could not be moved to ' . $folder );
			return 'upload_failed';
		}

		return array(
			'file' => $file,
			'name' => $name,
			'size' => $size,
		);
	}

	/**
	 * The private import folder, created with a deny-all .htaccess and an empty index.php; '' when it cannot be made.
	 */
	private static function folder(): string {
		$folder = wp_upload_dir()['basedir'] . '/bs-store-private/import';
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}
		foreach ( array(
			dirname( $folder ) . '/.htaccess' => "Require all denied\nDeny from all\n",
			dirname( $folder ) . '/index.php' => "<?php\n// Silence is golden.\n",
			$folder . '/index.php'            => "<?php\n// Silence is golden.\n",
		) as $path => $content ) {
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard files in a folder the plugin owns.
			}
		}

		return $folder;
	}

	/**
	 * Deletes an import file, only inside the private folder.
	 *
	 * @param string $file File.
	 */
	private static function delete_file( string $file ): void {
		$folder = wp_upload_dir()['basedir'] . '/bs-store-private/import/';
		if ( str_starts_with( $file, $folder ) && is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * Writes the summary line to the store log.
	 *
	 * @param array<string,mixed> $state Finished state.
	 */
	private function log( array $state ): void {
		global $wpdb;
		$message = sprintf( 'CSV import of %s from %s: %d created, %d updated, %d skipped.', $state['entity'], $state['name'], $state['created'], $state['updated'], $state['skipped'] );
		( new Logger( $wpdb, $this->config ) )->add( $message, $state['skipped'] > 0 ? Log::WARNING : Log::INFORMATIVE, 0, 'csv_import' );
	}

	/**
	 * The current user's import, empty when there is none.
	 *
	 * @return array<string,mixed>
	 */
	private function state(): array {
		$state = get_option( self::OPTION . get_current_user_id(), array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Saves the current user's import.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private function save( array $state ): void {
		update_option( self::OPTION . get_current_user_id(), $state, false );
	}

	/**
	 * Forgets an import and deletes its file.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private function clear( array $state ): void {
		self::delete_file( (string) ( $state['file'] ?? '' ) );
		delete_option( self::OPTION . get_current_user_id() );
	}

	/**
	 * Capability and nonce of a handler.
	 *
	 * @param string $action Nonce action.
	 */
	private static function check( string $action ): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * A separator typed in the form: its first character, unless it is a letter, digit, quote or space.
	 *
	 * @param mixed  $value    Posted value.
	 * @param string $fallback Default.
	 */
	private static function separator( $value, string $fallback ): string {
		$char = is_string( $value ) ? substr( trim( $value ), 0, 1 ) : '';

		return 1 === preg_match( '/^[^\w\s"\']$/', $char ) ? $char : $fallback;
	}

	/**
	 * Back to the page, with a notice code ('' for none).
	 *
	 * @param string $notice Notice code.
	 */
	private static function back( string $notice ): never {
		wp_safe_redirect( self::url( '' === $notice ? array() : array( 'bs_store_notice' => $notice ) ) );
		exit;
	}

	/**
	 * The notice for the code in the address.
	 *
	 * @return array{type:string,text:string}|null
	 */
	private static function notice(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a fixed message is chosen; nothing is changed.
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		$text = match ( $code ) {
			'bad_options'   => __( 'Choose what to import, and two different separators.', 'bs-store' ),
			'upload_failed' => __( 'The file could not be uploaded. Try again.', 'bs-store' ),
			'too_big'       => __( 'The file is larger than this site accepts. Split it into smaller files.', 'bs-store' ),
			'bad_file'      => __( 'Only .csv or .txt text files can be imported.', 'bs-store' ),
			'missing'       => __( 'Some required fields have no column yet. Choose a column for every field marked with *.', 'bs-store' ),
			'confirm'       => __( 'Tick the box that confirms deleting everything before the import, or start a new import without deleting.', 'bs-store' ),
			'delete_failed' => __( 'The old data could not be deleted, so nothing was imported. Try again.', 'bs-store' ),
			'expired'       => __( 'This import is no longer open. Start a new one.', 'bs-store' ),
			default         => '',
		};

		return '' === $text ? null : array(
			'type' => 'error',
			'text' => $text,
		);
	}
}
