<?php
/**
 * A way to reach a customer: email, an SMS provider, a push service or a connector (Bloomreach, webhook).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Settings are stored in the store configuration as BS_NOTIFY_<ID>_<FIELD> (ChannelRegistry) and handed to the
 * constructor as field => value; secret fields are never printed back on the settings page and never logged.
 */
interface ChannelInterface {

	/** Kinds: a reminder step names kinds, the service picks the enabled channels of each kind. */
	public const KIND_EMAIL     = 'email';
	public const KIND_SMS       = 'sms';
	public const KIND_PUSH      = 'push';
	public const KIND_CONNECTOR = 'connector';

	/**
	 * Channel id (lower case, used in setting names and the log).
	 */
	public function id(): string;

	/**
	 * Name shown to the shop owner.
	 */
	public function label(): string;

	/**
	 * One of the KIND_* constants.
	 */
	public function kind(): string;

	/**
	 * Settings: field => label, type (text, secret, textarea, select, url), options (select), help, required.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function fields(): array;

	/**
	 * Whether every required setting is filled in.
	 */
	public function is_configured(): bool;

	/**
	 * Sends the message. Never throws: a failure is a Result.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 */
	public function send( Message $message, Recipient $recipient ): Result;
}
