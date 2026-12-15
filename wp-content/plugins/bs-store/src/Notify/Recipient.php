<?php
/**
 * Who a message goes to, with every address a channel may use.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Value object. The phone is already E.164 (Phone::e164()); push subscriptions are rows of bs_store_push_subscription.
 */
final class Recipient {

	/**
	 * Constructor.
	 *
	 * @param int                              $id_customer Store customer, 0 for a visitor.
	 * @param string                           $email       Email address ('' for none).
	 * @param string                           $phone       Mobile number in E.164 ('' for none).
	 * @param array<int,array<string,mixed>>   $push        Push subscriptions: id, type (webpush|fcm), endpoint, p256dh, auth.
	 * @param string                           $locale      Locale (sr_RS), '' for the site's.
	 * @param string                           $name        First name, for greetings.
	 * @param int                              $id_cart     Cart the message is about, 0 for none.
	 */
	public function __construct(
		public readonly int $id_customer = 0,
		public readonly string $email = '',
		public readonly string $phone = '',
		public readonly array $push = array(),
		public readonly string $locale = '',
		public readonly string $name = '',
		public readonly int $id_cart = 0
	) {}

	/**
	 * Push subscriptions of one type.
	 *
	 * @param string $type webpush or fcm.
	 * @return array<int,array<string,mixed>>
	 */
	public function push_of( string $type ): array {
		return array_values( array_filter( $this->push, static fn( array $sub ): bool => ( $sub['type'] ?? '' ) === $type ) );
	}

	/**
	 * Address of a channel kind, masked for the log (a***@example.com, +3816****567, 2 devices).
	 *
	 * @param string $kind email, sms, push or connector.
	 */
	public function masked( string $kind ): string {
		return match ( $kind ) {
			'email' => self::mask_email( $this->email ),
			'sms'   => Phone::mask( $this->phone ),
			'push'  => count( $this->push ) . ' device(s)',
			default => '' !== $this->email ? self::mask_email( $this->email ) : ( $this->id_customer > 0 ? 'customer #' . $this->id_customer : 'cart #' . $this->id_cart ),
		};
	}

	/**
	 * Array form (kept with a send for a retry).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	/**
	 * Back from to_array().
	 *
	 * @param array<string,mixed> $data Array form.
	 */
	public static function from_array( array $data ): self {
		return new self(
			(int) ( $data['id_customer'] ?? 0 ),
			(string) ( $data['email'] ?? '' ),
			(string) ( $data['phone'] ?? '' ),
			is_array( $data['push'] ?? null ) ? array_values( array_filter( $data['push'], 'is_array' ) ) : array(),
			(string) ( $data['locale'] ?? '' ),
			(string) ( $data['name'] ?? '' ),
			(int) ( $data['id_cart'] ?? 0 )
		);
	}

	/**
	 * a***@example.com.
	 *
	 * @param string $email Address.
	 */
	public static function mask_email( string $email ): string {
		$at = strrpos( $email, '@' );

		return false === $at ? '' : mb_substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}
}
