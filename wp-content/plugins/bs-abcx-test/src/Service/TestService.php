<?php
/**
 * A/B/X test business logic.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Service;

use BlazingSun\AbcxTest\Model\Event;
use BlazingSun\AbcxTest\Model\Test;
use BlazingSun\AbcxTest\Model\Variant;
use InvalidArgumentException;
use RuntimeException;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are printed (templates/admin/edit.php).

/**
 * Saves tests, sends each new visitor to the page with the fewest visitors
 * so far, records landings and conversions, and builds the report.
 */
final class TestService {

	public const MAX_VARIANTS = 26;

	private const CACHE_GROUP = 'bs_abcx';

	/**
	 * The page that should get the next visitor: the one with the fewest so
	 * far, the earlier one on a tie. This is what keeps the split even
	 * (2 pages 50/50, 10 pages 10% each).
	 *
	 * @param Variant[] $variants Pages of one test, in order.
	 */
	public function pick_variant( array $variants ): ?Variant {
		$picked = null;
		foreach ( $variants as $variant ) {
			if ( null === $picked || $variant->get_assigned_count() < $picked->get_assigned_count() ) {
				$picked = $variant;
			}
		}

		return $picked;
	}

	/**
	 * Letter for a page position: 0 => A, 1 => B ... 25 => Z.
	 *
	 * @param int $index Position, starting at 0.
	 */
	public function label_for( int $index ): string {
		return chr( 65 + max( 0, min( self::MAX_VARIANTS - 1, $index ) ) );
	}

	/**
	 * Whether the text is a single "#id" or ".class".
	 *
	 * @param string $selector Text to check.
	 */
	public function is_valid_selector( string $selector ): bool {
		return strlen( $selector ) <= 190 && 1 === preg_match( '/^[#.][A-Za-z_][A-Za-z0-9_-]*$/', $selector );
	}

