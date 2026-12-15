<?php
/**
 * WpOptionRepository — OptionRepository backed by WordPress get_option/etc.
 *
 * @package BlazingSun\Infrastructure\Repository
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Repository;

use BlazingSun\Contracts\Repository\OptionRepository;

final class WpOptionRepository implements OptionRepository {

	public function get( string $key, mixed $default_value = null ): mixed {
		return get_option( $key, $default_value );
	}

	public function set( string $key, mixed $value, bool $autoload = true ): bool {
		return (bool) update_option( $key, $value, $autoload );
	}

	public function delete( string $key ): bool {
		return (bool) delete_option( $key );
	}

	public function exists( string $key ): bool {
		$sentinel = '__bs_option_missing__';
		return get_option( $key, $sentinel ) !== $sentinel;
	}
}
