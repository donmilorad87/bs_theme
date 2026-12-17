<?php
/**
 * Retention — the daily GDPR task (spec §7): deletes old consent records,
 * closed and unverified requests, warns and then erases inactive accounts
 * (when switched on), and emails the team a digest of overdue requests and
 * of breaches whose 72-hour deadline is less than a day away.
 *
 * Runs from the WP-Cron event GdprSubscriber::CRON_HOOK, from the admin
 * dashboard when WP-Cron is disabled, and from "Run now" on the GDPR page.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class Retention {

	public const LAST_RUN_OPTION = 'bs_gdpr_retention_last';
	public const UNVERIFIED_DAYS = 7;
	public const LAST_LOGIN_META = 'bs_last_login';
	public const WARNED_META     = 'bs_inactive_warned_at';
	private const MAX_ACCOUNTS   = 50;

	public function __construct(
		private readonly ConsentLog $consents,
		private readonly RequestStore $requests,
		private readonly BreachLog $breaches,
		private readonly PersonalData $personal_data,
		private readonly GdprMailer $mailer,
	) {}

	/**
	 * @return array{ran_at:string,consents:int,closed_requests:int,unverified_requests:int,warned:int,erased:int,digest:int}
	 */
	public function run(): array {
		$settings = GdprSettings::get();
		$now      = time();
		$summary  = array(
			'ran_at'              => gmdate( 'Y-m-d H:i:s', $now ),
			'consents'            => $this->consents->prune( (int) $settings['consent_months'] ),
			'closed_requests'     => $this->requests->delete_before( RequestService::CLOSED, gmdate( 'Y-m-d H:i:s', $now - (int) $settings['closed_request_months'] * MONTH_IN_SECONDS ) ),
			'unverified_requests' => $this->requests->delete_before( array( 'unverified' ), gmdate( 'Y-m-d H:i:s', $now - self::UNVERIFIED_DAYS * DAY_IN_SECONDS ) ),
			'warned'              => 0,
			'erased'              => 0,
			'digest'              => 0,
		);
		if ( (int) $settings['inactive_account_months'] > 0 ) {
			list( $summary['warned'], $summary['erased'] ) = $this->inactive_accounts( (int) $settings['inactive_account_months'], (int) $settings['inactive_warning_days'], $now );
		}
		$summary['digest'] = $this->digest( $now );

		update_option( self::LAST_RUN_OPTION, $summary, false );

		return $summary;
	}

	/** Whether a day has passed since the last run. */
	public static function due(): bool {
		$last = get_option( self::LAST_RUN_OPTION, array() );

		return ! is_array( $last ) || empty( $last['ran_at'] ) || strtotime( $last['ran_at'] . ' UTC' ) < time() - DAY_IN_SECONDS;
	}

	/**
	 * Warns accounts that will reach the limit within the warning period,
	 * and erases those warned at least that long ago that still did not sign in.
	 * Staff accounts are never touched.
	 *
	 * @return array{0:int,1:int} Warned, erased.
	 */
	private function inactive_accounts( int $months, int $warning_days, int $now ): array {
		$limit  = $now - $months * MONTH_IN_SECONDS;
		$warned = 0;
		$erased = 0;

		foreach ( $this->inactive_users( $limit + $warning_days * DAY_IN_SECONDS ) as $user ) {
			$user_id   = (int) $user->ID;
			$last_seen = $this->last_seen( $user );
			if ( user_can( $user_id, 'edit_posts' ) || $last_seen > $limit + $warning_days * DAY_IN_SECONDS ) {
				continue;
			}
			$warned_at = (int) get_user_meta( $user_id, self::WARNED_META, true );
			if ( $warned_at > $last_seen && $warned_at <= $now - $warning_days * DAY_IN_SECONDS && $last_seen <= $limit ) {
				$erased += $this->try_erase( $user_id, (string) $user->user_email );
			} elseif ( $warned_at <= $last_seen ) {
				// Marked only once the warning went out: a failed email is retried on the next run.
				if ( $this->mailer->inactive_warning( (string) $user->user_email, gmdate( 'Y-m-d', $now + $warning_days * DAY_IN_SECONDS ) ) ) {
					update_user_meta( $user_id, self::WARNED_META, (string) $now );
					++$warned;
				} else {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the id only, no personal data.
					error_log( 'Blazing Sun GDPR: inactive-account warning for user ' . $user_id . ' not sent; retried next run.' );
				}
			}
		}

		return array( $warned, $erased );
	}

	/**
	 * One failing account must not stop the run: logged by id (an exception
	 * message can hold SQL with personal data) and tried again next run.
	 *
	 * @return int 1 when erased, 0 when it failed.
	 */
	private function try_erase( int $user_id, string $email ): int {
		try {
			$this->erase( $user_id, $email );
		} catch ( \Throwable $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the id and the error class only, no personal data.
			error_log( 'Blazing Sun GDPR: erasing inactive user ' . $user_id . ' failed (' . get_class( $error ) . '); retried next run.' );
			return 0;
		}

		return 1;
	}

	/** Last sign-in, or the registration date for users who never signed in since tracking began. */
	private function last_seen( object $user ): int {
		$login = (int) get_user_meta( (int) $user->ID, self::LAST_LOGIN_META, true );

		return $login > 0 ? $login : (int) strtotime( (string) ( $user->user_registered ?? '' ) . ' UTC' );
	}

	/**
	 * Subscribers registered before the cut-off, oldest first; a bounded batch per run.
	 *
	 * @return array<int,object>
	 */
	protected function inactive_users( int $cutoff ): array {
		$users = get_users(
			array(
				'role__in'   => array( 'subscriber' ),
				'date_query' => array( array( 'before' => gmdate( 'Y-m-d H:i:s', $cutoff ) ) ),
				'orderby'    => 'registered',
				'order'      => 'ASC',
				'number'     => self::MAX_ACCOUNTS,
				'fields'     => array( 'ID', 'user_email', 'user_registered' ),
			)
		);

		return is_array( $users ) ? $users : array();
	}

	protected function erase( int $user_id, string $email ): void {
		if ( ! $this->personal_data->erase_all( $email ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- no personal data, only the id.
			error_log( 'Blazing Sun GDPR: inactive account ' . $user_id . ': some data was retained by an eraser.' );
		}
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		wp_delete_user( $user_id );
	}

	/**
	 * Emails the team about overdue requests and breaches near their deadline.
	 *
	 * @return int Lines in the digest (0 = nothing sent).
	 */
	private function digest( int $now ): int {
		$lines = array();
		foreach ( $this->requests->list( array( 'statuses' => RequestService::OPEN ) ) as $request ) {
			if ( RequestService::is_overdue( $request, $now ) ) {
				/* translators: 1: request reference, 2: request type, 3: date */
				$lines[] = sprintf( __( 'Overdue request %1$s (%2$s), due %3$s', 'blazing-sun' ), $request['uuid'], GdprMailer::type_label( (string) $request['type'] ), RequestService::deadline( $request ) );
			}
		}
		foreach ( $this->breaches->all() as $breach ) {
			$left = BreachLog::hours_left( $breach, $now );
			if ( null !== $left && $left < 24 ) {
				/* translators: 1: breach title, 2: deadline */
				$lines[] = sprintf( __( 'Breach "%1$s": notify the supervisory authority by %2$s UTC', 'blazing-sun' ), $breach['title'], $breach['authority_deadline'] );
			}
		}
		if ( array() !== $lines ) {
			$this->mailer->overdue_digest( $lines );
		}

		return count( $lines );
	}
}
