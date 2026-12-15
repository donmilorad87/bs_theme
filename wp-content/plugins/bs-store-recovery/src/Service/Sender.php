<?php
/**
 * The cron run: marks idle carts abandoned (and old ones lost), tells the connectors, and sends the reminders that
 * are due, a small batch at a time.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Notify\NotificationService;
use BlazingSun\Store\Notify\Phone;
use BlazingSun\Store\Notify\PushSubscriptions;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;
use BlazingSun\Store\Notify\Templates;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreRecovery\Model\RecoveryStep;
use Closure;

/**
 * Settings: BS_RECOVERY_IDLE_MINUTES, _LOST_DAYS, _QUIET_START, _QUIET_END, _CAP_HOURS, _LINK_DAYS, _BATCH.
 */
final class Sender {

	/**
	 * Constructor.
	 *
	 * @param Repository          $repo      Rows.
	 * @param Configuration       $config    Store settings.
	 * @param NotificationService $notify    Channels.
	 * @param Templates           $templates Message texts.
	 * @param PushSubscriptions   $subs      Push subscriptions.
	 * @param Closure             $link      fn( int $id_recovery_cart, int $id_event ): string — the recovery link.
	 * @param Closure             $price     fn( float $amount, int $id_currency ): string — formatted amount.
	 */
	public function __construct(
		private readonly Repository $repo,
		private readonly Configuration $config,
		private readonly NotificationService $notify,
		private readonly Templates $templates,
		private readonly PushSubscriptions $subs,
		private readonly Closure $link,
		private readonly Closure $price
	) {}

	/**
	 * One cron run.
	 *
	 * @param int $now Unix time.
	 * @return array{abandoned:int,lost:int,sent:int} What happened.
	 */
	public function run( int $now ): array {
		$done  = $this->transitions( $now );
		$batch = max( 1, min( 200, (int) $this->config->get( 'BS_RECOVERY_BATCH', '20' ) ) );
		$plan  = new Scheduler( wp_timezone(), $this->int( 'BS_RECOVERY_QUIET_START', 21 ), $this->int( 'BS_RECOVERY_QUIET_END', 9 ), $this->int( 'BS_RECOVERY_CAP_HOURS', 24 ) );
		$steps = array(
			'cart'     => RecoveryStep::of_kind( 'cart' ),
			'checkout' => RecoveryStep::of_kind( 'checkout' ),
		);
		foreach ( $this->repo->due( $now, $batch ) as $row ) {
			$decision = $plan->decide(
				array(
					'date_activity' => Repository::ts( $row['date_activity'] ),
					'reminders'     => (int) $row['reminders'],
				),
				$steps[ $row['kind'] ] ?? array(),
				$now,
				$this->repo->last_reminder( $row )
			);
			if ( 'send' === $decision['action'] ) {
				$done['sent'] += $this->remind( $row, $decision['step'], $decision['kinds'] )->ok() ? 1 : 0;
			} else {
				$this->repo->update(
					(int) $row['id_recovery_cart'],
					'wait' === $decision['action'] ? array( 'next_at' => Repository::dt( (int) $decision['until'] ) ) : array( 'sequence_done' => 1 )
				);
			}
		}

		return $done;
	}

	/**
	 * Sends the next reminder now, whatever the delay, cap or quiet hours ("Send reminder now" in wp-admin).
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public function send_now( array $row ): Result {
		foreach ( RecoveryStep::of_kind( (string) $row['kind'] ) as $step ) {
			if ( $step['position'] > (int) $row['reminders'] && 1 === $step['active'] ) {
				return $this->remind( $row, $step, Scheduler::kinds( $step['channels'] ) );
			}
		}

		return Result::skipped( 'no_step' );
	}

	/**
	 * Abandoned after the idle time, lost after the given days; connectors hear of each new abandonment.
	 *
	 * @param int $now Unix time.
	 * @return array{abandoned:int,lost:int,sent:int}
	 */
	private function transitions( int $now ): array {
		$idle = max( 5, $this->int( 'BS_RECOVERY_IDLE_MINUTES', 60 ) );
		$lost = max( 1, $this->int( 'BS_RECOVERY_LOST_DAYS', 30 ) );
		$done = array(
			'abandoned' => 0,
			'lost'      => 0,
			'sent'      => 0,
		);
		foreach ( $this->repo->idle( $now - $idle * 60, 200 ) as $row ) {
			$next = Abandonment::after_idle(
				array(
					'status'        => (string) $row['status'],
					'products'      => (int) $row['products'],
					'date_activity' => Repository::ts( $row['date_activity'] ),
				),
				$now,
				$idle,
				$lost
			);
			if ( $next === $row['status'] ) {
				continue;
			}
			$id   = (int) $row['id_recovery_cart'];
			$data = Abandonment::LOST === $next ? array( 'date_closed' => Repository::dt( $now ) ) : array( 'date_abandoned' => Repository::dt( $now ) );
			$this->repo->update( $id, array( 'status' => $next ) + $data );
			$this->repo->event( $id, $next );
			++$done[ Abandonment::LOST === $next ? 'lost' : 'abandoned' ];
			if ( Abandonment::ABANDONED === $next ) {
				$this->broadcast( $row );
			}
		}

		return $done;
	}

