<?php
/**
 * Answers to customer service conversations.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Contact;
use BlazingSun\Store\Model\CustomerMessage;
use BlazingSun\Store\Model\CustomerThread;

/**
 * A reply is stored as a message of the thread and emailed to the customer; a thread whose reply was sent is closed, as in thirty bees.
 */
final class CustomerThreadService {

	/**
	 * Stores a reply and emails it to the thread's address.
	 *
	 * @param CustomerThread $thread      Thread answered.
	 * @param string         $message     Reply, plain text.
	 * @param int            $employee_id WordPress user who replies.
	 * @return bool Whether the reply was stored and sent (a failure is logged).
	 */
	public static function reply( CustomerThread $thread, string $message, int $employee_id ): bool {
		$reply = new CustomerMessage(
			array(
				'id_customer_thread' => $thread->id(),
				'id_employee'        => $employee_id,
				'message'            => $message,
				'read'               => 1,
			)
		);
		if ( '' === trim( $message ) || ! $reply->save() ) {
			return false;
		}
		/* translators: %d: number of the conversation. */
		$subject = sprintf( __( 'An answer to your message #%d', 'bs-store' ), $thread->id() );
		$headers = self::headers( Contact::find( (int) $thread->get( 'id_contact' ) ) );
		if ( ! wp_mail( (string) $thread->get( 'email' ), $subject, $message, $headers ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed email must leave a trace.
			error_log( '[bs-store] Sending the reply to customer thread ' . $thread->id() . ' failed.' );
			return false;
		}
		$thread->set( 'status', 'closed' );

		return $thread->save();
	}

	/**
	 * Mail headers of a reply: answers go back to the contact's address. The sender stays the site's, so the email is not taken for spam.
	 *
	 * @param Contact|null $contact Contact the thread is assigned to.
	 * @return string[]
	 */
	public static function headers( ?Contact $contact ): array {
		$email = null === $contact ? '' : sanitize_email( (string) $contact->get( 'email' ) );
		if ( '' === $email ) {
			return array();
		}
		$name = trim( str_replace( array( '"', ',', '<', '>', "\r", "\n" ), '', (string) $contact->get( 'name' ) ) );

		return array( sprintf( 'Reply-To: %s <%s>', $name, $email ) );
	}
}
