<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\BreachLog;
use BlazingSun\Gdpr\Csv;
use BlazingSun\Gdpr\ExportArchive;
use BlazingSun\Gdpr\ProcessingRegister;
use BlazingSun\Gdpr\ZipWriter;
use PHPUnit\Framework\TestCase;

/** Breach log and processing register rules, CSV safety, ZIP export. */
final class RecordsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['bs_test_options'] = array( 'gmt_offset' => 0 );
	}

	public function test_breach_deadline_is_72_hours_after_detection(): void {
		$clean = BreachLog::clean(
			array(
				'title'       => 'Stolen laptop',
				'detected_at' => '2026-12-01T10:00',
				'risk'        => 'risk',
			)
		);

		$this->assertSame( array(), $clean['errors'] );
		$this->assertSame( '2026-12-01 10:00:00', $clean['data']['detected_at'] );
		$this->assertSame( '2026-12-04 10:00:00', $clean['data']['authority_deadline'] );
	}

	public function test_breach_detection_time_uses_the_site_timezone(): void {
		$GLOBALS['bs_test_options']['gmt_offset'] = 2;

		$this->assertSame(
			'2026-12-01 08:00:00',
			BreachLog::clean(
				array(
					'title'       => 'x',
					'detected_at' => '2026-12-01T10:00',
				)
			)['data']['detected_at']
		);
	}

	public function test_late_notification_needs_a_reason_and_high_risk_needs_subjects_notified_before_closing(): void {
		$late = BreachLog::clean(
			array(
				'title'                 => 'x',
				'detected_at'           => '2026-12-01T10:00',
				'authority_notified_at' => '2026-12-05T10:00',
				'risk'                  => 'high',
				'status'                => 'closed',
			)
		);

		$this->assertCount( 2, $late['errors'] );

		$fixed = BreachLog::clean(
			array(
				'title'                 => 'x',
				'detected_at'           => '2026-12-01T10:00',
				'authority_notified_at' => '2026-12-05T10:00',
				'delay_reason'          => 'Discovered the scope late',
				'subjects_notified_at'  => '2026-12-05T12:00',
				'risk'                  => 'high',
				'status'                => 'closed',
			)
		);
		$this->assertSame( array(), $fixed['errors'] );
	}

	public function test_breach_without_title_or_date_and_bad_enums_are_refused_or_defaulted(): void {
		$clean = BreachLog::clean(
			array(
				'risk'        => 'apocalyptic',
				'status'      => 'gone',
				'detected_at' => 'yesterday',
			)
		);

		$this->assertCount( 2, $clean['errors'] );
		$this->assertSame( 'low', $clean['data']['risk'] );
		$this->assertSame( 'open', $clean['data']['status'] );
	}

	public function test_hours_left_counts_down_until_the_authority_is_notified(): void {
		$now    = (int) strtotime( '2026-12-02 10:00:00 UTC' );
		$breach = array(
			'risk'                  => 'risk',
			'status'                => 'open',
			'authority_notified_at' => null,
			'authority_deadline'    => '2026-12-04 10:00:00',
		);

		$this->assertSame( 48.0, BreachLog::hours_left( $breach, $now ) );
		$this->assertSame( -24.0, BreachLog::hours_left( $breach, $now + 72 * HOUR_IN_SECONDS ) );
		$this->assertNull( BreachLog::hours_left( array( 'authority_notified_at' => '2026-12-02 11:00:00' ) + $breach, $now ) );
		$this->assertNull( BreachLog::hours_left( array( 'risk' => 'none' ) + $breach, $now ) );
	}

	public function test_processing_activity_needs_a_name_and_a_described_legitimate_interest(): void {
		$bad = ProcessingRegister::clean( array( 'legal_basis' => 'legitimate_interests' ) );
		$ok  = ProcessingRegister::clean(
			array(
				'name'               => 'Newsletter',
				'legal_basis'        => 'whatever',
				'role'               => 'boss',
				'special_categories' => '1',
			)
		);

		$this->assertCount( 2, $bad['errors'] );
		$this->assertSame( array(), $ok['errors'] );
		$this->assertSame( 'consent', $ok['data']['legal_basis'] );
		$this->assertSame( 'controller', $ok['data']['role'] );
		$this->assertSame( 1, $ok['data']['special_categories'] );
		$this->assertGreaterThanOrEqual( 6, count( ProcessingRegister::defaults() ) );
	}

	public function test_csv_prefixes_formula_characters_instead_of_stripping_them(): void {
		$this->assertSame( "\"'=SUM(A1)\"", Csv::cell( '=SUM(A1)' ) );
		$this->assertSame( "\"'+1\",\"'-2\",\"'@x\",\"'\tx\",\"'\rx\",\"a\"\"b\",\"\"\r\n", Csv::line( array( '+1', '-2', '@x', "\tx", "\rx", 'a"b', null ) ) );
		$this->assertSame( '"10.0.0.0"', Csv::cell( '10.0.0.0' ) );
	}

	public function test_export_json_substitutes_invalid_utf8_instead_of_writing_an_empty_file(): void {
		$document             = ExportArchive::document( 7, 'ana@example.com', array() );
		$document['groups'][] = array(
			'key'   => 'x',
			'label' => "Bad \xC3\x28 byte",
			'items' => array(),
		);

		$json = ExportArchive::json( $document );

		$this->assertStringContainsString( '"schema": "gdpr-export/1"', $json );
		$this->assertStringContainsString( "Bad \u{FFFD}( byte", $json );
	}

	public function test_export_json_that_cannot_be_encoded_is_an_error_not_an_empty_file(): void {
		$document           = ExportArchive::document( 7, 'ana@example.com', array() );
		$document['broken'] = NAN;

		$this->expectException( \RuntimeException::class );
		ExportArchive::zip( $document );
	}

	public function test_zip_holds_json_and_html_files_readable_by_ziparchive(): void {
		$document = ExportArchive::document(
			7,
			'ana@example.com',
			array(
				array(
					'key'   => 'bs-account',
					'label' => 'Account',
					'items' => array(
						array(
							array(
								'name'  => 'Bio',
								'value' => '<script>x</script> Ünï',
							),
						),
					),
				),
			)
		);
		$path     = tempnam( sys_get_temp_dir(), 'bszip' );
		file_put_contents( $path, ExportArchive::zip( $document ) );

		$zip = new \ZipArchive();
		$this->assertTrue( $zip->open( $path ) );
		$json = json_decode( (string) $zip->getFromName( 'data.json' ), true );
		$html = (string) $zip->getFromName( 'data.html' );
		$zip->close();
		unlink( $path );

		$this->assertSame( 'gdpr-export/1', $json['schema'] );
		$this->assertSame(
			array(
				'id'    => 7,
				'email' => 'ana@example.com',
			),
			$json['subject']
		);
		$this->assertSame( '<script>x</script> Ünï', $json['groups'][0]['items'][0]['Bio'] );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertSame(
			2,
			substr_count(
				ZipWriter::build(
					array(
						'a' => '1',
						'b' => '2',
					)
				),
				"PK\x01\x02"
			)
		);
	}
}
