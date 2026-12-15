<?php
/**
 * BS Email Heading — dynamic block render (email HTML: a table with inline styles).
 *
 * @package BlazingSun
 */

use BlazingSun\Email\EmailBlockRenderer;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- EmailBlockRenderer escapes every value it prints.
echo EmailBlockRenderer::render( 'heading', $attributes );
