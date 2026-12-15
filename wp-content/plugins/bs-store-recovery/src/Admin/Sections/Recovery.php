<?php
/**
 * "Abandoned carts" menu of the store: dashboard, the carts, the reminder steps and the settings. Channels and
 * message texts are the store's own (Notifications menu).
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\StoreRecovery\Admin\Pages\CartsPage;
use BlazingSun\StoreRecovery\Admin\Pages\DashboardPage;
use BlazingSun\StoreRecovery\Model\RecoveryStep;

/**
 * Added to the store's menu bar through the bs_store_section_classes filter.
 */
final class Recovery {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Abandoned carts', 'bs-store-recovery' ),
			'icon'     => 'dashicons-cart',
			'position' => 33,
			'screens'  => array(
				new CustomScreen( DashboardPage::SLUG, __( 'Dashboard', 'bs-store-recovery' ), DashboardPage::class ),
				new CustomScreen( CartsPage::SLUG, __( 'Abandoned carts', 'bs-store-recovery' ), CartsPage::class ),
				self::steps(),
				self::settings(),
			),
		);
	}

	/**
	 * Reminder steps.
	 */
	private static function steps(): CrudScreen {
		$kinds = array(
			'cart'     => __( 'Abandoned cart', 'bs-store-recovery' ),
			'checkout' => __( 'Abandoned checkout', 'bs-store-recovery' ),
		);

		return new CrudScreen(
			'bs-store-recovery-steps',
			__( 'Reminder steps', 'bs-store-recovery' ),
			RecoveryStep::class,
			array(
				'kind'          => __( 'For', 'bs-store-recovery' ),
				'position'      => __( 'Step', 'bs-store-recovery' ),
				'delay_minutes' => __( 'After (minutes)', 'bs-store-recovery' ),
				'channels'      => __( 'Channels', 'bs-store-recovery' ),
				'voucher'       => __( 'Voucher', 'bs-store-recovery' ),
				'active'        => __( 'On', 'bs-store-recovery' ),
			),
			array(
				'kind'            => array(
					'label'   => __( 'For', 'bs-store-recovery' ),
					'type'    => 'select',
					'options' => $kinds,
					'help'    => __( 'Abandoned cart: products in the cart, checkout not started. Abandoned checkout: the visitor reached at least the first checkout step.', 'bs-store-recovery' ),
				),
				'position'        => array(
					'label'   => __( 'Step', 'bs-store-recovery' ),
					'type'    => 'select',
					'options' => array(
						1 => '1',
						2 => '2',
						3 => '3',
					),
					'help'    => __( 'Each kind has up to three steps; one step per number.', 'bs-store-recovery' ),
				),
				'active'          => array(
					'label' => __( 'On', 'bs-store-recovery' ),
					'type'  => 'switch',
				),
				'delay_minutes'   => array(
					'label' => __( 'Send after (minutes)', 'bs-store-recovery' ),
					'type'  => 'number',
					'help'  => __( 'Counted from the visitor\'s last activity: 60 = one hour, 1440 = one day, 4320 = three days.', 'bs-store-recovery' ),
				),
				'channels'        => array(
					'label'   => __( 'Channels', 'bs-store-recovery' ),
					'type'    => 'select',
					'options' => RecoveryStep::channel_options(),
					'help'    => __( 'Tried in this order; the next one only when the one before cannot deliver (no consent, no number, not switched on). SMS and push wait during the quiet hours.', 'bs-store-recovery' ),
				),
				'voucher'         => array(
					'label' => __( 'Add a voucher', 'bs-store-recovery' ),
					'type'  => 'switch',
					'help'  => __( 'A single-use code made for this cart only, shown in the message as {voucher_code}.', 'bs-store-recovery' ),
				),
				'voucher_type'    => array(
					'label'   => __( 'Voucher type', 'bs-store-recovery' ),
					'type'    => 'select',
					'options' => array(
						'percent' => __( 'Percent off', 'bs-store-recovery' ),
						'amount'  => __( 'Amount off (tax incl.)', 'bs-store-recovery' ),
					),
				),
				'voucher_value'   => array(
					'label' => __( 'Voucher value', 'bs-store-recovery' ),
					'type'  => 'number',
				),
				'voucher_days'    => array(
					'label' => __( 'Voucher valid for (days)', 'bs-store-recovery' ),
					'type'  => 'number',
				),
				'voucher_minimum' => array(
					'label' => __( 'Minimum order for the voucher', 'bs-store-recovery' ),
					'type'  => 'number',
					'help'  => __( 'Tax included; 0 for none.', 'bs-store-recovery' ),
				),
			)
		);
	}

	/**
	 * Settings.
	 */
	private static function settings(): SettingsScreen {
		$number = static fn( string $label, string $help, int $max ): array => array(
			'label' => $label,
			'type'  => 'number',
			'help'  => $help,
			'check' => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value <= $max,
		);

		return new SettingsScreen(
			'bs-store-recovery-settings',
			__( 'Abandoned cart settings', 'bs-store-recovery' ),
			array(
				'BS_RECOVERY_IDLE_MINUTES' => $number( __( 'Abandoned after (minutes without activity)', 'bs-store-recovery' ), __( 'A cart with products that nobody touched for this long counts as abandoned. At least 5.', 'bs-store-recovery' ), 10080 ),
				'BS_RECOVERY_LOST_DAYS'    => $number( __( 'Give up after (days)', 'bs-store-recovery' ), __( 'Older carts count as lost and get no more reminders.', 'bs-store-recovery' ), 365 ),
				'BS_RECOVERY_QUIET_START'  => $number( __( 'Quiet hours start (hour)', 'bs-store-recovery' ), __( 'No SMS or push from this hour (0–23, the shop\'s time zone). Same start and end: no quiet hours.', 'bs-store-recovery' ), 23 ),
				'BS_RECOVERY_QUIET_END'    => $number( __( 'Quiet hours end (hour)', 'bs-store-recovery' ), __( 'SMS and push that waited go out from this hour.', 'bs-store-recovery' ), 23 ),
				'BS_RECOVERY_CAP_HOURS'    => $number( __( 'At most one reminder per customer in (hours)', 'bs-store-recovery' ), __( 'Across all their carts. 0 for no limit.', 'bs-store-recovery' ), 720 ),
				'BS_RECOVERY_LINK_DAYS'    => $number( __( 'Cart link valid for (days)', 'bs-store-recovery' ), __( 'How long the link in a reminder brings the cart back.', 'bs-store-recovery' ), 90 ),
				'BS_RECOVERY_BATCH'        => $number( __( 'Reminders per run', 'bs-store-recovery' ), __( 'The check runs every five minutes; a small number keeps shared hosting fast.', 'bs-store-recovery' ), 200 ),
				'BS_RECOVERY_CAPTURE'      => array(
					'label' => __( 'Remember emails typed at checkout', 'bs-store-recovery' ),
					'type'  => 'switch',
					'help'  => __( 'A visitor\'s email is kept with the cart as soon as it is typed (with GDPR mode on: only after they tick the reminder box), and the cart page offers "Email me this cart".', 'bs-store-recovery' ),
				),
			)
		);
	}
}
