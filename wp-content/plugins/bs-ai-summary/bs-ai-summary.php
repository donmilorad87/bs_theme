<?php
/**
 * Plugin Name: BS AI Summary
 * Description: Shows "summarize with AI" buttons above a post: each opens ChatGPT, Claude, Gemini, Perplexity, Grok or Google AI with a question about that page.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 8.6
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 * Text Domain: bs-ai-summary
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bootstrap.php';
