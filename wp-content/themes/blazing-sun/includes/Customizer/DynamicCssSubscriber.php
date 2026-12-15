<?php
/**
 * DynamicCssSubscriber — wires DynamicCssService into WordPress hooks.
 *
 * Previously `DynamicCss::boot()` registered these hooks directly. They
 * now flow through HookRegistry so the wiring is discoverable and
 * testable.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

use BlazingSun\Css\DynamicCssService;
use BlazingSun\Css\ThemePalette;
use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Optimization\AssetOptimizer;
use WP_Theme_JSON_Data;

final class DynamicCssSubscriber implements HookSubscriberInterface {

	public function __construct(
		private readonly DynamicCssService $service,
		private readonly ThemePalette $palette,
	) {}

	public function get_subscribed_hooks(): array {
		return array(
			'wp_head'                   => array( 'output', 100 ),
			'customize_save_after'      => 'invalidate',
			'block_editor_settings_all' => array( 'add_to_editor', 10, 2 ),
			'wp_theme_json_data_theme'  => array( 'add_palette_to_theme_json' ),
		);
	}

	/**
	 * Give the Site Editor and post editor canvas the Customizer colours and sizes, so
	 * the header, footer and block previews look there as they do on the site.
	 */
	public function add_to_editor( mixed $settings, mixed $context ): mixed {
		if ( ! is_array( $settings ) || ! is_object( $context ) || ! in_array( $context->name ?? '', array( 'core/edit-site', 'core/edit-post' ), true ) ) {
			return $settings;
		}
		$settings['styles']   = (array) ( $settings['styles'] ?? array() );
		$settings['styles'][] = array( 'css' => $this->service->render() );
		return $settings;
	}

	/**
	 * Emit the cached dynamic CSS inside a `<style>` tag in the document head.
	 */
	public function output(): void {
		if (
			class_exists( AssetOptimizer::class )
			&& method_exists( AssetOptimizer::class, 'should_skip_dynamic_css_output' )
			&& AssetOptimizer::should_skip_dynamic_css_output()
		) {
			return;
		}

		$css = $this->service->render();

		echo '<style id="blazing-sun-dynamic-css">' . "\n";
		bs_emit_inline_code( $css );
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			echo "body { background-color:var(--bs-body-bg-color); }\n";
		}
		echo '</style>' . "\n";
	}

	/**
	 * Hand the Customizer colours to WordPress as the theme.json palette. Done at run time
	 * with core's filter, never by writing the file: theme files are read-only on VIP.
	 */
	public function add_palette_to_theme_json( mixed $theme_json ): mixed {
		if ( ! ( $theme_json instanceof WP_Theme_JSON_Data ) ) {
			return $theme_json;
		}
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array( 'color' => array( 'palette' => $this->palette->colors() ) ),
			)
		);
	}

	public function invalidate(): void {
		$this->service->invalidate();
		// The theme.json palette carries the Customizer colours, so it is stale too.
		wp_clean_theme_json_cache();
	}
}