	/**
	 * Whether the text has the shape of a visitor id.
	 *
	 * @param string $visitor_id Text to check.
	 */
	public function is_valid_visitor_id( string $visitor_id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $visitor_id );
	}

	/**
	 * Cookie value for a visitor id: the id plus an HMAC, so nobody can make up ids to fake unique visitors.
	 *
	 * @param string $visitor_id Visitor id (32 hex characters).
	 */
	public function sign_visitor_id( string $visitor_id ): string {
		return $visitor_id . $this->visitor_signature( $visitor_id );
	}

	/**
	 * The visitor id inside a signed cookie value, null when the value was not signed by this site.
	 *
	 * @param string $cookie Cookie value.
	 */
	public function verified_visitor_id( string $cookie ): ?string {
		$visitor_id = substr( $cookie, 0, 32 );
		if ( ! $this->is_valid_visitor_id( $visitor_id ) ) {
			return null;
		}

		return hash_equals( $this->visitor_signature( $visitor_id ), substr( $cookie, 32 ) ) ? $visitor_id : null;
	}

	/**
	 * 16 hex characters of HMAC-SHA256 over the id.
	 *
	 * @param string $visitor_id Visitor id.
	 */
	private function visitor_signature( string $visitor_id ): string {
		return substr( hash_hmac( 'sha256', 'bs-abcx-visitor|' . $visitor_id, wp_salt( 'auth' ) ), 0, 16 );
	}

	/**
	 * A new random, anonymous visitor id.
	 */
	public function new_visitor_id(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Checks and cleans the edit form.
	 *
	 * @param array<string,mixed> $input name, slug, variants[] of post_id + selector.
	 * @return array{name:string,slug:string,variants:array<int,array{post_id:int,selector:string}>}
	 * @throws InvalidArgumentException With a message for the editor when a rule is broken.
	 */
	public function normalize_input( array $input ): array {
		$name = is_scalar( $input['name'] ?? null ) ? mb_substr( sanitize_text_field( (string) $input['name'] ), 0, 190 ) : '';
		if ( '' === $name ) {
			throw new InvalidArgumentException( __( 'The test needs a name.', 'bs-abcx-test' ) );
		}
		$slug_source = is_scalar( $input['slug'] ?? null ) && '' !== trim( (string) $input['slug'] ) ? (string) $input['slug'] : $name;
		$slug        = mb_substr( sanitize_title( $slug_source ), 0, 100 );
		if ( '' === $slug ) {
			throw new InvalidArgumentException( __( 'The address may contain letters, numbers and dashes.', 'bs-abcx-test' ) );
		}

		$variants = array();
		foreach ( is_array( $input['variants'] ?? null ) ? $input['variants'] : array() as $row ) {
			$post_id  = is_array( $row ) && is_numeric( $row['post_id'] ?? null ) ? (int) $row['post_id'] : 0;
			$selector = is_array( $row ) && is_scalar( $row['selector'] ?? null ) ? trim( (string) $row['selector'] ) : '';
			if ( $post_id <= 0 && '' === $selector ) {
				continue; // An untouched row of the form.
			}
			if ( isset( $variants[ $post_id ] ) ) {
				throw new InvalidArgumentException( __( 'A page can be used only once in a test.', 'bs-abcx-test' ) );
			}
			if ( 'publish' !== get_post_status( $post_id ) ) {
				throw new InvalidArgumentException( __( 'Every row needs a published page.', 'bs-abcx-test' ) );
			}
			if ( ! $this->is_valid_selector( $selector ) ) {
				throw new InvalidArgumentException( __( 'The conversion element must be a single #id or .class, for example #buy-now or .cta-button.', 'bs-abcx-test' ) );
			}
			$variants[ $post_id ] = array(
				'post_id'  => $post_id,
				'selector' => $selector,
			);
		}
		if ( count( $variants ) < 2 ) {
			throw new InvalidArgumentException( __( 'A test needs at least two pages.', 'bs-abcx-test' ) );
		}
		if ( count( $variants ) > self::MAX_VARIANTS ) {
			/* translators: %d: maximum number of pages in a test. */
			throw new InvalidArgumentException( sprintf( __( 'A test can have at most %d pages.', 'bs-abcx-test' ), self::MAX_VARIANTS ) );
		}

		return array(
			'name'     => $name,
			'slug'     => $slug,
			'variants' => array_values( $variants ),
		);
	}

	/**
	 * Report rows, one per page.
	 *
	 * @param Variant[]                                                                           $variants Pages of the test, in order.
	 * @param array<int,array{variant_id:int,event_type:string,total:int,unique_visitors:int}> $counts   From Event::counts_by_test().
	 * @return array<int,array<string,int|float|string>>
	 */
	public function summarize( array $variants, array $counts ): array {
		$by_variant = array();
		foreach ( $counts as $count ) {
			$by_variant[ $count['variant_id'] ][ $count['event_type'] ] = $count;
		}

		$rows = array();
		foreach ( $variants as $variant ) {
			$landing    = $by_variant[ $variant->get_id() ][ Event::TYPE_LANDING ] ?? null;
			$conversion = $by_variant[ $variant->get_id() ][ Event::TYPE_CONVERSION ] ?? null;
			$visitors   = (int) ( $landing['unique_visitors'] ?? 0 );
			$converted  = (int) ( $conversion['unique_visitors'] ?? 0 );
			$rows[]     = array(
				'variant_id'         => $variant->get_id(),
				'label'              => $variant->get_label(),
				'post_id'            => $variant->get_post_id(),
				'selector'           => $variant->get_conversion_selector(),
				'assigned'           => $variant->get_assigned_count(),
				'landings'           => (int) ( $landing['total'] ?? 0 ),
				'unique_landings'    => $visitors,
				'conversions'        => (int) ( $conversion['total'] ?? 0 ),
				'unique_conversions' => $converted,
				// Share of the page's visitors who converted at least once.
				'rate'               => $visitors > 0 ? round( 100 * $converted / $visitors, 1 ) : 0.0,
			);
		}

		return $rows;
	}

	/**
	 * Whole-test numbers for the top of the report.
	 *
	 * @param array<int,array<string,int|float|string>> $rows From summarize().
	 * @return array{assigned:int,unique_landings:int,unique_conversions:int,rate:float,best_rate:float}
	 */
	public function totals( array $rows ): array {
		$visitors  = (int) array_sum( array_column( $rows, 'unique_landings' ) );
		$converted = (int) array_sum( array_column( $rows, 'unique_conversions' ) );

		return array(
			'assigned'           => (int) array_sum( array_column( $rows, 'assigned' ) ),
			'unique_landings'    => $visitors,
			'unique_conversions' => $converted,
			'rate'               => $visitors > 0 ? round( 100 * $converted / $visitors, 1 ) : 0.0,
			'best_rate'          => array() === $rows ? 0.0 : (float) max( array_column( $rows, 'rate' ) ),
		);
	}

	/**
	 * Every test, newest first.
	 *
	 * @return Test[]
	 */
	public function all_tests(): array {
		return Test::find_all();
	}

	/**
	 * A test by id.
	 *
	 * @param int $test_id Test id.
	 */
	public function get_test( int $test_id ): ?Test {
		return $test_id > 0 ? Test::find( $test_id ) : null;
	}

	/**
	 * The pages of a test, in order.
	 *
	 * @param int $test_id Test id.
	 * @return Variant[]
	 */
	public function variants( int $test_id ): array {
		return Variant::find_by_test( $test_id );
	}

	/**
	 * Report rows of a test.
	 *
	 * @param int $test_id Test id.
	 * @return array<int,array<string,int|float|string>>
	 */
	public function report( int $test_id ): array {
		return $this->summarize( $this->variants( $test_id ), Event::counts_by_test( $test_id ) );
	}

	/**
	 * Creates or updates a test and its pages. A page that stays in the test
	 * keeps its numbers; a page that is removed loses them.
	 *
	 * @param int                 $test_id 0 for a new test.
	 * @param array<string,mixed> $input   The edit form.
	 * @throws InvalidArgumentException With a message for the editor when a rule is broken.
	 * @throws RuntimeException         When the database rejected a write.
	 */
	public function save_test( int $test_id, array $input ): Test {
		$clean = $this->normalize_input( $input );
		$test  = $test_id > 0 ? Test::find( $test_id ) : new Test();
		if ( null === $test ) {
			throw new InvalidArgumentException( __( 'This test no longer exists.', 'bs-abcx-test' ) );
		}

		$same_slug = Test::find_by_slug( $clean['slug'] );
		if ( null !== $same_slug && $same_slug->get_id() !== $test->get_id() ) {
			throw new InvalidArgumentException( __( 'Another test already uses this address.', 'bs-abcx-test' ) );
		}
		$existing = array();
		foreach ( $test->get_id() > 0 ? Variant::find_by_test( $test->get_id() ) : array() as $variant ) {
			$existing[ $variant->get_post_id() ] = $variant;
		}
		foreach ( $clean['variants'] as $row ) {
			$taken = isset( $existing[ $row['post_id'] ] ) ? null : Variant::find_by_post( $row['post_id'] );
			if ( null !== $taken ) {
				throw new InvalidArgumentException( __( 'One of the pages is already in another test. A page can be in one test only.', 'bs-abcx-test' ) );
			}
		}

		$test->set_name( $clean['name'] );
		$test->set_slug( $clean['slug'] );
		if ( ! $test->save() ) {
			throw new RuntimeException( 'Could not save the test.' );
		}

		// shortcut: no transaction around these writes; a failure half-way leaves a test with fewer pages, fixed by saving again. Wrap in one if that ever happens.
		foreach ( $clean['variants'] as $index => $row ) {
			$variant = $existing[ $row['post_id'] ] ?? new Variant();
			unset( $existing[ $row['post_id'] ] );
			$variant->set_test_id( $test->get_id() );
			$variant->set_post_id( $row['post_id'] );
			$variant->set_label( $this->label_for( $index ) );
			$variant->set_conversion_selector( $row['selector'] );
			$variant->set_sort_order( $index );
			if ( ! $variant->save() ) {
				throw new RuntimeException( 'Could not save a page of the test.' );
			}
		}
		foreach ( $existing as $removed ) {
			$this->delete_variant( $removed );
		}
		$this->content_changed();

		return $test;
	}

	/**
	 * Starts or stops a test.
	 *
	 * @param int  $test_id Test id.
	 * @param bool $running True to start.
	 * @throws RuntimeException When the test is missing or the database rejected the write.
	 */
	public function set_running( int $test_id, bool $running ): void {
		$test = Test::find( $test_id );
		if ( null === $test ) {
			throw new RuntimeException( 'Test not found.' );
		}
		$test->set_status( $running ? Test::STATUS_RUNNING : Test::STATUS_STOPPED );
		if ( ! $test->save() ) {
			throw new RuntimeException( 'Could not change the test status.' );
		}
		$this->content_changed();
	}

	/**
	 * Deletes a test with its pages and all their numbers.
	 *
	 * @param int $test_id Test id.
	 * @throws RuntimeException When the database rejected a delete.
	 */
	public function delete_test( int $test_id ): void {
		$test = Test::find( $test_id );
		if ( null === $test ) {
			return;
		}
		foreach ( Variant::find_by_test( $test_id ) as $variant ) {
			$this->delete_variant( $variant );
		}
		if ( ! $test->delete() ) {
			throw new RuntimeException( 'Could not delete the test.' );
		}
		$this->content_changed();
	}

	/**
	 * The running or stopped test behind an entry address.
	 *
	 * @param string $slug Last part of /abcx/<slug>/.
	 */
	public function find_by_slug( string $slug ): ?Test {
		return Test::find_by_slug( $slug );
	}

	/**
	 * The page a visitor of the entry address goes to. A visitor who already
	 * has a page keeps it; a new one gets the page with the fewest visitors
	 * and is counted there. A stopped test sends everyone to its first page
	 * and counts nothing.
	 *
	 * @param Test $test               The test.
	 * @param int  $current_variant_id Variant id from the visitor's cookie, 0 for none.
	 * @return Variant|null Null when the test has no published page.
	 */
	public function assign( Test $test, int $current_variant_id ): ?Variant {
		$published = array_values(
			array_filter(
				Variant::find_by_test( $test->get_id() ),
				static fn( Variant $variant ): bool => 'publish' === get_post_status( $variant->get_post_id() )
			)
		);
		if ( ! $test->is_running() ) {
			return $published[0] ?? null;
		}
		foreach ( $published as $variant ) {
			if ( $variant->get_id() === $current_variant_id ) {
				return $variant;
			}
		}

		$picked = $this->pick_variant( $published );
		if ( null !== $picked && ! $picked->count_assignment() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the visitor still gets a page, but the split would drift silently.
			error_log( '[bs-abcx-test] Could not count an assignment for variant ' . $picked->get_id() );
		}

		return $picked;
	}

	/**
	 * What the tracking script needs on a page, or null when the page is not
	 * in a running test. The same for every visitor, so it is safe in cached HTML.
	 *
	 * @param int $post_id Page being viewed.
	 * @return array{testId:int,variantId:int,selector:string}|null
	 */
	public function tracker_config( int $post_id ): ?array {
		$key    = 'tracker:' . $post_id . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return array() === $cached ? null : $cached;
		}

		$variant = Variant::find_by_post( $post_id );
		$test    = null === $variant ? null : Test::find( $variant->get_test_id() );
		$config  = null === $test || ! $test->is_running() ? array() : array(
			'testId'    => $test->get_id(),
			'variantId' => $variant->get_id(),
			'selector'  => $variant->get_conversion_selector(),
		);
		wp_cache_set( $key, $config, self::CACHE_GROUP, HOUR_IN_SECONDS ); // An empty array remembers "not in a test".

		return array() === $config ? null : $config;
	}

	/**
	 * Records a landing or a conversion.
	 *
	 * @param int    $variant_id Page the event happened on.
	 * @param string $event_type Event::TYPE_LANDING or Event::TYPE_CONVERSION.
	 * @param string $visitor_id Anonymous visitor id.
	 * @return bool False when the event is not acceptable (unknown page, stopped test, bad type or id).
	 * @throws RuntimeException When the database rejected the write.
	 */
	public function record_event( int $variant_id, string $event_type, string $visitor_id ): bool {
		if ( ! in_array( $event_type, array( Event::TYPE_LANDING, Event::TYPE_CONVERSION ), true ) || ! $this->is_valid_visitor_id( $visitor_id ) ) {
			return false;
		}
		$variant = Variant::find( $variant_id );
		$test    = null === $variant ? null : Test::find( $variant->get_test_id() );
		if ( null === $test || ! $test->is_running() ) {
			return false;
		}

		$event = new Event();
		$event->set_test_id( $test->get_id() );
		$event->set_variant_id( $variant->get_id() );
		$event->set_visitor_id( $visitor_id );
		$event->set_event_type( $event_type );
		if ( ! $event->save() ) {
			throw new RuntimeException( 'Could not record the event.' );
		}

		return true;
	}

	/**
	 * Test id a variant belongs to, 0 when the variant does not exist.
	 *
	 * @param int $variant_id Variant id.
	 */
	public function test_id_of_variant( int $variant_id ): int {
		$variant = $variant_id > 0 ? Variant::find( $variant_id ) : null;

		return null === $variant ? 0 : $variant->get_test_id();
	}

	/**
	 * Removes a page from its test together with its numbers.
	 *
	 * @param Variant $variant The page.
	 * @throws RuntimeException When the database rejected a delete.
	 */
	private function delete_variant( Variant $variant ): void {
		if ( ! Event::delete_by_variant( $variant->get_id() ) || ! $variant->delete() ) {
			throw new RuntimeException( 'Could not remove a page from the test.' );
		}
	}

	/**
	 * Tests or their pages changed: forget cached tracker settings and drop
	 * the theme's cached HTML, which has them printed in it.
	 */
	private function content_changed(): void {
		wp_cache_set_last_changed( self::CACHE_GROUP );

		$purge = array( '\BlazingSun\Optimization\StaticCacheGenerator', 'purge' );
		if ( is_callable( $purge ) ) {
			call_user_func( $purge );
		}
	}
}
