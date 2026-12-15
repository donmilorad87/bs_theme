<?php
/**
 * Notifications → Channels: each channel on or off, its settings (secrets never printed back) and "Send test".
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Notify\ChannelInterface;
use BlazingSun\Store\Notify\ChannelRegistry;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Notify\Phone;
use BlazingSun\Store\Notify\PushSubscriptions;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Templates;
use BlazingSun\Store\Notify\Token;
use BlazingSun\Store\Notify\WebPushCrypto;
use BlazingSun\Store\Service\Configuration;

/**
 * One card per channel, one form per card (admin-post.php).
 */
final class NotifyChannelsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-notify-channels';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_notify_channel', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_notify_test', array( $this, 'handle_test' ) );
		add_action( 'admin_post_bs_store_notify_vapid', array( $this, 'handle_vapid' ) );
	}

	/**
	 * Saves one channel.
	 */
	public function handle_save(): void {
		NotifyAdmin::guard( 'bs_store_notify_channel' );
		$channel = $this->posted_channel();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field type in ChannelRegistry::save().
		$input = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? array_map( 'strval', wp_unslash( $_POST['settings'] ) ) : array();
		$done  = null !== $channel && $this->registry()->save( $channel, $input, ! empty( $_POST['enabled'] ) );
		// phpcs:enable
		NotifyAdmin::back( self::SLUG, $done ? 'saved' : 'failed' );
	}

	/**
	 * Sends the "Test message" template through one channel.
	 */
	public function handle_test(): void {
		NotifyAdmin::guard( 'bs_store_notify_test' );
		$channel = $this->posted_channel();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? Phone::e164( sanitize_text_field( wp_unslash( $_POST['phone'] ) ), 0 ) : '';
		// phpcs:enable
		if ( null === $channel ) {
			NotifyAdmin::back( self::SLUG, 'failed' );
		}
		global $wpdb;
		$customer  = Customer::find_by_user( get_current_user_id() );
		$recipient = new Recipient( null === $customer ? 0 : $customer->id(), $email, $phone, ( new PushSubscriptions( $wpdb ) )->of( null === $customer ? 0 : $customer->id(), 0 ), get_user_locale(), wp_get_current_user()->first_name );
		$template  = ( new Templates( $wpdb ) )->get( 'test' ) ?? array();
		$message   = Templates::render(
			'test',
			$template,
			array(
				'shop' => NotificationFactory::shop_name( $this->config ),
				'url'  => home_url( '/' ),
			)
		);
		$result    = $channel->send( $message, $recipient );
		( new \BlazingSun\Store\Notify\LogRepository( $wpdb ) )->write(
			array(
				'channel'     => $channel->id(),
				'kind'        => $channel->kind(),
				'status'      => $result->status,
				'provider_id' => $result->provider_id,
				'error'       => $result->error,
				'recipient'   => $recipient->masked( $channel->kind() ),
				'template'    => 'test',
				'object_type' => 'test',
			)
		);
		/* translators: 1: channel name, 2: provider's message id or error. */
		NotifyAdmin::remember( $result->ok() ? sprintf( __( '%1$s accepted the test message (%2$s).', 'bs-store' ), $channel->label(), '' === $result->provider_id ? '—' : $result->provider_id ) : sprintf( __( '%1$s: %2$s', 'bs-store' ), $channel->label(), self::reason( $result->error ) ) );
		NotifyAdmin::back( self::SLUG, $result->ok() ? 'sent' : 'failed' );
	}

	/**
	 * Makes new VAPID keys for Web Push.
	 */
	public function handle_vapid(): void {
		NotifyAdmin::guard( 'bs_store_notify_vapid' );
		$keys     = WebPushCrypto::generate_keys();
		$registry = $this->registry();
		$done     = '' !== $keys['private']
			&& $registry->store( 'webpush', 'private_key', $keys['private'] )
			&& $registry->store( 'webpush', 'public_key', Token::b64( $keys['public'] ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- missing openssl EC support must leave a trace.
			error_log( '[bs-store] Making VAPID keys failed: ' . (string) openssl_error_string() );
		}
		NotifyAdmin::back( self::SLUG, $done ? 'keys' : 'failed' );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$registry = $this->registry();
		$cards    = array();
		foreach ( $registry->all() as $channel ) {
			$settings = $registry->settings( $channel );
			$cards[]  = array(
				'channel'    => $channel,
				'on'         => $registry->is_on( $channel->id() ),
				'configured' => $channel->is_configured(),
				'settings'   => $settings,
				'name'       => static fn( string $field ): string => ChannelRegistry::name( $channel->id(), $field ),
			);
		}
		$bs_store = array(
			'cards'     => $cards,
			'notice'    => NotifyAdmin::notice( NotifyAdmin::recall() ),
			'admin'     => (string) wp_get_current_user()->user_email,
			'templates' => admin_url( 'admin.php?page=' . NotifyTemplatesPage::SLUG ),
			'log'       => admin_url( 'admin.php?page=' . NotifyLogPage::SLUG ),
			'kinds'     => array(
				ChannelInterface::KIND_EMAIL     => __( 'Email', 'bs-store' ),
				ChannelInterface::KIND_SMS       => __( 'SMS', 'bs-store' ),
				ChannelInterface::KIND_PUSH      => __( 'Push', 'bs-store' ),
				ChannelInterface::KIND_CONNECTOR => __( 'Connector', 'bs-store' ),
			),
			'gdpr'      => NotificationFactory::gdpr_on(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/notify-channels.php';
	}

	/**
	 * Registry of the current shop.
	 */
	private function registry(): ChannelRegistry {
		return NotificationFactory::registry( $this->config );
	}

	/**
	 * Channel named in the posted form.
	 */
	private function posted_channel(): ?ChannelInterface {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller checked the nonce first.
		$id = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';

		return $this->registry()->all()[ $id ] ?? null;
	}

	/**
	 * Readable reason of a skipped or failed test.
	 *
	 * @param string $error Result error.
	 */
	private static function reason( string $error ): string {
		return match ( $error ) {
			'no_address'     => __( 'nothing to send to: enter an address or number, or for push subscribe this browser on the cart page first (signed in as this user).', 'bs-store' ),
			'not_configured' => __( 'some required settings are empty.', 'bs-store' ),
			default          => $error,
		};
	}
}
