<?php
/**
 * Registers the "BS Mega Menu" block.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Controller;

/**
 * The block is rendered by blocks/mega-menu/render.php; its behaviour is view.js (Interactivity API).
 */
final class BlockController {

	private const BLOCK_DIR = 'blocks/mega-menu';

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
	 * Registers the view module and the block.
	 */
	public function register_block(): void {
		$dir  = plugin_dir_path( $this->plugin_file ) . self::BLOCK_DIR;
		$file = $dir . '/view.js';

		wp_register_script_module(
			'bs-mega-menu/view',
			plugins_url( self::BLOCK_DIR . '/view.js', $this->plugin_file ),
			array( '@wordpress/interactivity' ),
			is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0'
		);

		register_block_type( $dir );
	}
}
