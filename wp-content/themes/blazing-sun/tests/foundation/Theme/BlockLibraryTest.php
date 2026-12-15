<?php
/**
 * Tests for BlockLibrary and the shape of every block in includes/Blocks/library/.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Theme;

use BlazingSun\Theme\Block\BlockLibrary;
use PHPUnit\Framework\TestCase;

final class BlockLibraryTest extends TestCase {

	private const FIELD_TYPES = array( 'text', 'textarea', 'url', 'number', 'toggle', 'select', 'image', 'repeater' );

	private BlockLibrary $library;

	protected function setUp(): void {
		parent::setUp();
		$this->library = new BlockLibrary( dirname( __DIR__, 3 ) . '/includes/Blocks/library' );
	}

	public function test_a_missing_folder_gives_no_blocks(): void {
		$empty = new BlockLibrary( __DIR__ . '/does-not-exist' );

		$this->assertSame( array(), $empty->folders() );
		$this->assertSame( array(), $empty->fields() );
	}

	public function test_fields_are_keyed_by_block_name(): void {
		$fields = $this->library->fields();

		$this->assertArrayHasKey( 'blazing-sun/faq', $fields );
		$this->assertSame( 'title', $fields['blazing-sun/faq'][0]['key'] );
	}

	public function test_every_block_follows_the_library_contract(): void {
		$folders = $this->library->folders();
		$this->assertNotEmpty( $folders );

		foreach ( $folders as $folder ) {
			$slug = basename( $folder );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file in a unit test.
			$meta = json_decode( (string) file_get_contents( $folder . '/block.json' ), true );

			$this->assertIsArray( $meta, $slug );
			$this->assertSame( 'blazing-sun/' . $slug, $meta['name'], $slug );
			$this->assertStringStartsWith( 'BS ', $meta['title'], $slug );
			$this->assertSame( 'blazing-sun', $meta['category'], $slug );
			$this->assertSame( 3, $meta['apiVersion'], $slug );
			// The inserter shows a preview only for blocks that ship an example.
			$this->assertIsArray( $meta['example']['attributes'] ?? null, $slug );
			$this->assertSame( 'file:./render.php', $meta['render'], $slug );
			$this->assertFileExists( $folder . '/render.php', $slug );
			$this->assertArrayNotHasKey( 'editorScript', $meta, $slug );
			if ( isset( $meta['style'] ) ) {
				$this->assertFileExists( $folder . '/' . substr( $meta['style'], 7 ), $slug );
			}
			if ( isset( $meta['viewScriptModule'] ) ) {
				$this->assertTrue( $meta['supports']['interactivity'] ?? false, $slug );
			}
			$this->assert_fields_match_attributes( $meta['bsFields'] ?? array(), $meta['attributes'] ?? array(), $slug );
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $fields     Field list.
	 * @param array<string, mixed>             $attributes Block attributes.
	 */
	private function assert_fields_match_attributes( array $fields, array $attributes, string $slug ): void {
		foreach ( $fields as $field ) {
			$this->assertContains( $field['type'], self::FIELD_TYPES, $slug );
			$this->assertNotSame( '', $field['label'] ?? '', $slug );
			if ( 'image' === $field['type'] ) {
				$this->assertArrayHasKey( $field['key'] . 'Id', $attributes, $slug );
				$this->assertArrayHasKey( $field['key'] . 'Url', $attributes, $slug );
				continue;
			}
			$this->assertArrayHasKey( $field['key'], $attributes, $slug . ': ' . $field['key'] );
			if ( 'repeater' === $field['type'] ) {
				$this->assertSame( 'array', $attributes[ $field['key'] ]['type'], $slug );
				$this->assertNotEmpty( $field['fields'] ?? array(), $slug );
			}
		}
	}
}
