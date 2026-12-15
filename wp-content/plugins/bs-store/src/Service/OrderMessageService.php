<?php
/**
 * Messages between the shop and the customer about an order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Contact;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\CustomerMessage;
use BlazingSun\Store\Model\CustomerThread;
use BlazingSun\Store\Model\Order;

/**
 * As in thirty bees, the messages of an order are a customer service conversation (customer_thread with id_order),
 * so they also show on the Customer Service page. A shop message that is not private is emailed to the customer;
 * a customer message is emailed to the shop.
 */
final class OrderMessageService {

	/**
	 * Constructor.
	 *
	 * @param OrderMailer $mailer     Emails.
	 * @param int         $id_contact Contact that receives customers' order messages (BS_MAIL_EMAIL_MESSAGE), 0 = the shop email.
	 */
	public function __construct(
		private readonly OrderMailer $mailer,
		private readonly int $id_contact = 0
	) {}

	/**
	 * Adds a message.
	 *
	 * @param Order  $order       Order.
	 * @param string $message     Message, plain text.
	 * @param int    $id_employee WordPress user writing for the shop, 0 when the customer writes.
	 * @param bool   $is_private  Shop-only note: never shown or sent to the customer.
	 */
	public function add( Order $order, string $message, int $id_employee, bool $is_private = false ): bool {
		$message = trim( sanitize_textarea_field( $message ) );
		$thread  = '' === $message ? null : $this->thread( $order );
		if ( null === $thread ) {
			return false;
		}
		$row = new CustomerMessage(
			array(
				'id_customer_thread' => $thread->id(),
				'id_employee'        => $id_employee,
				'message'            => $message,
				'private'            => $is_private ? 1 : 0,
				'read'               => $id_employee > 0 ? 1 : 0,
			)
		);
		if ( ! $row->save() ) {
			return false;
		}
		$thread->set( 'status', $id_employee > 0 ? 'closed' : 'open' );
		$thread->save();
		if ( $is_private ) {
			return true;
		}

		return $id_employee > 0
			? $this->mailer->message( $order, $message, true, CustomerThreadService::headers( Contact::find( (int) $thread->get( 'id_contact' ) ) ) )
			: $this->mailer->message( $order, $message, false, array(), $this->contact_email( $thread ) );
	}

	/**
	 * Messages of an order, oldest first.
	 *
	 * @param Order $order          Order.
	 * @param bool  $with_private   Include the shop's private notes (back office only).
	 * @return array<int,array{id_employee:int,message:string,private:bool,date_add:string}>
	 */
	public function messages( Order $order, bool $with_private ): array {
		$thread = $this->find_thread( $order );
		if ( null === $thread ) {
			return array();
		}
		$list = array();
		foreach ( CustomerMessage::paginate(
			array(
				'where'    => array( 'id_customer_thread' => $thread->id() ),
				'orderby'  => 'id_customer_message',
				'per_page' => 500,
			)
		)['rows'] as $row ) {
			if ( ! $with_private && 1 === (int) $row->get( 'private' ) ) {
				continue;
			}
			$list[] = array(
				'id_employee' => (int) $row->get( 'id_employee' ),
				'message'     => (string) $row->get( 'message' ),
				'private'     => 1 === (int) $row->get( 'private' ),
				'date_add'    => (string) $row->get( 'date_add' ),
			);
		}

		return $list;
	}

	/**
	 * The order's conversation, created on first use.
	 *
	 * @param Order $order Order.
	 */
	private function thread( Order $order ): ?CustomerThread {
		$thread = $this->find_thread( $order );
		if ( null !== $thread ) {
			return $thread;
		}
		$customer = Customer::find( (int) $order->get( 'id_customer' ) );
		$thread   = new CustomerThread(
			array(
				'id_shop'     => (int) $order->get( 'id_shop' ),
				'id_customer' => (int) $order->get( 'id_customer' ),
				'id_order'    => $order->id(),
				'email'       => null === $customer ? '' : (string) $customer->get( 'email' ),
				'token'       => wp_generate_password( 12, false, false ),
				'status'      => 'open',
				'id_contact'  => $this->id_contact,
			)
		);

		return $thread->save() ? $thread : null;
	}

	/**
	 * Address of the contact the conversation is assigned to, '' for the shop email.
	 *
	 * @param CustomerThread $thread Conversation.
	 */
	private function contact_email( CustomerThread $thread ): string {
		$contact = Contact::find( (int) $thread->get( 'id_contact' ) );

		return null === $contact ? '' : sanitize_email( (string) $contact->get( 'email' ) );
	}

	/**
	 * The order's conversation, null when there is none.
	 *
	 * @param Order $order Order.
	 */
	private function find_thread( Order $order ): ?CustomerThread {
		return CustomerThread::paginate(
			array(
				'where' => array(
					'id_order'    => $order->id(),
					'id_customer' => (int) $order->get( 'id_customer' ),
				),
			)
		)['rows'][0] ?? null;
	}
}
