<?php
/**
 * Tests of CustomizationService::check(): what a buyer typed or uploaded for a personalised product.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CustomizationService;
use PHPUnit\Framework\TestCase;

final class CustomizationServiceTest extends TestCase {

	private const MAX = 1048576;

	private static function fields(): array {
		return array(
			array(
				'id_customization_field' => 1,
				'type'                   => 1,
				'required'               => 1,
				'name'                   => 'Name',
			),
			array(
				'id_customization_field' => 2,
				'type'                   => 1,
				'required'               => 0,
				'name'                   => 'Note',
			),
			array(
				'id_customization_field' => 3,
				'type'                   => 0,
				'required'               => 0,
				'name'                   => 'Logo',
			),
		);
	}

	private static function file( string $name, int $size = 100, int $error = UPLOAD_ERR_OK ): array {
		return array(
			'name'     => $name,
			'type'     => 'image/png',
			'tmp_name' => '/tmp/php123',
			'error'    => $error,
			'size'     => $size,
		);
	}

	public function test_valid_input_is_kept_trimmed_and_unknown_fields_dropped(): void {
		$result = CustomizationService::check(
			self::fields(),
			array(
				1  => '  Ana  ',
				2  => '',
				99 => 'not a field',
			),
			array( 3 => self::file( 'logo.PNG' ) ),
			self::MAX
		);
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array( 1 => 'Ana' ), $result['texts'] );
		$this->assertSame( array( 3 ), array_keys( $result['files'] ) );
	}

	public function test_required_field_must_be_filled(): void {
		$result = CustomizationService::check( self::fields(), array( 1 => '   ' ), array(), self::MAX );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'Name', $result['errors'][0] );
	}

	public function test_required_file_must_be_sent(): void {
		$fields                = self::fields();
		$fields[2]['required'] = 1;
		$result                = CustomizationService::check( $fields, array( 1 => 'Ana' ), array( 3 => self::file( '', 0, UPLOAD_ERR_NO_FILE ) ), self::MAX );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'Logo', $result['errors'][0] );
	}

	public function test_long_text_and_markup_are_refused_or_cleaned(): void {
		$result = CustomizationService::check( self::fields(), array( 1 => str_repeat( 'a', CustomizationService::TEXT_LENGTH + 1 ) ), array(), self::MAX );
		$this->assertCount( 1, $result['errors'] );
		$clean = CustomizationService::check( self::fields(), array( 1 => '<b>Ana</b>' ), array(), self::MAX );
		$this->assertSame( array( 1 => 'Ana' ), $clean['texts'] );
	}

	public function test_files_must_be_small_images_that_arrived(): void {
		foreach ( array(
			self::file( 'logo.php' ),
			self::file( 'logo.svg' ),
			self::file( 'logo.png', self::MAX + 1 ),
			self::file( 'logo.png', 100, UPLOAD_ERR_PARTIAL ),
		) as $file ) {
			$result = CustomizationService::check( self::fields(), array( 1 => 'Ana' ), array( 3 => $file ), self::MAX );
			$this->assertCount( 1, $result['errors'], $file['name'] );
			$this->assertSame( array(), $result['files'] );
		}
	}

	public function test_non_text_input_is_ignored(): void {
		$result = CustomizationService::check( self::fields(), array( 1 => array( 'x' ) ), array( 3 => 'junk' ), self::MAX );
		$this->assertCount( 1, $result['errors'], 'an array is not a filled-in text' );
		$this->assertSame( array(), $result['files'] );
	}
}
