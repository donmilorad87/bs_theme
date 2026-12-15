<?php
/**
 * Builds the notification services for a WordPress request (the classes they are made of have no WordPress state).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Service\Configuration;
use Closure;
use wpdb;

/**
 * Entry point for store features: NotificationFactory::service( $wpdb, $config )->send( … ).
 */
final class NotificationFactory {

	/** Query argument of the unsubscribe link. */
	public const UNSUBSCRIBE_ARG = 'bs_store_unsubscribe';

	/**
	 * Channel registry with the store's email layout.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function registry( Configuration $config ): ChannelRegistry {
		return new ChannelRegistry( $config, self::render_email( $config ) );
	}

	/**
	 * The service with the enabled channels.
	 *
	 * @param wpdb          $db      WordPress database object.
	 * @param Configuration $config  Store settings.
	 * @param int           $shop_id Current shop.
	 */
	public static function service( wpdb $db, Configuration $config, int $shop_id = 1 ): NotificationService {
		$consents = new ConsentStore( $db );
		$log      = new LogRepository( $db, $shop_id );
		$subs     = new PushSubscriptions( $db );

		return new NotificationService(
			self::registry( $config )->enabled(),
			static fn( string $kind, Recipient $r ): bool => self::allowed( $consents, $kind, $r ),
			static fn( array $row ): int => $log->write( $row ),
			static function ( array $ids ) use ( $subs ): void {
				$subs->deactivate( $ids );
			}
		);
	}

	/**
	 * Consent of a recipient for a kind.
	 *
	 * @param ConsentStore $consents Consent answers.
	 * @param string       $kind     Kind.
	 * @param Recipient    $r        Recipient.
	 */
	public static function allowed( ConsentStore $consents, string $kind, Recipient $r ): bool {
		$contact  = 'sms' === $kind ? $r->phone : $r->email;
		$customer = $r->id_customer > 0 ? Customer::find( $r->id_customer ) : null;
		$known    = null !== $customer && 0 === (int) $customer->get( 'is_guest' ) && 0 === (int) $customer->get( 'deleted' );

		return ConsentRules::allows( $kind, '' === $contact ? null : $consents->last( 'connector' === $kind ? 'email' : $kind, $contact ), self::gdpr_on(), $known );
	}

	/**
	 * Whether the theme's GDPR mode is on.
	 */
	public static function gdpr_on(): bool {
		return class_exists( '\BlazingSun\Gdpr\GdprSettings' ) && \BlazingSun\Gdpr\GdprSettings::enabled();
	}

	/**
	 * Key of the signed links (unsubscribe, cart recovery).
	 */
	public static function secret(): string {
		return wp_salt( 'auth' ) . '|bs-store-notify';
	}

	/**
	 * Unsubscribe link of a contact for a kind; works without login, never expires.
	 *
	 * @param string $kind    email, sms or push.
	 * @param string $contact Email, E.164 phone, or "customer:<id>" / "cart:<id>" for push.
	 */
	public static function unsubscribe_url( string $kind, string $contact ): string {
		return add_query_arg( self::UNSUBSCRIBE_ARG, Token::sign( array( $kind, ConsentStore::normalise( $contact ) ), 0, self::secret() ), home_url( '/' ) );
	}

	/**
	 * Shop name for messages: BS_SHOP_NAME, else the site title (also when the setting is saved empty).
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function shop_name( Configuration $config ): string {
		$name = trim( (string) $config->get( 'BS_SHOP_NAME', '' ) );

		return '' === $name ? (string) get_bloginfo( 'name' ) : $name;
	}

	/**
	 * Email HTML in the store layout.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function render_email( Configuration $config ): Closure {
		return static function ( Message $message ) use ( $config ): string {
			$bs_store = array(
				'shop'        => self::shop_name( $config ),
				'heading'     => $message->subject,
				'paragraphs'  => array(),
				'html'        => $message->html,
				'details'     => array(),
				'link'        => null,
				'order'       => null,
				'unsubscribe' => (string) ( $message->data['unsubscribe_url'] ?? '' ),
			);
			ob_start();
			require dirname( __DIR__, 2 ) . '/templates/email/layout.php';

			return (string) ob_get_clean();
		};
	}
}
