<?php
/**
 * Tests for Logger: entries are stored, and mailed from the chosen severity up.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Log;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Logger;
use PHPUnit\Framework\TestCase;
use wpdb;

final class LoggerTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb']                = $this->db;
		$GLOBALS['bs_store_test_mails'] = array();
		$GLOBALS['bs_store_test_user']  = 9;
	}

	private function logger( string $mail_from ): Logger {
		$this->db->results = array(
			array(
				array(
					'name'          => 'BS_LOGS_BY_EMAIL',
					'value'         => $mail_from,
					'id_shop_group' => '0',
					'id_shop'       => '0',
				),
			),
		);

		return new Logger( $this->db, new Configuration( $this->db ) );
	}

	public function testEntryIsStoredWithTheCurrentUser(): void {
		$this->assertTrue( $this->logger( '5' )->add( 'Payment failed', Log::ERROR, 402, 'Order', 12 ) );

		$insert = $this->db->calls[1];
		$this->assertSame( 'insert', $insert[0] );
		$this->assertSame( 'wp_bs_store_log', $insert[1][0] );
		$this->assertSame( 3, $insert[1][1]['severity'] );
		$this->assertSame( 402, $insert[1][1]['error_code'] );
		$this->assertSame( 'Order', $insert[1][1]['object_type'] );
		$this->assertSame( 12, $insert[1][1]['object_id'] );
		$this->assertSame( 9, $insert[1][1]['id_employee'] );
		$this->assertSame( array(), $GLOBALS['bs_store_test_mails'], '5 = never mailed' );
	}

	public function testSeverityIsKeptBetweenOneAndFour(): void {
		$this->logger( '5' )->add( 'x', 9 );
		$this->assertSame( 4, $this->db->calls[1][1][1]['severity'] );
	}

	public function testMailedFromTheChosenSeverityUp(): void {
		$logger = $this->logger( '3' );
		$logger->add( 'Just so you know', Log::WARNING );
		$this->assertSame( array(), $GLOBALS['bs_store_test_mails'] );

		$logger->add( 'Payment failed', Log::ERROR );
		$this->assertCount( 1, $GLOBALS['bs_store_test_mails'] );
		$this->assertSame( 'admin@example.com', $GLOBALS['bs_store_test_mails'][0][0] );
		$this->assertStringContainsString( 'Payment failed', $GLOBALS['bs_store_test_mails'][0][2] );
	}

	public function testEmptyMessageIsNotStored(): void {
		$this->assertFalse( $this->logger( '1' )->add( '  ' ) );
		$this->assertNotContains( 'insert', array_column( $this->db->calls, 0 ) );
	}

	public function testClearDeletesEveryEntry(): void {
		$this->assertTrue( ( new Logger( $this->db, new Configuration( $this->db ) ) )->clear() );
		$this->assertSame( 'query', $this->db->calls[0][0] );
		$this->assertStringContainsString( 'DELETE FROM %i | ["wp_bs_store_log"]', $this->db->calls[0][1] );
	}
}
