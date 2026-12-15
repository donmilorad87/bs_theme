<?php
/**
 * ContactFormsAjaxController — list/get/save/delete contact forms +
 * unread messages counter.
 *
 * Heavy payload sanitization lives in its own ContactFormSanitizer
 * collaborator to keep this class focused on AJAX orchestration.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Cpt\ContactFormCpt;
use BlazingSun\Cpt\ContactMessageCpt;
use BlazingSun\Seo\Admin\AjaxRequestParser;
use WP_Query;

final class ContactFormsAjaxController {

	private const FORMS_NONCE = 'bs_admin_save_contact_form_nonce';
	private const COUNT_NONCE = 'bs_admin_get_contact_messages_count_nonce';

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly ContactFormSanitizer $sanitizer,
	) {}

	public function list_forms(): void {
		$this->parser->verify( self::FORMS_NONCE );
		wp_send_json_success( array( 'forms' => ContactFormCpt::get_forms() ) );
	}

	public function get_form(): void {
		$this->parser->verify( self::FORMS_NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( $form_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'blazing-sun' ) ) );
		}

		$form = ContactFormCpt::get_form( $form_id );
		if ( empty( $form ) ) {
			wp_send_json_error( array( 'message' => __( 'Form not found.', 'blazing-sun' ) ) );
		}

		wp_send_json_success( $form );
	}

	public function save_form(): void {
		$this->parser->verify( self::FORMS_NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; JSON decoded + sanitized below.
		$raw     = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '';
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;

		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid contact form data.', 'blazing-sun' ) ) );
			return;
		}

		$form_id = isset( $decoded['id'] ) ? absint( $decoded['id'] ) : 0;
		$title   = isset( $decoded['title'] ) ? sanitize_text_field( (string) $decoded['title'] ) : '';
		if ( '' === $title ) {
			$title = __( 'Untitled Form', 'blazing-sun' );
		}

		$email_enabled = function_exists( 'bs_email_enabled' ) ? bs_email_enabled() : true;
		$config        = $this->sanitizer->sanitize( $decoded, $email_enabled );

		$form_id = $this->upsert_form( $form_id, $title );
		if ( null === $form_id ) {
			return;
		}

		update_post_meta( $form_id, '_bs_contact_form_config', wp_json_encode( $config ) );

		wp_send_json_success(
			array(
				'message' => __( 'Contact form saved.', 'blazing-sun' ),
				'forms'   => ContactFormCpt::get_forms(),
				'form'    => ContactFormCpt::get_form( $form_id ),
			),
		);
	}

	public function delete_form(): void {
		$this->parser->verify( self::FORMS_NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		if ( $form_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'blazing-sun' ) ) );
		}

		$post = get_post( $form_id );
		if ( ! $post || ContactFormCpt::POST_TYPE !== $post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Form not found.', 'blazing-sun' ) ) );
		}

		wp_delete_post( $form_id, true );

		wp_send_json_success(
			array(
				'message' => __( 'Contact form deleted.', 'blazing-sun' ),
				'forms'   => ContactFormCpt::get_forms(),
			),
		);
	}

	public function get_unread_messages_count(): void {
		$this->parser->verify( self::COUNT_NONCE );

		$query = new WP_Query(
			array(
				'post_type'      => ContactMessageCpt::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin unread-count query.
					array(
						'key'   => '_bs_msg_is_read',
						'value' => '0',
					),
				),
			),
		);

		wp_send_json_success( array( 'count' => (int) $query->found_posts ) );
	}

	private function upsert_form( int $form_id, string $title ): ?int {
		if ( $form_id > 0 ) {
			$post = get_post( $form_id );
			if ( ! $post || ContactFormCpt::POST_TYPE !== $post->post_type ) {
				wp_send_json_error( array( 'message' => __( 'Form not found.', 'blazing-sun' ) ) );
				return null;
			}
			$update = wp_update_post(
				array(
					'ID'         => $form_id,
					'post_title' => $title,
				),
				true,
			);
			if ( is_wp_error( $update ) ) {
				wp_send_json_error( array( 'message' => __( 'Failed to update form.', 'blazing-sun' ) ) );
				return null;
			}
			return $form_id;
		}

		$new_id = wp_insert_post(
			array(
				'post_type'   => ContactFormCpt::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true,
		);
		if ( is_wp_error( $new_id ) || 0 === $new_id ) {
			wp_send_json_error( array( 'message' => __( 'Failed to create form.', 'blazing-sun' ) ) );
			return null;
		}
		return (int) $new_id;
	}
}
