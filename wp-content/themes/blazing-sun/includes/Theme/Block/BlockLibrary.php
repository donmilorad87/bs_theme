<?php
/**
 * BlockLibrary — finds the blocks in includes/Blocks/library/ and reads the field
 * list ("bsFields" in block.json) that the shared library editor builds its controls from.
 *
 * @package BlazingSun\Theme\Block
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Block;

final class BlockLibrary {

	private const MAX_BLOCKS = 300;

	public function __construct( private readonly string $dir ) {}

	/**
	 * Folders that hold a block.json.
	 *
	 * @return array<int, string>
	 */
	public function folders(): array {
		$files = glob( $this->dir . '/*/block.json' );
		if ( ! is_array( $files ) ) {
			return array();
		}
		return array_map( 'dirname', array_slice( $files, 0, self::MAX_BLOCKS ) );
	}

	/**
	 * Block name → field list, for the editor.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public function fields(): array {
		$out = array();
		foreach ( $this->folders() as $folder ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
			$meta = json_decode( (string) file_get_contents( $folder . '/block.json' ), true );
			if ( ! is_array( $meta ) || ! isset( $meta['name'] ) || ! is_string( $meta['name'] ) ) {
				continue;
			}
			$out[ $meta['name'] ] = isset( $meta['bsFields'] ) && is_array( $meta['bsFields'] ) ? array_values( $meta['bsFields'] ) : array();
		}
		return $out;
	}
}
