<?php
/**
 * Every channel the store knows, built with its settings from the store configuration (BS_NOTIFY_<ID>_<FIELD>).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use BlazingSun\Store\Notify\Channels\BloomreachChannel;
use BlazingSun\Store\Notify\Channels\EmailChannel;
use BlazingSun\Store\Notify\Channels\FcmChannel;
use BlazingSun\Store\Notify\Channels\HttpSmsChannel;
use BlazingSun\Store\Notify\Channels\InfobipChannel;
use BlazingSun\Store\Notify\Channels\TwilioChannel;
use BlazingSun\Store\Notify\Channels\VonageChannel;
use BlazingSun\Store\Notify\Channels\WebhookChannel;
use BlazingSun\Store\Notify\Channels\WebPushChannel;
use BlazingSun\Store\Service\Configuration;
use Closure;

/**
 * Order here = order of the Channels screen and of the fallback inside one kind (two SMS providers: the first one
 * listed is tried first).
 */
final class ChannelRegistry {

	/** HTTP channels, in screen order (email comes first and is built apart: it needs the layout). */
	private const HTTP = array( WebPushChannel::class, FcmChannel::class, InfobipChannel::class, TwilioChannel::class, VonageChannel::class, HttpSmsChannel::class, BloomreachChannel::class, WebhookChannel::class );

	/** Channel ids and their HTTP classes (id is fixed per class). */
	public const IDS = array(
		'email'      => EmailChannel::class,
		'webpush'    => WebPushChannel::class,
		'fcm'        => FcmChannel::class,
		'infobip'    => InfobipChannel::class,
		'twilio'     => TwilioChannel::class,
		'vonage'     => VonageChannel::class,
		'http_sms'   => HttpSmsChannel::class,
		'bloomreach' => BloomreachChannel::class,
		'webhook'    => WebhookChannel::class,
	);

	/**
	 * Constructor.
	 *
	 * @param Configuration $config       Store settings.
	 * @param Closure       $render_email fn( Message ): string — the email HTML.
	 */
	public function __construct( private readonly Configuration $config, private readonly Closure $render_email ) {}

	/**
	 * Setting name of a channel field: BS_NOTIFY_TWILIO_AUTH_TOKEN.
	 *
	 * @param string $id    Channel id.
	 * @param string $field Field.
	 */
	public static function name( string $id, string $field ): string {
		return 'BS_NOTIFY_' . strtoupper( $id . '_' . $field );
	}

	/**
	 * Every channel.
	 *
	 * @return array<string,ChannelInterface>
	 */
	public function all(): array {
		$channels = array( 'email' => new EmailChannel( $this->render_email ) );
		foreach ( self::HTTP as $class ) {
			$probe                    = new $class();
			$channels[ $probe->id() ] = new $class( $this->settings( $probe ) );
		}

		return $channels;
	}

	/**
	 * Channels switched on and fully configured.
	 *
	 * @return ChannelInterface[]
	 */
	public function enabled(): array {
		return array_values( array_filter( $this->all(), fn( ChannelInterface $c ): bool => $this->is_on( $c->id() ) && $c->is_configured() ) );
	}

	/**
	 * Whether the owner switched a channel on (email is on unless switched off).
	 *
	 * @param string $id Channel id.
	 */
	public function is_on( string $id ): bool {
		return '1' === $this->config->get( self::name( $id, 'enabled' ), 'email' === $id ? '1' : '0' );
	}

	/**
	 * Saved settings of a channel.
	 *
	 * @param ChannelInterface $channel Channel.
	 * @return array<string,string>
	 */
	public function settings( ChannelInterface $channel ): array {
		$values = array();
		foreach ( array_keys( $channel->fields() ) as $field ) {
			$values[ $field ] = (string) $this->config->get( self::name( $channel->id(), $field ), '' );
		}

		return $values;
	}

	/**
	 * Saves the settings form of a channel. A secret field left empty keeps the saved secret.
	 *
	 * @param ChannelInterface     $channel Channel.
	 * @param array<string,string> $input   Field => value, unslashed.
	 * @param bool                 $on      On / off switch.
	 * @return bool Whether everything was saved.
	 */
	public function save( ChannelInterface $channel, array $input, bool $on ): bool {
		$done = $this->config->set( self::name( $channel->id(), 'enabled' ), $on ? '1' : '0' );
		foreach ( $channel->fields() as $field => $spec ) {
			$type = (string) ( $spec['type'] ?? 'text' );
			if ( str_starts_with( $type, 'readonly' ) || ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$value = self::clean( (string) $input[ $field ], $type, $spec );
			if ( 'secret' === $type && '' === $value ) {
				continue;
			}
			$done = $this->config->set( self::name( $channel->id(), $field ), $value ) && $done;
		}

		return $done;
	}

	/**
	 * Stores a value the server made (the VAPID keys).
	 *
	 * @param string $id    Channel id.
	 * @param string $field Field.
	 * @param string $value Value.
	 */
	public function store( string $id, string $field, string $value ): bool {
		return $this->config->set( self::name( $id, $field ), $value );
	}

	/**
	 * Sanitises a field by its type.
	 *
	 * @param string              $value Value.
	 * @param string              $type  Field type.
	 * @param array<string,mixed> $spec  Field.
	 */
	private static function clean( string $value, string $type, array $spec ): string {
		return match ( $type ) {
			'url'    => esc_url_raw( trim( $value ), array( 'https', 'http' ) ),
			'select' => isset( $spec['options'][ $value ] ) ? $value : (string) array_key_first( (array) ( $spec['options'] ?? array() ) ),
			// Secrets and bodies keep their exact characters (JSON keys, PEM, header lines); they are only ever sent to the provider.
			'secret', 'textarea' => trim( str_replace( "\0", '', $value ) ),
			default  => sanitize_text_field( $value ),
		};
	}
}
