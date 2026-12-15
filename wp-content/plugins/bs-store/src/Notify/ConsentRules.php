<?php
/**
 * Who may be sent what (GDPR): email to a known customer by default with an unsubscribe link in every message, SMS only
 * after an explicit yes, push only to a browser or app the customer subscribed.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Pure function, no WordPress.
 */
final class ConsentRules {

	/**
	 * Whether a channel kind may reach a contact.
	 *
	 * @param string    $kind       email, sms, push or connector.
	 * @param bool|null $recorded   Last recorded answer of this contact for this kind; null when never asked.
	 * @param bool      $gdpr_on    Whether the theme's GDPR mode is on.
	 * @param bool      $registered Whether the contact is a registered customer (not a guest or visitor).
	 */
	public static function allows( string $kind, ?bool $recorded, bool $gdpr_on, bool $registered ): bool {
		if ( false === $recorded ) {
			return false;
		}
		if ( true === $recorded ) {
			return true;
		}

		return match ( $kind ) {
			// A registered customer bought or signed up: reminders about their own cart with an unsubscribe link
			// (soft opt-in). A guest who only typed the address needs the box ticked while GDPR mode is on.
			'email', 'connector' => $registered || ! $gdpr_on,
			// The subscription exists only because the visitor clicked and the browser asked for permission.
			'push'               => true,
			default              => false,
		};
	}
}
