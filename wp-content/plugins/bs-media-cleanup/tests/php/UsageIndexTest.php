<?php
/**
 * What counts as "this media file is used".
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

use BlazingSun\MediaCleanup\Service\UsageIndex;
use PHPUnit\Framework\TestCase;

/**
 * Covers UsageIndex.
 */
final class UsageIndexTest extends TestCase {

	private UsageIndex $index;

	protected function setUp(): void {
		$this->index = new UsageIndex( array( 'jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4' ) );
	}

	public function test_sizes_and_edits_of_a_file_share_one_stem(): void {
		$stems = array_map(
			array( UsageIndex::class, 'stem' ),
			array( 'Photo.JPG', 'photo-300x200.jpg', 'photo-scaled.jpg', 'photo-scaled-1024x768.jpg', 'photo-e1700000000000.jpg', 'photo-e1700000000000-150x150.jpg', 'photo.jpg.webp', 'photo-rotated.jpg', 'photo%2D300x200.jpg' )
		);

		$this->assertSame( array( 'photo' ), array_values( array_unique( $stems ) ) );
		$this->assertSame( 'my-photo-2', UsageIndex::stem( 'my-photo-2.png' ) );
	}

	public function test_a_file_named_in_content_is_used_whatever_its_size_or_address(): void {
		$this->index->add_content( '<img src="https://cdn.example.com/media/2026/12/hero-1024x512.jpg" alt=""> and <a href="/wp-content/uploads/terms.pdf">terms</a>' );

		$this->assertTrue( $this->index->uses( 1, array( 'hero.jpg', 'hero-150x150.jpg' ) ) );
		$this->assertTrue( $this->index->uses( 2, array( 'terms.pdf' ) ) );
		$this->assertFalse( $this->index->uses( 3, array( 'other.jpg' ) ) );
	}

	public function test_file_names_inside_json_and_serialized_values_are_found(): void {
		$this->index->add_value( 'some_option', '{"url":"https:\/\/example.com\/wp-content\/uploads\/caf\u00e9-menu.png"}' );
		$this->index->add_value( 'widget_x', 'a:1:{s:3:"url";s:40:"https://example.com/uploads/banner.webp";}' );
		$this->index->add_content( 'background:url(pattern.png)' );

		$this->assertTrue( $this->index->uses( 1, array( 'café-menu.png' ) ) );
		$this->assertTrue( $this->index->uses( 2, array( 'banner.webp' ) ) );
		$this->assertTrue( $this->index->uses( 3, array( 'pattern.png' ) ) );
	}

	public function test_attachment_ids_in_blocks_classes_and_shortcodes_are_used(): void {
		$this->index->add_content( '<!-- wp:image {"id":11,"sizeSlug":"large"} --><img class="wp-image-12">' );
		$this->index->add_content( '<!-- wp:gallery {"ids":[13, 14]} -->[gallery ids="15,16"] <!-- wp:cover {"backgroundImageId":"17"} -->' );
		$this->index->add_content( '<!-- wp:media-text {"mediaId":18} -->' );

		foreach ( range( 11, 18 ) as $id ) {
			$this->assertTrue( $this->index->uses( $id, array( 'unrelated.jpg' ) ), (string) $id );
		}
		$this->assertFalse( $this->index->uses( 19, array( 'unrelated.jpg' ) ) );
	}

	public function test_ids_count_only_under_keys_that_hold_media(): void {
		$this->index->add_value( '_thumbnail_id', '21' );
		$this->index->add_value( '_product_image_gallery', '22,23' );
		$this->index->add_value( 'site_icon', '24' );
		$this->index->add_value( '_edit_last', '25' );
		$this->index->add_value( 'port', '26' );

		$this->assertTrue( $this->index->uses( 21, array() ) );
		$this->assertTrue( $this->index->uses( 22, array() ) );
		$this->assertTrue( $this->index->uses( 23, array() ) );
		$this->assertTrue( $this->index->uses( 24, array() ) );
		$this->assertFalse( $this->index->uses( 25, array() ) );
		$this->assertFalse( $this->index->uses( 26, array() ) );
	}

	public function test_ids_nested_in_serialized_and_json_settings_are_used(): void {
		$this->index->add_value( 'theme_mods_blazing-sun', 'a:3:{s:11:"custom_logo";i:31;s:9:"font_size";i:32;s:17:"header_image_data";O:8:"stdClass":1:{s:13:"attachment_id";i:33;}}' );
		$this->index->add_value( 'bs_settings', '{"footer_logo":34,"columns":35,"hero":{"image_id":"36"}}' );

		$this->assertTrue( $this->index->uses( 31, array() ) );
		$this->assertFalse( $this->index->uses( 32, array() ) );
		$this->assertTrue( $this->index->uses( 33, array() ) );
		$this->assertTrue( $this->index->uses( 34, array() ) );
		$this->assertFalse( $this->index->uses( 35, array() ) );
		$this->assertTrue( $this->index->uses( 36, array() ) );
	}

	public function test_ids_and_files_can_be_marked_as_used_directly(): void {
		$this->index->add_id( 41 );
		$this->index->add_file( 'https://example.com/x/kept-800x600.png' );

		$this->assertTrue( $this->index->uses( 41, array() ) );
		$this->assertTrue( $this->index->uses( 42, array( 'kept.png' ) ) );
	}
}
