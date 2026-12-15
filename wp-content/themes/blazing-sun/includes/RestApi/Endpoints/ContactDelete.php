<?php
/**
 * REST Contact Delete Endpoint
 *
 * Deletes a contact message.
 * POST /wp-json/blazing-sun-auth/v1/contact/delete
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\RestApi\RestLogger;
use BlazingSun\Cpt\ContactMessageCpt;

class ContactDelete {

	use RestLogger;

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/contact/delete';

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
				),
			)
		);
	}

	/**
	 * Handle the request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );

		$message_id = (int) $request->get_param( 'message_id' );

		assert( $message_id > 0, 'Message ID must be positive' );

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

		$deleted_post = (bool) wp_delete_post( $message_id, true );
		if ( ! $deleted_post ) {
			$this->log( 'Server error: wp_delete_post failed, message_id=' . $message_id );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Failed to delete message.', 'blazing-sun' ),
				),
				500
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Message deleted.', 'blazing-sun' ),
			),
			200
		);
	}
}
