<?php
/**
 * OptionRepository contract — wrapper for `wp_options` reads/writes.
 *
 * @package BlazingSun\Contracts\Repository
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Repository;

interface OptionRepository {

	public function get( string $key, mixed $default_value = null ): mixed;

	public function set( string $key, mixed $value, bool $autoload = true ): bool;

	public function delete( string $key ): bool;

	public function exists( string $key ): bool;
}