	/**
	 * Sends one step.
	 *
	 * @param array<string,mixed> $row   Row.
	 * @param array<string,mixed> $step  Step (RecoveryStep::of_kind()).
	 * @param string[]            $kinds Kinds in order.
	 */
	private function remind( array $row, array $step, array $kinds ): Result {
		$id       = (int) $row['id_recovery_cart'];
		$position = (int) $step['position'];
		$event    = $this->repo->event( $id, 'reminder', array( 'position' => $position ) );
		$voucher  = $this->voucher( $row, $step );
		$key      = 'recovery_' . $row['kind'] . '_' . $position;
		$values   = $this->values( $row, $event, $step, $voucher );
		$switched = '' !== (string) $row['locale'] && switch_to_locale( (string) $row['locale'] );
		$message  = Templates::render( $key, (array) $this->templates->get( $key ), $values );
		if ( $switched ) {
			restore_previous_locale();
		}
		$result = $this->notify->send(
			$message,
			$this->recipient( $row ),
			$kinds,
			array(
				'type' => 'recovery_cart',
				'id'   => $id,
			)
		);
		// A passing failure is retried by the store (Notifications → Message log), so it counts as sent here.
		$queued = ! $result->ok() && $result->retry;
		$sent   = $result->ok() || $queued;
		$this->repo->update_event(
			$event,
			array(
				'type'         => $sent ? 'reminder' : 'reminder_failed',
				'channel'      => $result->channel,
				'detail'       => $result->ok() ? $result->provider_id : ( $queued ? __( 'will be retried', 'bs-store-recovery' ) . ': ' : '' ) . $result->error,
				'id_cart_rule' => null === $voucher ? 0 : $voucher->id(),
			)
		);
		if ( null !== $voucher && ! $sent ) {
			$voucher->set( 'active', 0 );
			$voucher->save();
		}
		// The step counts as done either way: a contact without consent or address must not block the next step.
		$this->repo->update(
			$id,
			array(
				'reminders' => $position,
				'next_at'   => null,
			) + ( $sent ? array( 'last_reminder' => Repository::dt( time() ) ) : array() )
		);

		return $result;
	}

	/**
	 * Placeholder values of a reminder.
	 *
	 * @param array<string,mixed> $row     Row.
	 * @param int                 $event   Reminder event (the link names it).
	 * @param array<string,mixed> $step    Step.
	 * @param CartRule|null       $voucher Voucher of the step.
	 * @return array<string,string>
	 */
	private function values( array $row, int $event, array $step, ?CartRule $voucher ): array {
		$customer = (int) $row['id_customer'] > 0 ? Customer::find( (int) $row['id_customer'] ) : null;
		$email    = (string) $row['email'];

		return array(
			'shop'            => NotificationFactory::shop_name( $this->config ),
			'firstname'       => null === $customer || '' === trim( (string) $customer->get( 'firstname' ) ) ? __( 'dear customer', 'bs-store-recovery' ) : (string) $customer->get( 'firstname' ),
			'cart_url'        => ( $this->link )( (int) $row['id_recovery_cart'], $event ),
			'cart_total'      => (string) $row['total_text'],
			'products'        => Tracker::product_lines( (string) $row['items'] ),
			'voucher_code'    => null === $voucher ? '' : (string) $voucher->get( 'code' ),
			'voucher_value'   => null === $voucher ? '' : Vouchers::value_text( $step, ( $this->price )( (float) $step['voucher_value'], (int) $row['id_currency'] ) ),
			'voucher_expires' => null === $voucher ? '' : wp_date( (string) get_option( 'date_format' ), (int) strtotime( (string) $voucher->get( 'date_to' ) . ' ' . wp_timezone_string() ) ),
			'unsubscribe_url' => '' === $email ? '' : NotificationFactory::unsubscribe_url( 'email', $email ),
		);
	}

