<?php
/**
 * House rules for the store blocks (blocks/<slug>/block.json), the plugin's counterpart of the theme's BlockMetadataTest.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoreBlocksMetadataTest extends TestCase {

	/** @return array<string,array{string,array<string,mixed>}> */
	public static function blocks(): array {
		$blocks = array();
		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/blocks/*/block.json' ) as $file ) {
			$blocks[ basename( dirname( (string) $file ) ) ] = array(
				dirname( (string) $file ),
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local block.json.
				(array) json_decode( (string) file_get_contents( (string) $file ), true ),
			);
		}
		return $blocks;
	}

	public function test_there_are_blocks(): void {
		$this->assertGreaterThanOrEqual( 20, count( self::blocks() ) );
	}

	#[DataProvider( 'blocks' )]
	public function test_name_title_and_category( string $dir, array $meta ): void {
		$this->assertSame( 'bs-store/' . basename( $dir ), $meta['name'] ?? '' );
		$this->assertStringStartsWith( 'BS ', (string) ( $meta['title'] ?? '' ) );
		$this->assertSame( 'bs-store', $meta['category'] ?? '' );
		$this->assertSame( 3, $meta['apiVersion'] ?? 0 );
		$this->assertSame( 'bs-store', $meta['textdomain'] ?? '' );
	}

	#[DataProvider( 'blocks' )]
	public function test_server_rendered_through_the_renderer( string $dir, array $meta ): void {
		$this->assertSame( 'file:./render.php', $meta['render'] ?? '' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$this->assertStringContainsString( "BlockRenderer::current()->render( '" . basename( $dir ) . "'", (string) file_get_contents( $dir . '/render.php' ) );
	}

	#[DataProvider( 'blocks' )]
	public function test_one_shared_editor_script_and_the_store_script_for_behaviour( string $dir, array $meta ): void {
		$this->assertSame( 'bs-store-blocks-editor', $meta['editorScript'] ?? '' );
		$this->assertArrayNotHasKey( 'viewScript', $meta, 'behaviour comes from the store script (assets/js/public)' );
		$this->assertArrayNotHasKey( 'viewScriptModule', $meta, 'behaviour comes from the store script (assets/js/public)' );
	}

	#[DataProvider( 'blocks' )]
	public function test_attributes_are_ones_the_cleaner_knows( string $dir, array $meta ): void {
		$known = array_keys( \BlazingSun\Store\Blocks\BlockAttributes::clean( array() ) );
		$this->assertContains( 'sample', $known );
		foreach ( array_keys( (array) ( $meta['attributes'] ?? array() ) ) as $name ) {
			$this->assertContains( $name, $known, 'add "' . $name . '" to BlockAttributes::clean()' );
		}
	}
}
