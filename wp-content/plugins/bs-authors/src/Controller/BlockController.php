<?php
/**
 * Registers the "BS Author Info" and "BS Author Section" blocks.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Controller;

/**
 * Both blocks are rendered on the server by their render.php and have no frontend script.
 */
final class BlockController {

	private const BLOCKS = array( 'author-info', 'author-section' );

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Absolute path of the plugin's main file.
	 */
	public function __construct( private readonly string $plugin_file ) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers the blocks.
	 */
	public function register_blocks(): void {
		foreach ( self::BLOCKS as $block ) {
			register_block_type( plugin_dir_path( $this->plugin_file ) . 'blocks/' . $block );
		}
	}
}
