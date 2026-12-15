<?php
/**
 * WpUserMetaRepository — UserMetaRepository backed by WordPress user meta.
 *
 * @package BlazingSun\Infrastructure\Repository
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Repository;

use BlazingSun\Contracts\Repository\UserMetaRepository;

final class WpUserMetaRepository implements UserMetaRepository {

	public function get( int $user_id, string $key, bool $single = true ): mixed {
		return get_user_meta( $user_id, $key, $single );
	}

	public function set( int $user_id, string $key, mixed $value ): bool {
		return false !== update_user_meta( $user_id, $key, $value );
	}

	public function delete( int $user_id, string $key ): bool {
		return (bool) delete_user_meta( $user_id, $key );
	}
}
