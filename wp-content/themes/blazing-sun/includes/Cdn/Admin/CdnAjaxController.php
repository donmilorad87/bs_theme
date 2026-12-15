<?php
/**
 * AJAX endpoints for the Optimization → CDN tab.
 *
 *  - bs_admin_cdn_save  Save the provider and its connection fields.
 *  - bs_admin_cdn_test  Prove the connection works end to end.
 *  - bs_admin_cdn_sync  Copy the next few media files to the bucket.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cdn\Admin;

use BlazingSun\Cdn\CdnSettings;
use BlazingSun\Cdn\MediaSync;

final class CdnAjaxController {

	public const NONCE_ACTION = 'bs_cdn_admin_nonce';

	private const CAPABILITY = 'manage_options';

	private const BATCH_SIZE = 3;

	public static function register(): void {
		$controller = new self();
		add_action( 'wp_ajax_bs_admin_cdn_save', array( $controller, 'handle_save' ) );
		add_action( 'wp_ajax_bs_admin_cdn_test', array( $controller, 'handle_test' ) );
		add_action( 'wp_ajax_bs_admin_cdn_sync', array( $controller, 'handle_sync' ) );
	}

	public function handle_save(): void {
		$this->verify();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in verify(); JSON is decoded and sanitized field by field in CdnSettings::with_input().
		$input = json_decode( isset( $_POST['input'] ) ? (string) wp_unslash( $_POST['input'] ) : '', true );
		if ( ! is_array( $input ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid CDN settings.', 'blazing-sun' ) ), 400 );
		}
		update_option( CdnSettings::OPTION, CdnSettings::load()->with_input( $input ) );

		$settings = CdnSettings::load();
		if ( $settings->is_push() && null === $settings->storage() ) {
			wp_send_json_error( array( 'message' => __( 'Saved, but the bucket, access key and secret key are all required before files can be uploaded.', 'blazing-sun' ) ) );
		}
		wp_send_json_success(
			array(
				'message'   => __( 'CDN settings saved.', 'blazing-sun' ),
				'push'      => $settings->is_push(),
				'remaining' => $settings->is_push() ? MediaSync::pending( $settings->target(), 0, 1 )['remaining'] : 0,
			)
		);
	}

	public function handle_test(): void {
		$this->verify();
		$settings = CdnSettings::load();
		$storage  = $settings->storage();
		if ( CdnSettings::PULL === $settings->provider() ) {
			$error = $this->fetch_error( rtrim( $settings->fields()['url'] ?? '', '/' ) . '/wp-includes/images/blank.gif', null );
		} elseif ( null === $storage ) {
			$error = __( 'Save a push provider with bucket and keys first.', 'blazing-sun' );
		} else {
			$error = $this->round_trip_error( $settings );
		}
		if ( '' !== $error ) {
			wp_send_json_error( array( 'message' => $error ) );
		}
		wp_send_json_success( array( 'message' => __( 'Connection works: files can be stored and are publicly readable.', 'blazing-sun' ) ) );
	}

	public function handle_sync(): void {
		$this->verify();
		$settings = CdnSettings::load();
		$storage  = $settings->storage();
		if ( null === $storage ) {
			wp_send_json_error( array( 'message' => __( 'No push provider is active.', 'blazing-sun' ) ) );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in verify().
		$after_id = isset( $_POST['after_id'] ) ? absint( wp_unslash( $_POST['after_id'] ) ) : 0;
		$sync     = new MediaSync( $storage, $settings );
		$totals   = array(
			'uploaded' => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'error'    => '',
			'after_id' => $after_id,
		);
		foreach ( MediaSync::pending( $settings->target(), $after_id, self::BATCH_SIZE )['ids'] as $id ) {
			$one                 = $sync->sync_attachment( $id );
			$totals['uploaded'] += $one['uploaded'];
			$totals['skipped']  += $one['skipped'];
			$totals['failed']   += $one['failed'];
			$totals['error']     = '' !== $one['error'] ? $one['error'] : $totals['error'];
			$totals['after_id']  = $id;
		}
		/* "left" = attachments after the cursor; failed ones stay pending for the next run. */
		$totals['left'] = MediaSync::pending( $settings->target(), $totals['after_id'], 1 )['remaining'];
		wp_send_json_success( $totals );
	}

	/**
	 * Upload a small file, read it back through the public URL, delete it.
	 */
	private function round_trip_error( CdnSettings $settings ): string {
		$storage = $settings->storage();
		$file    = wp_tempnam( 'bs-cdn-test' );
		$token   = wp_generate_password( 24, false );
		$key     = $settings->key_for( 'bs-cdn-test-' . strtolower( $token ) . '.txt' );
		if ( null === $storage || ! is_string( $file ) || false === file_put_contents( $file, $token ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temp file from wp_tempnam().
			return __( 'Could not create a temporary test file.', 'blazing-sun' );
		}
		$uploaded = $storage->put( $key, $file, 'text/plain' );
		wp_delete_file( $file );
		if ( ! $uploaded ) {
			/* translators: %s: error reported by the storage provider */
			return sprintf( __( 'Upload failed: %s', 'blazing-sun' ), $storage->last_error() );
		}
		$base  = $settings->media_base_url( (string) wp_upload_dir()['baseurl'] );
		$error = $this->fetch_error( $base . '/' . basename( $key ), $token );
		$storage->delete( $key );
		return $error;
	}

	/**
	 * '' when the URL answers 200 (and contains $expected_body, when given).
	 */
	private function fetch_error( string $url, ?string $expected_body ): string {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- one admin-triggered check of an administrator-configured URL.
		$response = wp_remote_get( $url, array( 'timeout' => 10 ) ); // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- remote CDN edge can be slow on first hit.
		if ( is_wp_error( $response ) ) {
			/* translators: 1: URL, 2: error message */
			return sprintf( __( 'Could not reach %1$s: %2$s', 'blazing-sun' ), $url, $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code || ( null !== $expected_body && wp_remote_retrieve_body( $response ) !== $expected_body ) ) {
			/* translators: 1: URL, 2: HTTP status code */
			return sprintf( __( '%1$s answered HTTP %2$d. Visitors could not load media from there: check the public URL and that files are publicly readable.', 'blazing-sun' ), $url, $code );
		}
		return '';
	}

	private function verify(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'blazing-sun' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}
}
