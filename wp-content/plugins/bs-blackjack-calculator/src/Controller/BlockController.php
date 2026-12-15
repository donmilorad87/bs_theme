<?php
/**
 * Registers the block, its script modules and the shortcode.
 *
 * @package BlazingSun\BlackjackCalculator
 */

declare(strict_types=1);

namespace BlazingSun\BlackjackCalculator\Controller;

use BlazingSun\BlackjackCalculator\Service\CalculatorService;

/**
 * Wires the calculator into WordPress. The markup lives in
 * blocks/blackjack-calculator/render.php.
 */
final class BlockController {

	private const BLOCK_NAME = 'bs/blackjack-calculator';
	private const BLOCK_DIR  = 'blocks/blackjack-calculator';

	/**
	 * Script modules: id suffix => modules it imports.
	 */
	private const MODULES = array(
		'engine'     => array(),
		'view-model' => array( 'bs-blackjack-calculator/engine' ),
		'view'       => array( '@wordpress/interactivity', 'bs-blackjack-calculator/engine', 'bs-blackjack-calculator/view-model' ),
	);

	/**
	 * Constructor.
	 *
	 * @param CalculatorService $service     Table rules and strings.
	 * @param string            $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly CalculatorService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_shortcode( 'bs_blackjack_calculator', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Registers the frontend modules (block.json: viewScriptModule) and the block.
	 */
	public function register_block(): void {
		$dir = plugin_dir_path( $this->plugin_file ) . self::BLOCK_DIR;

		foreach ( self::MODULES as $name => $dependencies ) {
			$file = $dir . '/' . $name . '.js';
			wp_register_script_module(
				'bs-blackjack-calculator/' . $name,
				plugins_url( self::BLOCK_DIR . '/' . $name . '.js', $this->plugin_file ),
				$dependencies,
				is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0'
			);
		}

		register_block_type( $dir );
	}

	/**
	 * [bs_blackjack_calculator decks="6" surrender="false" dealer_hits_soft_17="true"]
	 *
	 * Renders through the block so the output, styles and scripts are identical.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes ('' when none).
	 */
	public function render_shortcode( $atts ): string {
		return render_block(
			array(
				'blockName'    => self::BLOCK_NAME,
				'attrs'        => $this->service->normalize_attributes( is_array( $atts ) ? $atts : array() ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}
}
