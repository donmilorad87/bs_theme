<?php
/**
 * CustomizerSubscriber — wires CustomizerService into WordPress hooks.
 *
 * Replaces the constructor-based hook registration previously done in
 * ThemeCustomizer's `__construct`.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Customize_Manager;

final class CustomizerSubscriber implements HookSubscriberInterface {

	public function __construct( private readonly CustomizerService $service ) {}

	public function get_subscribed_hooks(): array {
		return array(
			'customize_loaded_components' => 'filter_loaded_components',
			'customize_register'          => 'register_all',
		);
	}

	public function filter_loaded_components( mixed $components ): array {
		return $this->service->filter_loaded_components( is_array( $components ) ? $components : array() );
	}

	public function register_all( WP_Customize_Manager $wp_customize ): void {
		$this->service->register_all( $wp_customize );
	}
}
