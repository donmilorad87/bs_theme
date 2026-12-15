<?php
/**
 * Tests for the ReadPage model (everything that does not need a database).
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Tests;

use BlazingSun\ReadPage\Model\ReadPage;
use BlazingSun\ReadPage\Service\ReadPageService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ReadPageModelTest extends TestCase {

	public function testNewRowDefaults(): void {
		$row = new ReadPage( 12 );
		$this->assertSame( 12, $row->get_post_id() );
		$this->assertSame( 0, $row->get_id() );
		$this->assertFalse( $row->get_state() );
		$this->assertSame( ReadPage::STATUS_IDLE, $row->get_status() );
		$this->assertSame( '', $row->get_audio_file() );
	}

	public function testRejectsNonPositivePostId(): void {
		$this->expectException( InvalidArgumentException::class );
		new ReadPage( 0 );
	}

	public function testRejectsUnknownStatus(): void {
		$this->expectException( InvalidArgumentException::class );
		( new ReadPage( 1 ) )->set_status( 'exploded' );
	}

	public function testSettersNormalizeValues(): void {
		$row = new ReadPage( 1 );
		$row->set_duration_seconds( -5 );
		$row->set_audio_file( '/2026/12/a.mp3' );
		$row->set_error_message( str_repeat( 'č', 600 ) );
		$row->set_id( -3 );

		$this->assertSame( 0, $row->get_duration_seconds() );
		$this->assertSame( '2026/12/a.mp3', $row->get_audio_file() );
		$this->assertSame( 500, mb_strlen( $row->get_error_message() ) );
		$this->assertSame( 0, $row->get_id() );
	}

	public function testRoundTripsADatabaseRow(): void {
		$stored = array(
			'id'               => '9',
			'post_id'          => '44',
			'state'            => '1',
			'status'           => 'done',
			'audio_file'       => '2026/12/read-page-44.mp3',
			'duration_seconds' => '125',
			'error_message'    => '',
			'updated_at'       => '2026-12-06 10:00:00',
		);
		$row    = ReadPage::from_row( $stored );

		$this->assertSame( 9, $row->get_id() );
		$this->assertTrue( $row->get_state() );
		$this->assertSame(
			array(
				'post_id'          => 44,
				'state'            => 1,
				'status'           => 'done',
				'audio_file'       => '2026/12/read-page-44.mp3',
				'duration_seconds' => 125,
				'error_message'    => '',
				'updated_at'       => '2026-12-06 10:00:00',
			),
			$row->to_row()
		);
	}

	public function testFormatClockMatchesTheJavascriptVersion(): void {
		$this->assertSame( '0:00', ReadPageService::format_clock( 0 ) );
		$this->assertSame( '0:05', ReadPageService::format_clock( 5 ) );
		$this->assertSame( '1:05', ReadPageService::format_clock( 65 ) );
		$this->assertSame( '60:00', ReadPageService::format_clock( 3600 ) );
		$this->assertSame( '0:00', ReadPageService::format_clock( -3 ) );
	}
}
