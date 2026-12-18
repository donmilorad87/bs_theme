<?php
/**
 * Namespace-scoped shadows for ContactFormCptTest: the SUT's calls resolve here before the global functions.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Cpt;

function register_post_type( string $type, array $args ): void {}
function post_type_exists( string $type ): bool {
	return false;
}
function wp_insert_post( array $post ): int {
	$GLOBALS['bs_test_inserted_posts'][] = $post;
	return 0; // Stops before the meta write.
}
