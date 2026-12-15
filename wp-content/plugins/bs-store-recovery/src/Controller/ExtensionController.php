<?php
/**
 * Plugs the reminders into BS Store: the "Abandoned carts" menu section, the reminder message templates and the
 * five-minute cron run.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Controller;

use BlazingSun\Store\Controller\NotifyController;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Notify\PushSubscriptions;
use BlazingSun\Store\Notify\Templates;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Money;
use BlazingSun\StoreRecovery\Admin\Sections\Recovery;
use BlazingSun\StoreRecovery\Service\RecoveryLink;
use BlazingSun\StoreRecovery\Service\Repository;
use BlazingSun\StoreRecovery\Service\Sender;
use BlazingSun\StoreRecovery\Service\TemplateTexts;
use wpdb;

/**
 * Only the store's extension points are used.
 */
final class ExtensionController {

	/** Cron event (every five minutes, WordPress' own cron or a real one; see the add-on page). */
	public const CRON = 'bs_store_recovery_run';

	/** Option with the time of the last finished run. */
	public const LAST_RUN = 'bs_store_recovery_last_run';

	/** Lock of a run. */
	private const LOCK = 'bs_store_recovery_lock';

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database object.
	 * @param Configuration $config Store settings.
	 * @param int           $shop_id Current shop.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly int $shop_id = 1
	) {}

	/**
	 * Hooks into WordPress and BS Store.
	 */
	public function register(): void {
		add_filter( 'bs_store_section_classes', array( $this, 'section' ) );
		add_filter( 'bs_store_notification_templates', array( TemplateTexts::class, 'register' ) );
		add_filter( 'cron_schedules', array( NotifyController::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- BS Store's five-minute schedule (NotifyController::schedules).
		add_action( self::CRON, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Filter bs_store_section_classes.
	 *
	 * @param mixed $classes Section classes by slug.
	 * @return array<string,string>
	 */
	public function section( $classes ): array {
		return ( is_array( $classes ) ? $classes : array() ) + array( 'recovery' => Recovery::class );
	}

	/**
	 * Schedules the run once.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, NotifyController::SCHEDULE, self::CRON );
		}
	}

	/**
	 * Cron: one run, never two at once.
	 */
	public function run(): void {
		if ( ! NotifyController::lock( self::LOCK ) ) {
			return;
		}
		try {
			$this->sender()->run( time() );
			update_option( self::LAST_RUN, time(), false );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * The sender with the store's services.
	 */
	public function sender(): Sender {
		$days = max( 1, (int) $this->config->get( 'BS_RECOVERY_LINK_DAYS', '14' ) );

		return new Sender(
			new Repository( $this->db ),
			$this->config,
			NotificationFactory::service( $this->db, $this->config, $this->shop_id ),
			new Templates( $this->db ),
			new PushSubscriptions( $this->db ),
			static fn( int $id, int $event ): string => add_query_arg( RecoveryLink::ARG, RecoveryLink::token( $id, $event, time() + $days * DAY_IN_SECONDS, NotificationFactory::secret() ), home_url( '/' ) ),
			fn( float $amount, int $id_currency ): string => $this->format_price( $amount, $id_currency )
		);
	}

	/**
	 * Amount in a currency, as the store prints it.
	 *
	 * @param float $amount      Amount.
	 * @param int   $id_currency Currency (0 = the shop's).
	 */
	public function format_price( float $amount, int $id_currency ): string {
		$currency = Currency::find( $id_currency > 0 ? $id_currency : (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) );
		if ( null === $currency ) {
			return number_format( $amount, 2 );
		}

		return Money::format(
			$amount,
			array(
				'format'         => $currency->get( 'format' ),
				'sign'           => $currency->get( 'sign' ),
				'blank'          => $currency->get( 'blank' ),
				'decimals'       => $currency->get( 'decimals' ),
				'decimal_places' => $currency->get( 'decimal_places' ),
			)
		);
	}
}
