<?php
/**
 * BreachLog — personal data breaches (Art. 33/34): the supervisory authority
 * must hear within 72 hours of detection (a later notice needs a reason),
 * and people affected by a high-risk breach must be told.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class BreachLog extends RecordTable {

	public const RISKS          = array( 'none', 'low', 'risk', 'high' );
	public const STATUSES       = array( 'open', 'contained', 'closed' );
	public const DEADLINE_HOURS = 72;

	protected function key(): string {
		return 'breaches';
	}

	/**
	 * Cleans and checks the breach form.
	 *
	 * @param array<string,mixed> $raw Submitted fields.
	 * @return array{data:array<string,mixed>,errors:array<int,string>}
	 */
	public static function clean( array $raw ): array {
		$detected = self::datetime( $raw, 'detected_at' );
		$data     = array(
			'title'                 => self::text( $raw, 'title', false ),
			'detected_at'           => $detected,
			'occurred_at'           => self::datetime( $raw, 'occurred_at' ),
			'description'           => self::text( $raw, 'description' ),
			'data_categories'       => self::text( $raw, 'data_categories' ),
			'subjects_count'        => '' === (string) ( $raw['subjects_count'] ?? '' ) ? null : absint( $raw['subjects_count'] ),
			'records_count'         => '' === (string) ( $raw['records_count'] ?? '' ) ? null : absint( $raw['records_count'] ),
			'consequences'          => self::text( $raw, 'consequences' ),
			'measures'              => self::text( $raw, 'measures' ),
			'risk'                  => in_array( $raw['risk'] ?? '', self::RISKS, true ) ? (string) $raw['risk'] : 'low',
			'authority_deadline'    => null === $detected ? null : self::deadline( $detected ),
			'authority_notified_at' => self::datetime( $raw, 'authority_notified_at' ),
			'authority_reference'   => self::text( $raw, 'authority_reference', false ),
			'delay_reason'          => self::text( $raw, 'delay_reason' ),
			'subjects_notified_at'  => self::datetime( $raw, 'subjects_notified_at' ),
			'status'                => in_array( $raw['status'] ?? '', self::STATUSES, true ) ? (string) $raw['status'] : 'open',
		);

		$errors = array();
		if ( '' === $data['title'] ) {
			$errors[] = __( 'Give the breach a title.', 'blazing-sun' );
		}
		if ( null === $detected ) {
			$errors[] = __( 'Enter when the breach was detected.', 'blazing-sun' );
		}
		if ( null !== $data['authority_notified_at'] && null !== $data['authority_deadline'] && $data['authority_notified_at'] > $data['authority_deadline'] && '' === $data['delay_reason'] ) {
			$errors[] = __( 'The authority was notified after 72 hours: give the reason for the delay (Art. 33(1)).', 'blazing-sun' );
		}
		if ( 'high' === $data['risk'] && 'closed' === $data['status'] && null === $data['subjects_notified_at'] ) {
			$errors[] = __( 'A high-risk breach cannot be closed before the people affected were notified (Art. 34).', 'blazing-sun' );
		}

		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/** Detection time + 72 hours. */
	public static function deadline( string $detected_at ): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( $detected_at . ' UTC' ) + self::DEADLINE_HOURS * HOUR_IN_SECONDS );
	}

	/**
	 * Hours until the authority must be notified (negative when late);
	 * null when it was notified or the breach poses no risk.
	 *
	 * @param array<string,mixed> $breach Breach row.
	 */
	public static function hours_left( array $breach, int $now ): ?float {
		if ( ! empty( $breach['authority_notified_at'] ) || 'none' === $breach['risk'] || 'closed' === $breach['status'] ) {
			return null;
		}

		return round( ( (int) strtotime( $breach['authority_deadline'] . ' UTC' ) - $now ) / HOUR_IN_SECONDS, 1 );
	}

	public function save( int $id, array $data ): int {
		if ( 0 === $id ) {
			$data['uuid']       = wp_generate_uuid4();
			$data['created_by'] = get_current_user_id();
		}

		return parent::save( $id, $data );
	}
}
