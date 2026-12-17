<?php
/**
 * In-memory stand-ins for the GDPR tables and the mailer (the tests run
 * without a database). Loaded with require_once by the GDPR tests.
 *
 * @package BlazingSun\Tests
 */

declare(strict_types=1);

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- small test doubles kept together, loaded with require_once.

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprMailer;
use BlazingSun\Gdpr\Policies;
use BlazingSun\Gdpr\RequestStore;

final class FakeRequestStore extends RequestStore {
	/** @var array<int,array<string,mixed>> */
	public array $rows = array();
	/** @var array<int,array<string,mixed>> */
	public array $events = array();
	/** @var array<string,mixed>|null What find_by_token_hash() reads, when set: a read made before another request changed the row. */
	public ?array $stale = null;

	public function insert( array $row ): int {
		$id                = count( $this->rows ) + 1;
		$this->rows[ $id ] = array( 'id' => $id ) + $row + array(
			'user_id'        => null,
			'received_at'    => null,
			'due_at'         => null,
			'extended_until' => null,
		);
		return $id;
	}

	public function update( int $id, array $fields ): bool {
		if ( ! isset( $this->rows[ $id ] ) ) {
			return false;
		}
		$this->rows[ $id ] = array_merge( $this->rows[ $id ], $fields );
		return true;
	}

	public function find( int $id ): ?array {
		return $this->rows[ $id ] ?? null;
	}

	public function find_by_token_hash( string $hash ): ?array {
		if ( null !== $this->stale ) {
			return $this->stale;
		}
		foreach ( $this->rows as $row ) {
			if ( ( $row['verify_token_hash'] ?? null ) === $hash ) {
				return $row;
			}
		}
		return null;
	}

	public function claim_verification( int $id, string $hash, array $fields ): bool {
		$row = $this->rows[ $id ] ?? null;
		if ( null === $row || 'unverified' !== $row['status'] || ( $row['verify_token_hash'] ?? null ) !== $hash ) {
			return false;
		}
		$this->rows[ $id ] = array_merge( $row, $fields );
		return true;
	}

	public function list( array $filters, int $limit = self::MAX_ROWS ): array {
		$rows = array_filter(
			$this->rows,
			static fn( array $row ): bool => ( empty( $filters['status'] ) || $row['status'] === $filters['status'] )
				&& ( empty( $filters['type'] ) || $row['type'] === $filters['type'] )
				&& ( empty( $filters['user_id'] ) || (int) $row['user_id'] === (int) $filters['user_id'] )
				&& ( empty( $filters['statuses'] ) || in_array( $row['status'], $filters['statuses'], true ) )
		);
		return array_slice( array_reverse( array_values( $rows ) ), 0, $limit );
	}

	public function add_event( int $request_id, string $actor, string $event, string $note = '' ): void {
		$this->events[] = compact( 'request_id', 'actor', 'event', 'note' );
	}

	public function events( int $request_id ): array {
		return array_values( array_filter( $this->events, static fn( array $event ): bool => $event['request_id'] === $request_id ) );
	}

	public function delete_before( array $statuses, string $before ): int {
		$before_count = count( $this->rows );
		$this->rows   = array_filter( $this->rows, static fn( array $row ): bool => ! ( in_array( $row['status'], $statuses, true ) && $row['updated_at'] < $before ) );
		return $before_count - count( $this->rows );
	}
}

final class FakeMailer extends GdprMailer {
	/** @var array<int,array{to:string,event:string,values:array<string,mixed>,lines:array<int,string>}> */
	public array $sent = array();
	/** @var array<int,string> Addresses whose emails fail. */
	public array $failing = array();

	protected function send( string $to, string $event, string $subject, string $title, array $paragraphs, array $values ): bool {
		if ( in_array( $to, $this->failing, true ) ) {
			return false;
		}
		$this->sent[] = array(
			'to'     => $to,
			'event'  => $event,
			'values' => $values,
			'lines'  => $paragraphs,
		);
		return true;
	}

	/** @return array<int,string> */
	public function events(): array {
		return array_column( $this->sent, 'event' );
	}
}

final class FakeConsentLog extends ConsentLog {
	/** @var array<int,array<string,mixed>> */
	public array $rows = array();

	public function record( array $proof ): bool {
		$this->rows[] = $proof + array(
			'id'         => (string) ( count( $this->rows ) + 1 ),
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		return true;
	}

	public function for_user( int $user_id ): array {
		return array_values( array_filter( $this->rows, static fn( array $row ): bool => (int) ( $row['user_id'] ?? 0 ) === $user_id && $user_id > 0 ) );
	}

	public function anonymise_for_user( int $user_id ): int {
		$count = 0;
		foreach ( $this->rows as &$row ) {
			if ( (int) ( $row['user_id'] ?? 0 ) === $user_id ) {
				$row['user_id'] = null;
				$row['ip']      = null;
				++$count;
			}
		}
		return $count;
	}

	public function prune( int $months ): int {
		$limit      = gmdate( 'Y-m-d H:i:s', time() - $months * MONTH_IN_SECONDS );
		$before     = count( $this->rows );
		$this->rows = array_values( array_filter( $this->rows, static fn( array $row ): bool => $row['created_at'] >= $limit ) );
		return $before - count( $this->rows );
	}
}

final class FakePolicies extends Policies {
	/** @var array<string,int> */
	public array $versions = array();
	/** @var array<int,array<string,mixed>> */
	public array $accepted = array();

	public function current_version( string $document ): int {
		return $this->versions[ $document ] ?? 0;
	}

	public function accept( int $user_id, string $document, int $version, string $ip, string $user_agent ): bool {
		$this->accepted[] = array(
			'user_id'     => $user_id,
			'document'    => $document,
			'version'     => (string) $version,
			'accepted_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		return true;
	}

	public function acceptances( int $user_id ): array {
		return array_values( array_filter( $this->accepted, static fn( array $row ): bool => $row['user_id'] === $user_id ) );
	}

	public function anonymise_for_user( int $user_id ): int {
		$count = 0;
		foreach ( $this->accepted as &$row ) {
			if ( $row['user_id'] === $user_id ) {
				$row['user_id'] = 0;
				++$count;
			}
		}
		return $count;
	}
}

final class ErrorLog {
	/** Runs $run with error_log() written to a temp file; returns what was logged. */
	public static function during( callable $run ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'bslog' );
		// phpcs:ignore WordPress.PHP.IniSet.Risky -- test only: captures error_log() output, restored below.
		$previous = ini_set( 'error_log', $file );
		try {
			$run();
		} finally {
			// phpcs:ignore WordPress.PHP.IniSet.Risky -- restores the setting changed above.
			ini_set( 'error_log', (string) $previous );
		}
		$log = (string) file_get_contents( $file ); // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- local temp file.
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- local temp file.

		return $log;
	}
}
