<?php
/**
 * Handles the record forms of the GDPR admin page (admin-post.php): request
 * workflow, export and erasure for a request, policy versions, the Art. 30
 * register and the Art. 33/34 breach log.
 *
 * @package BlazingSun\Gdpr\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr\Admin;

use BlazingSun\Gdpr\BreachLog;
use BlazingSun\Gdpr\Csv;
use BlazingSun\Gdpr\ExportArchive;
use BlazingSun\Gdpr\GdprMailer;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\Gdpr\Policies;
use BlazingSun\Gdpr\ProcessingRegister;
use BlazingSun\Gdpr\RequestService;

final class GdprRecordsController {

	/** admin-post action => method. */
	public const ACTIONS = array(
		'bs_admin_gdpr_request'        => 'request_action',
		'bs_admin_gdpr_request_export' => 'request_export',
		'bs_admin_gdpr_request_erase'  => 'request_erase',
		'bs_admin_gdpr_policy'         => 'publish_policy',
		'bs_admin_gdpr_processing'     => 'save_processing',
		'bs_admin_gdpr_processing_csv' => 'export_processing',
		'bs_admin_gdpr_breach'         => 'save_breach',
		'bs_admin_gdpr_breach_notify'  => 'notify_breach',
	);
	/** Per-user transient with a refused form's errors and values, read back by the view. */
	public const FORM_TRANSIENT = 'bs_gdpr_form_';

	private RequestService $requests;
	private PersonalData $personal_data;
	private Policies $policies;
	private ProcessingRegister $register;
	private BreachLog $breaches;
	private GdprMailer $mailer;

	public function __construct( ?RequestService $requests = null, ?PersonalData $personal_data = null, ?Policies $policies = null, ?ProcessingRegister $register = null, ?BreachLog $breaches = null, ?GdprMailer $mailer = null ) {
		$this->requests      = $requests ?? bs_container()->get( RequestService::class );
		$this->personal_data = $personal_data ?? bs_container()->get( PersonalData::class );
		$this->policies      = $policies ?? new Policies();
		$this->register      = $register ?? new ProcessingRegister();
		$this->breaches      = $breaches ?? new BreachLog();
		$this->mailer        = $mailer ?? new GdprMailer();
	}

	/**
	 * A posted field, unslashed; arrays and missing fields give ''.
	 */
	private static function post( string $field ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() checked the nonce; callers sanitise for their use.
		$value = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : '';

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * @return array<string,mixed> The posted record fields (array `bs_record`).
	 */
	private static function record(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() checked the nonce; every field is cleaned by the record's clean().
		$raw = isset( $_POST['bs_record'] ) && is_array( $_POST['bs_record'] ) ? wp_unslash( $_POST['bs_record'] ) : array();

		return $raw;
	}

	/**
	 * Keeps a refused form for the next page view.
	 *
	 * @param array<int,string>   $errors Messages.
	 * @param array<string,mixed> $values Entered values.
	 */
	private static function refuse( string $view, array $errors, array $values, array $args = array() ): void {
		set_transient( self::FORM_TRANSIENT . get_current_user_id(), compact( 'errors', 'values' ), 5 * MINUTE_IN_SECONDS );
		GdprAdminController::back( $view, $args + array( 'bs_error' => 1 ) );
	}

	/** Start, note, extend, complete or reject a request. */
	public function request_action(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_request' );
		$id    = absint( self::post( 'request_id' ) );
		$error = $this->requests->act( $id, get_current_user_id(), sanitize_key( self::post( 'op' ) ), sanitize_textarea_field( self::post( 'text' ) ), absint( self::post( 'days' ) ) );
		if ( '' !== $error ) {
			self::refuse( 'requests', array( $error ), array(), array( 'bs_request' => $id ) );
		}
		GdprAdminController::back(
			'requests',
			array(
				'bs_request' => $id,
				'bs_saved'   => 1,
			)
		);
	}

	/**
	 * The request row, or back to the list.
	 *
	 * @return array<string,mixed>
	 */
	private function request_or_back( int $id ): array {
		$request = $this->requests->store()->find( $id );
		if ( null === $request ) {
			self::refuse( 'requests', array( __( 'Request not found.', 'blazing-sun' ) ), array() );
		}

		return (array) $request;
	}

	/**
	 * A request whose email address was confirmed, or back to it: anyone can
	 * file a request in someone else's name, so data is exported or erased
	 * only for a proven address.
	 *
	 * @return array<string,mixed>
	 */
	private function verified_request_or_back( int $id ): array {
		$request = $this->request_or_back( $id );
		if ( 'unverified' === $request['status'] ) {
			self::refuse( 'requests', array( __( 'The email address of this request is not verified yet.', 'blazing-sun' ) ), array(), array( 'bs_request' => $id ) );
		}

		return $request;
	}

	/** Downloads everything the exporters find for the request's email address as a ZIP. */
	public function request_export(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_request_export' );
		$request = $this->verified_request_or_back( absint( self::post( 'request_id' ) ) );
		$email   = (string) $request['email'];
		$user    = get_user_by( 'email', $email );
		try {
			$zip = ExportArchive::zip( ExportArchive::document( $user ? (int) $user->ID : 0, $email, $this->personal_data->export_all( $email ) ) );
		} catch ( \RuntimeException $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed export must leave a trace; the request id only.
			error_log( 'Blazing Sun GDPR: export of request ' . (int) $request['id'] . ' failed: ' . $error->getMessage() );
			self::refuse( 'requests', array( __( 'The export could not be created.', 'blazing-sun' ) ), array(), array( 'bs_request' => (int) $request['id'] ) );
			return;
		}
		$this->requests->log( (int) $request['id'], (string) get_current_user_id(), 'exported' );

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="gdpr-export-' . sanitize_file_name( (string) $request['uuid'] ) . '.zip"' );
		header( 'Content-Length: ' . strlen( $zip ) );
		echo $zip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary ZIP download.
		exit;
	}

	/** Runs every eraser for the request's email address. Accounts themselves are not deleted here. */
	public function request_erase(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_request_erase' );
		$request = $this->verified_request_or_back( absint( self::post( 'request_id' ) ) );
		$id      = (int) $request['id'];
		$user    = get_user_by( 'email', (string) $request['email'] );
		if ( '1' !== self::post( 'confirm' ) ) {
			self::refuse( 'requests', array( __( 'Tick the box to confirm the erasure.', 'blazing-sun' ) ), array(), array( 'bs_request' => $id ) );
		}
		if ( $user && user_can( (int) $user->ID, 'edit_posts' ) ) {
			self::refuse( 'requests', array( __( 'This address belongs to a staff account; remove its data by hand.', 'blazing-sun' ) ), array(), array( 'bs_request' => $id ) );
		}
		$clean = $this->personal_data->erase_all( (string) $request['email'] );
		$this->requests->log( $id, (string) get_current_user_id(), 'erased', $clean ? '' : __( 'Some data had to be kept.', 'blazing-sun' ) );

		GdprAdminController::back(
			'requests',
			array(
				'bs_request' => $id,
				'bs_saved'   => 1,
			)
		);
	}

	public function publish_policy(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_policy' );
		$data = Policies::clean( self::record() );
		if ( null === $data || 0 === $this->policies->publish( $data ) ) {
			self::refuse( 'policies', array( __( 'The version could not be published.', 'blazing-sun' ) ), self::record() );
		}
		GdprAdminController::back( 'policies', array( 'bs_saved' => 1 ) );
	}

	/** Saves or (op=delete) deletes one processing activity. */
	public function save_processing(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_processing' );
		$id = absint( self::post( 'record_id' ) );
		if ( 'delete' === self::post( 'op' ) ) {
			$this->register->delete( $id );
			GdprAdminController::back( 'register', array( 'bs_saved' => 1 ) );
		}
		$clean = ProcessingRegister::clean( self::record() );
		$saved = array() === $clean['errors'] ? $this->register->save( $id, $clean['data'] ) : 0;
		if ( 0 === $saved ) {
			self::refuse( 'register', $clean['errors'] ? $clean['errors'] : array( __( 'The record could not be saved.', 'blazing-sun' ) ), self::record(), array( 'bs_edit' => $id > 0 ? $id : 'new' ) );
		}
		GdprAdminController::back( 'register', array( 'bs_saved' => 1 ) );
	}

	/** The Art. 30 register as CSV. */
	public function export_processing(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_processing_csv' );
		Csv::headers( 'processing-register' );
		echo Csv::line( ProcessingRegister::COLUMNS ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells quoted and formula-safe.
		foreach ( $this->register->all() as $row ) {
			$line = array();
			foreach ( ProcessingRegister::COLUMNS as $column ) {
				$line[] = $row[ $column ] ?? '';
			}
			echo Csv::line( $line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells quoted and formula-safe.
		}
		exit;
	}

	/** Saves or (op=delete) deletes one breach. */
	public function save_breach(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_breach' );
		$id = absint( self::post( 'record_id' ) );
		if ( 'delete' === self::post( 'op' ) ) {
			$this->breaches->delete( $id );
			GdprAdminController::back( 'breaches', array( 'bs_saved' => 1 ) );
		}
		$clean = BreachLog::clean( self::record() );
		$saved = array() === $clean['errors'] ? $this->breaches->save( $id, $clean['data'] ) : 0;
		if ( 0 === $saved ) {
			self::refuse( 'breaches', $clean['errors'] ? $clean['errors'] : array( __( 'The breach could not be saved.', 'blazing-sun' ) ), self::record(), array( 'bs_edit' => $id > 0 ? $id : 'new' ) );
		}
		GdprAdminController::back( 'breaches', array( 'bs_saved' => 1 ) );
	}

	/** Emails the breach notice to the listed people, then records when subjects were notified. */
	public function notify_breach(): void {
		GdprAdminController::guard( 'bs_admin_gdpr_breach_notify' );
		$id         = absint( self::post( 'record_id' ) );
		$breach     = $this->breaches->find( $id );
		$subject    = sanitize_text_field( self::post( 'subject' ) );
		$message    = sanitize_textarea_field( self::post( 'message' ) );
		$recipients = GdprAdminData::recipients( self::post( 'recipients' ) );
		if ( null === $breach || '' === $subject || '' === $message || array() === $recipients ) {
			self::refuse( 'breaches', array( __( 'Enter a subject, a message and at least one valid user id or email address.', 'blazing-sun' ) ), array(), array( 'bs_edit' => $id ) );
		}

		$sent = 0;
		foreach ( $recipients as $email ) {
			$sent += $this->mailer->breach_notice( $email, $subject, $message ) ? 1 : 0;
		}
		if ( $sent > 0 && empty( $breach['subjects_notified_at'] ) ) {
			$this->breaches->save( $id, array( 'subjects_notified_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		}
		GdprAdminController::back(
			'breaches',
			array(
				'bs_edit' => $id,
				'bs_sent' => $sent,
			)
		);
	}
}
