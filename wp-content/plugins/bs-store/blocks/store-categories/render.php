<?php
/**
 * BS Store Categories — server render (see BlazingSun\Store\Blocks\BlockRenderer).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

echo BlazingSun\Store\Blocks\BlockRenderer::current()->render( 'store-categories', (array) $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the template parts the renderer prints.
