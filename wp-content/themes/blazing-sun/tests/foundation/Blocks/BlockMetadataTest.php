<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Blocks;

use PHPUnit\Framework\TestCase;

/**
 * House rules for every block the theme ships (includes/Blocks/<slug>/block.json).
 */
final class BlockMetadataTest extends TestCase {

	/** @return array<string, array{string, array<string, mixed>}> */
	public static function blocks(): array {
		$blocks = array();
		foreach ( (array) glob( dirname( __DIR__, 3 ) . '/includes/Blocks/*/block.json' ) as $file ) {
			$blocks[ basename( dirname( (string) $file ) ) ] = array(
				dirname( (string) $file ),
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local block.json in the theme.
				(array) json_decode( (string) file_get_contents( (string) $file ), true ),
			);
		}
		return $blocks;
	}

	/** @dataProvider blocks */
	public function test_title_has_the_bs_prefix( string $dir, array $meta ): void {
		$this->assertStringStartsWith( 'BS ', (string) ( $meta['title'] ?? '' ) );
	}

	/** @dataProvider blocks */
	public function test_block_is_server_rendered( string $dir, array $meta ): void {
		$this->assertSame( 'file:./render.php', $meta['render'] ?? '' );
	}

	/** @dataProvider blocks */
	public function test_frontend_script_uses_the_interactivity_api( string $dir, array $meta ): void {
		$this->assertArrayNotHasKey( 'viewScript', $meta, 'Use viewScriptModule + the Interactivity API.' );
		if ( isset( $meta['viewScriptModule'] ) ) {
			$this->assertTrue( $meta['supports']['interactivity'] ?? false );
		}
	}

	/** @dataProvider blocks */
	public function test_referenced_files_exist( string $dir, array $meta ): void {
		foreach ( array( 'editorScript', 'editorStyle', 'style', 'viewScriptModule', 'render' ) as $key ) {
			$value = (string) ( $meta[ $key ] ?? '' );
			if ( str_starts_with( $value, 'file:./' ) ) {
				$this->assertFileExists( $dir . '/' . substr( $value, 7 ) );
			}
		}
	}
}
