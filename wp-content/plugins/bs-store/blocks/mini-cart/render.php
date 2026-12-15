<?php
/**
 * BS Store Mini-cart — server render (see BlazingSun\Store\Blocks\BlockRenderer).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

echo BlazingSun\Store\Blocks\BlockRenderer::current()->render( 'mini-cart', (array) $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the template parts the renderer prints.
