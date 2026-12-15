<?php
/**
 * PostRepository contract — read-mostly wrapper for `wp_posts`.
 *
 * Concrete implementation delegates to WP_Query and `get_post`. Used by
 * domain services that need to query posts without coupling to WP_Query
 * directly.
 *
 * @package BlazingSun\Contracts\Repository
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Repository;

use WP_Post;

interface PostRepository {

	public function find( int $post_id ): ?WP_Post;

	/**
	 * @param array<string, mixed> $args WP_Query-compatible args.
	 * @return array<int, WP_Post>
	 */
	public function find_by( array $args ): array;

	/**
	 * @param array<string, mixed> $args WP_Query-compatible args.
	 * @return array<int, int>
	 */
	public function find_ids_by( array $args ): array;

	public function update_meta( int $post_id, string $key, mixed $value ): bool;

	public function get_meta( int $post_id, string $key, bool $single = true ): mixed;

	public function delete_meta( int $post_id, string $key ): bool;
}
