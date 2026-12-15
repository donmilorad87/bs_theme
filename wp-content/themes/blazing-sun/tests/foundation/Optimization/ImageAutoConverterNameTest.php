<?php
/**
 * A new upload must never take the name of an image the converter already turned into .webp / .avif:
 * "1.jpg" is converted to "1.avif" and deleted, so WordPress would happily give the next "1.jpg" the same name and the
 * conversion would overwrite the first image.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Optimization;

use BlazingSun\Optimization\ImageAutoConverter;
use PHPUnit\Framework\TestCase;

final class ImageAutoConverterNameTest extends TestCase {

	/**
	 * Name check against a fixed folder listing.
	 *
	 * @param string[] $files Files in the folder.
	 */
	private function exists_in( array $files ): \Closure {
		return static fn( string $name ): bool => in_array( $name, $files, true );
	}

	public function test_name_taken_by_a_converted_image_gets_the_next_free_number(): void {
		$this->assertSame( '1-1.jpg', ImageAutoConverter::free_name( '1.jpg', $this->exists_in( array( '1.avif' ) ) ) );
		$this->assertSame( '1-2.jpg', ImageAutoConverter::free_name( '1.jpg', $this->exists_in( array( '1.avif', '1-1.webp' ) ) ) );
		$this->assertSame( 'photo-3.png', ImageAutoConverter::free_name( 'photo.png', $this->exists_in( array( 'photo.webp', 'photo-1.avif', 'photo-2.png' ) ) ) );
	}

	public function test_free_name_is_kept(): void {
		$this->assertSame( '1.jpg', ImageAutoConverter::free_name( '1.jpg', $this->exists_in( array( '2.avif', '1.pdf' ) ) ) );
	}

	public function test_files_that_are_never_converted_are_left_alone(): void {
		$this->assertSame( 'manual.pdf', ImageAutoConverter::free_name( 'manual.pdf', $this->exists_in( array( 'manual.avif' ) ) ) );
	}
}
