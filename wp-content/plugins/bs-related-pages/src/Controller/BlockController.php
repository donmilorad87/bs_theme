<?php
/**
 * Registers the "BS Related Pages" block.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

namespace BlazingSun\RelatedPages\Controller;

/**
 * The block is rendered on the server by blocks/related-pages/render.php and has no frontend script.
 */
final class BlockController {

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
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Registers the block.
	 */
	public function register_block(): void {
		register_block_type( plugin_dir_path( $this->plugin_file ) . 'blocks/related-pages' );
	}
}
