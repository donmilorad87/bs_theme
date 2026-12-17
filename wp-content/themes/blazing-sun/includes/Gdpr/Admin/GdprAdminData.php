<?php
/**
 * GdprAdminData — what the GDPR admin views show, worked out from rows:
 * dashboard counts, request list filters, consent log filters, breach
 * notice recipients. No database access, so it is tested directly.
 *
 * @package BlazingSun\Gdpr\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr\Admin;

use BlazingSun\Gdpr\BreachLog;
use BlazingSun\Gdpr\RequestService;

final class GdprAdminData {

	public const MAX_RECIPIENTS = 500;
	public const SOON_DAYS      = 7;

	/**
	 * @param array<int,array<string,mixed>> $requests Open requests.
	 * @param array<int,array<string,mixed>> $breaches All breaches.
	 * @return array{open:int,overdue:int,due_soon:int,breaches:array<int,array{breach:array<string,mixed>,hours:float}>}
	 */
	public static function dashboard( array $requests, array $breaches, int $now ): array {
		$counts = array(
			'open'     => 0,
			'overdue'  => 0,
			'due_soon' => 0,
			'breaches' => array(),
		);
		foreach ( $requests as $request ) {
			if ( ! in_array( $request['status'], RequestService::OPEN, true ) ) {
				continue;
			}
			++$counts['open'];
			$deadline = RequestService::deadline( $request );
			if ( RequestService::is_overdue( $request, $now ) ) {
				++$counts['overdue'];
			} elseif ( null !== $deadline && strtotime( $deadline . ' UTC' ) <= $now + self::SOON_DAYS * DAY_IN_SECONDS ) {
				++$counts['due_soon'];
			}
		}
		foreach ( $breaches as $breach ) {
			$hours = BreachLog::hours_left( $breach, $now );
			if ( null !== $hours ) {
				$counts['breaches'][] = array(
					'breach' => $breach,
					'hours'  => $hours,
				);
			}
		}

		return $counts;
	}

	/**
	 * @param array<int,array<string,mixed>> $requests Rows from RequestStore::list().
	 * @return array<int,array<string,mixed>>
	 */
	public static function overdue_only( array $requests, int $now ): array {
		return array_values( array_filter( $requests, static fn( array $request ): bool => RequestService::is_overdue( $request, $now ) ) );
	}

	/**
	 * Consent log filters from the query string: consent id, user (id or email), dates.
	 *
	 * @param array<string,mixed> $query Unslashed $_GET.
	 * @return array{consent_id?:string,user_id?:int,from?:string,to?:string}
	 */
	public static function consent_filters( array $query ): array {
		$filters = array();
		$id      = strtolower( trim( (string) ( $query['consent_id'] ?? '' ) ) );
		if ( 1 === preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			$filters['consent_id'] = $id;
		}
		$user = trim( (string) ( $query['user'] ?? '' ) );
		if ( '' !== $user ) {
			$found              = ctype_digit( $user ) ? get_user_by( 'id', (int) $user ) : get_user_by( 'email', sanitize_email( $user ) );
			$filters['user_id'] = $found ? (int) $found->ID : -1;
		}
		foreach ( array( 'from', 'to' ) as $field ) {
			$date = (string) ( $query[ $field ] ?? '' );
			if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$filters[ $field ] = $date;
			}
		}

		return $filters;
	}

	/**
	 * Email addresses from a list of user ids and addresses, one per line (or comma separated).
	 *
	 * @return array<int,string> Unique, valid addresses; at most MAX_RECIPIENTS.
	 */
	public static function recipients( string $entries ): array {
		$emails = array();
		foreach ( array_slice( preg_split( '/[\s,;]+/', $entries, -1, PREG_SPLIT_NO_EMPTY ), 0, self::MAX_RECIPIENTS * 2 ) as $entry ) {
			if ( ctype_digit( $entry ) ) {
				$user  = get_user_by( 'id', (int) $entry );
				$entry = $user ? (string) $user->user_email : '';
			}
			$entry = strtolower( sanitize_email( $entry ) );
			if ( is_email( $entry ) ) {
				$emails[ $entry ] = $entry;
			}
		}

		return array_slice( array_values( $emails ), 0, self::MAX_RECIPIENTS );
	}
}
