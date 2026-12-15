<?php
/**
 * WpPostRepository — PostRepository backed by WP_Query / get_post.
 *
 * @package BlazingSun\Infrastructure\Repository
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Repository;

use BlazingSun\Contracts\Repository\PostRepository;
use WP_Post;
use WP_Query;

final class WpPostRepository implements PostRepository {

	public function find( int $post_id ): ?WP_Post {
		if ( $post_id <= 0 ) {
			return null;
		}
		$post = get_post( $post_id );
		return $post instanceof WP_Post ? $post : null;
	}

	public function find_by( array $args ): array {
		$query = new WP_Query( $args );
		return array_values( array_filter( $query->posts, static fn( $p ) => $p instanceof WP_Post ) );
	}

	public function find_ids_by( array $args ): array {
		$args['fields'] = 'ids';
		$query          = new WP_Query( $args );
		return array_map( 'intval', $query->posts );
	}

	public function update_meta( int $post_id, string $key, mixed $value ): bool {
		return (bool) update_post_meta( $post_id, $key, $value );
	}

	public function get_meta( int $post_id, string $key, bool $single = true ): mixed {
		return get_post_meta( $post_id, $key, $single );
	}

	public function delete_meta( int $post_id, string $key ): bool {
		return (bool) delete_post_meta( $post_id, $key );
	}
}
