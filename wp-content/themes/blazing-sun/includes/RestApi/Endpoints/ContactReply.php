<?php
/**
 * REST Contact Reply Endpoint
 *
 * Sends a reply to a contact message from an authenticated user.
 * POST /wp-json/blazing-sun-auth/v1/contact/reply
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\RestApi\RestLogger;
use BlazingSun\Cpt\ContactMessageCpt;
use BlazingSun\Services\MailService;
use BlazingSun\Services\EmailTemplate;

class ContactReply {

	use RestLogger;

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/contact/reply';
	const MAX_REPLIES    = 100;

	/**
	 * Register the route.
	 */
	public function register() {
		assert( function_exists( 'register_rest_route' ), 'register_rest_route must exist' );

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'message_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
					'reply_body' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);
	}

	/**
	 * Handle the reply request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );

		$message_id = (int) $request->get_param( 'message_id' );
		$reply_body = $request->get_param( 'reply_body' );

		assert( $message_id > 0, 'Message ID must be positive' );
		assert( is_string( $reply_body ) && strlen( $reply_body ) > 0, 'Reply body must be non-empty' );

		$post             = get_post( $message_id );
		$has_post_message = ( $post && ContactMessageCpt::POST_TYPE === $post->post_type );

		if ( ! $has_post_message ) {
			$this->log( 'Not found: message_id=' . $message_id );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Message not found.', 'blazing-sun' ),
				),
				404
			);
		}

		$msg_user_id = (int) get_post_meta( $message_id, '_bs_msg_user_id', true );

		$email_enabled = true;
		if ( function_exists( 'bs_email_enabled' ) ) {
			$email_enabled = bs_email_enabled();
		}

		if ( $msg_user_id < 1 ) {
			if ( ! $email_enabled ) {
				$this->log( 'Validation failed: guest reply blocked (email disabled), message_id=' . $message_id );
				return new \WP_REST_Response(
					array(
						'success' => false,
						'message' => __( 'Email replies are disabled.', 'blazing-sun' ),
					),
					400
				);
			}

			$sender_email = (string) get_post_meta( $message_id, '_bs_msg_sender_email', true );
			if ( empty( $sender_email ) || ! is_email( $sender_email ) ) {
				$this->log( 'Validation failed: guest reply missing sender email, message_id=' . $message_id );
				return new \WP_REST_Response(
					array(
						'success' => false,
						'message' => __( 'Guest email not available for reply.', 'blazing-sun' ),
					),
					400
				);
			}
		}

		$current_user = wp_get_current_user();
		$replies      = array();

		$replies_raw = get_post_meta( $message_id, '_bs_msg_replies', true );
		$decoded     = json_decode( $replies_raw, true );
		if ( is_array( $decoded ) ) {
			$replies = $decoded;
		}

		if ( ! is_array( $replies ) ) {
			$replies = array();
		}

		if ( count( $replies ) >= self::MAX_REPLIES ) {
			$this->log( 'Validation failed: max replies reached, message_id=' . $message_id );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Maximum replies reached.', 'blazing-sun' ),
				),
				400
			);
		}

		$reply = array(
			'author_id'   => $current_user->ID,
			'author_name' => $current_user->display_name,
			'body'        => $reply_body,
			'date'        => current_time( 'mysql' ),
		);

		$replies[] = $reply;

		update_post_meta( $message_id, '_bs_msg_replies', wp_json_encode( $replies ) );
		update_post_meta( $message_id, '_bs_msg_is_read', '1' );

		$this->send_reply_email( $message_id, $reply_body, $current_user->display_name );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Reply sent successfully.', 'blazing-sun' ),
				'data'    => array(
					'reply' => $reply,
				),
			),
			200
		);
	}

	/**
	 * Send reply email to the original sender.
	 *
	 * @param int    $message_id Message post ID.
	 * @param string $reply_body Reply text.
	 * @param string $admin_name Admin display name.
	 */
	private function send_reply_email( $message_id, $reply_body, $admin_name ) {
		assert( $message_id > 0, 'Message ID must be positive' );
		assert( is_string( $reply_body ), 'Reply body must be a string' );

		$email_enabled = true;
		if ( function_exists( 'bs_email_enabled' ) ) {
			$email_enabled = bs_email_enabled();
		}
		if ( ! $email_enabled ) {
			return;
		}

		$sender_email = (string) get_post_meta( $message_id, '_bs_msg_sender_email', true );
		if ( empty( $sender_email ) || ! is_email( $sender_email ) ) {
			$msg_user_id = (int) get_post_meta( $message_id, '_bs_msg_user_id', true );
			if ( $msg_user_id > 0 ) {
				$user = get_user_by( 'id', $msg_user_id );
				if ( $user && ! empty( $user->user_email ) ) {
					$sender_email = $user->user_email;
				}
			}
		}

		if ( empty( $sender_email ) || ! is_email( $sender_email ) ) {
			return;
		}

		$original_subject = get_the_title( $message_id );
		if ( '' === $original_subject ) {
			$original_subject = __( 'Contact Message', 'blazing-sun' );
		}
		$email_tpl    = new EmailTemplate();
		$mail_service = new MailService();
		$html         = $email_tpl->contact_reply( $original_subject, $reply_body, $admin_name );
		$subject      = $email_tpl->subject(
			'contact_reply',
			__( 'Reply to Your Message', 'blazing-sun' ) . ' — ' . get_bloginfo( 'name' ),
			array(
				'subject'    => $original_subject,
				'reply'      => $reply_body,
				'admin_name' => $admin_name,
			)
		);

		$mail_service->send( $sender_email, $subject, $html );
	}
}
