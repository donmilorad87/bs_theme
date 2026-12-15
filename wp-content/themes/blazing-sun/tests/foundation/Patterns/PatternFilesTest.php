<?php
/**
 * Every file in patterns/ must belong to this theme: its slug, text domain,
 * presets and images. Guards patterns ported from other themes.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Patterns;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PatternFilesTest extends TestCase {

	private const THEME_DIR = __DIR__ . '/../../..';

	/**
	 * @return array<string, array{string}>
	 */
	public static function pattern_files(): array {
		$files = glob( self::THEME_DIR . '/patterns/*.php' );
		self::assertIsArray( $files );
		self::assertNotEmpty( $files );

		return array_combine( array_map( 'basename', $files ), array_map( static fn( string $file ): array => array( $file ), $files ) );
	}

	#[DataProvider( 'pattern_files' )]
	public function test_slug_matches_the_file_and_the_theme( string $file ): void {
		$source = (string) file_get_contents( $file );

		$this->assertSame( 1, preg_match( '/^ \* Slug: (\S+)$/m', $source, $match ), 'Slug header missing' );
		$this->assertSame( 'blazing-sun/' . basename( $file, '.php' ), $match[1] );
		$this->assertSame( 1, preg_match( '/^ \* Title: \S/m', $source ), 'Title header missing' );
	}

	#[DataProvider( 'pattern_files' )]
	public function test_nothing_of_another_theme_is_left( string $file ): void {
		$source = (string) file_get_contents( $file );

		$this->assertSame( 0, preg_match( "/,\s*'(?!blazing-sun')[a-z0-9-]+'\s*\)/", $source ), 'A string uses another text domain' );
		// Presets and block styles the Ipsum theme defines and Blazing Sun does not.
		$this->assertDoesNotMatchRegularExpression( '/accent-\d|color[|-]+(base|contrast)\b|"(base|contrast)"|manrope|xx-large|duotone-1|is-style-(text-display|plain-on-color|crop-contents)|\$ipsum|ipsum_/', $source );
	}

	#[DataProvider( 'pattern_files' )]
	public function test_every_bundled_image_exists( string $file ): void {
		$source = (string) file_get_contents( $file );
		preg_match_all( "/get_(?:parent_)?theme_file_uri\(\s*'([^']+)'/", $source, $matches );

		foreach ( array_unique( $matches[1] ) as $path ) {
			$this->assertFileExists( self::THEME_DIR . '/' . $path );
		}
		$this->addToAssertionCount( 1 );
	}
}
