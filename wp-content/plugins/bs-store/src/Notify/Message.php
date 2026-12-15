<?php
/**
 * One message, already filled in, in every form a channel may need.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Value object. A channel takes the part it sends: email subject + html (+ text), SMS text, push title/body/url/icon,
 * or event + data for a connector (Bloomreach, webhook).
 */
final class Message {

	/**
	 * Constructor.
	 *
	 * @param string              $template   Template key the message was made from ('' for none).
	 * @param string              $subject    Email subject.
	 * @param string              $html       Email body HTML (put inside the store's email layout).
	 * @param string              $text       Plain-text version of the email.
	 * @param string              $sms        SMS text.
	 * @param string              $push_title Push notification title.
	 * @param string              $push_body  Push notification text.
	 * @param string              $push_url   Address the push notification opens.
	 * @param string              $push_icon  Icon URL of the push notification.
	 * @param string              $event      Event name for connectors (cart_abandoned, …).
	 * @param array<string,mixed> $data       Event data for connectors; 'unsubscribe_url' is also used by the email.
	 */
	public function __construct(
		public readonly string $template = '',
		public readonly string $subject = '',
		public readonly string $html = '',
		public readonly string $text = '',
		public readonly string $sms = '',
		public readonly string $push_title = '',
		public readonly string $push_body = '',
		public readonly string $push_url = '',
		public readonly string $push_icon = '',
		public readonly string $event = '',
		public readonly array $data = array()
	) {}

	/**
	 * Array form (kept with a send for a retry).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	/**
	 * Back from to_array(); unknown keys are ignored.
	 *
	 * @param array<string,mixed> $data Array form.
	 */
	public static function from_array( array $data ): self {
		$text = static fn( string $key ): string => is_scalar( $data[ $key ] ?? null ) ? (string) $data[ $key ] : '';

		return new self( $text( 'template' ), $text( 'subject' ), $text( 'html' ), $text( 'text' ), $text( 'sms' ), $text( 'push_title' ), $text( 'push_body' ), $text( 'push_url' ), $text( 'push_icon' ), $text( 'event' ), is_array( $data['data'] ?? null ) ? $data['data'] : array() );
	}
}