	/**
	 * The step's voucher, saved; null when the step has none or saving failed.
	 *
	 * @param array<string,mixed> $row  Row.
	 * @param array<string,mixed> $step Step.
	 */
	private function voucher( array $row, array $step ): ?CartRule {
		/* translators: %d: number of the followed cart. */
		$rule = Vouchers::rule( $step, (int) $row['id_customer'], Vouchers::code(), current_time( 'mysql' ), (int) $row['id_currency'], sprintf( __( 'Come back voucher (cart %d)', 'bs-store-recovery' ), (int) $row['id_cart'] ) );
		if ( null === $rule ) {
			return null;
		}
		$voucher = Vouchers::create( $rule );
		if ( null === $voucher ) {
			Repository::log( 'The voucher of followed cart #' . $row['id_recovery_cart'] . ' could not be saved; the reminder goes without it.' );
		}

		return $voucher;
	}

	/**
	 * Who the reminder goes to. The phone is the row's (SMS opt-in) or the delivery address' mobile number; consent
	 * is checked by the NotificationService.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	private function recipient( array $row ): Recipient {
		$customer = (int) $row['id_customer'] > 0 ? Customer::find( (int) $row['id_customer'] ) : null;

		return new Recipient(
			(int) $row['id_customer'],
			(string) $row['email'],
			'' !== (string) $row['phone'] ? (string) $row['phone'] : $this->address_phone( (int) $row['id_cart'] ),
			$this->subs->of( (int) $row['id_customer'], (int) $row['id_cart'] ),
			(string) $row['locale'],
			null === $customer ? '' : (string) $customer->get( 'firstname' ),
			(int) $row['id_cart']
		);
	}

	/**
	 * Mobile number of the cart's delivery address, E.164.
	 *
	 * @param int $id_cart Store cart.
	 */
	private function address_phone( int $id_cart ): string {
		$cart    = \BlazingSun\Store\Model\Cart::find( $id_cart );
		$address = null === $cart ? null : Address::find( (int) $cart->get( 'id_address_delivery' ) );
		if ( null === $address ) {
			return '';
		}
		$country = Country::find( (int) $address->get( 'id_country' ) );
		$number  = '' !== (string) $address->get( 'phone_mobile' ) ? (string) $address->get( 'phone_mobile' ) : (string) $address->get( 'phone' );

		return Phone::e164( $number, null === $country ? 0 : (int) $country->get( 'call_prefix' ) );
	}

	/**
	 * Tells Bloomreach and the webhook that a cart was abandoned.
	 *
	 * @param array<string,mixed> $row Row (before the change).
	 */
	private function broadcast( array $row ): void {
		$event   = 'checkout' === $row['kind'] ? 'checkout_abandoned' : 'cart_abandoned';
		$message = new Message(
			'recovery_event',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			$event,
			array(
				'cart_id'    => (int) $row['id_cart'],
				'cart_url'   => ( $this->link )( (int) $row['id_recovery_cart'], 0 ),
				'total'      => (float) $row['total'],
				'total_text' => (string) $row['total_text'],
				'currency'   => (int) $row['id_currency'],
				'step'       => (string) $row['step'],
				'products'   => (array) json_decode( (string) $row['items'], true ),
			)
		);
		$this->notify->send_all(
			$message,
			$this->recipient( $row ),
			'connector',
			array(
				'type' => 'recovery_cart',
				'id'   => (int) $row['id_recovery_cart'],
			)
		);
	}

	/**
	 * Integer setting.
	 *
	 * @param string $name     Setting.
	 * @param int    $fallback Default.
	 */
	private function int( string $name, int $fallback ): int {
		$value = (string) $this->config->get( $name, (string) $fallback );

		return ctype_digit( $value ) ? (int) $value : $fallback;
	}
}
