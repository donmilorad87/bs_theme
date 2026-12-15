<?php
/**
 * UserMetaRepository contract — wrapper for `wp_usermeta`.
 *
 * @package BlazingSun\Contracts\Repository
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Repository;

interface UserMetaRepository {

	public function get( int $user_id, string $key, bool $single = true ): mixed;

	public function set( int $user_id, string $key, mixed $value ): bool;

	public function delete( int $user_id, string $key ): bool;
}
