<?php
/**
 * Custom APCu-backed WordPress Object Cache drop-in.
 *
 * Minimal implementation — no external dependencies.
 * When APCu is unavailable, falls back to the in-memory
 * runtime cache (identical to WP's built-in default).
 *
 * @package BS_Custom
 */

/**
 * Initialise the cache "class" (global instance).
 */
function wp_cache_init() {
    $GLOBALS['wp_object_cache'] = new WP_Object_Cache();
}

/**
 * Add data to the cache if the key does not already exist.
 *
 * @param int|string $key    Cache key.
 * @param mixed      $data   Data to cache.
 * @param string     $group  Cache group.
 * @param int        $expire Expiration in seconds (0 = no expiry).
 * @return bool True on success, false if key already exists.
 */
function wp_cache_add( $key, $data, $group = '', $expire = 0 ) {
    return $GLOBALS['wp_object_cache']->add( $key, $data, $group, (int) $expire );
}

/**
 * Close the cache (no-op for APCu).
 *
 * @return bool True.
 */
function wp_cache_close() {
    return true;
}

/**
 * Decrement a numeric cache value.
 *
 * @param int|string $key    Cache key.
 * @param int        $offset Amount to decrement.
 * @param string     $group  Cache group.
 * @return int|false New value on success, false on failure.
 */
function wp_cache_decr( $key, $offset = 1, $group = '' ) {
    return $GLOBALS['wp_object_cache']->decr( $key, $offset, $group );
}

/**
 * Remove data from the cache.
 *
 * @param int|string $key   Cache key.
 * @param string     $group Cache group.
 * @return bool True on success, false on failure.
 */
function wp_cache_delete( $key, $group = '' ) {
    return $GLOBALS['wp_object_cache']->delete( $key, $group );
}

/**
 * Flush the entire cache.
 *
 * @return bool True on success, false on failure.
 */
function wp_cache_flush() {
    return $GLOBALS['wp_object_cache']->flush();
}

/**
 * Retrieve data from the cache.
 *
 * @param int|string $key   Cache key.
 * @param string     $group Cache group.
 * @param bool       $force Force a cache refresh.
 * @param bool       $found Whether key was found (passed by reference).
 * @return mixed|false Cached data on success, false on failure.
 */
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
    return $GLOBALS['wp_object_cache']->get( $key, $group, $force, $found );
}

/**
 * Retrieve multiple cache values at once.
 *
 * @param array  $keys  Array of cache keys.
 * @param string $group Cache group.
 * @param bool   $force Force a cache refresh.
 * @return array Array of key => value pairs.
 */
function wp_cache_get_multiple( $keys, $group = '', $force = false ) {
    return $GLOBALS['wp_object_cache']->get_multiple( $keys, $group, $force );
}

/**
 * Increment a numeric cache value.
 *
 * @param int|string $key    Cache key.
 * @param int        $offset Amount to increment.
 * @param string     $group  Cache group.
 * @return int|false New value on success, false on failure.
 */
function wp_cache_incr( $key, $offset = 1, $group = '' ) {
    return $GLOBALS['wp_object_cache']->incr( $key, $offset, $group );
}

/**
 * Replace data in the cache (key must already exist).
 *
 * @param int|string $key    Cache key.
 * @param mixed      $data   Data to cache.
 * @param string     $group  Cache group.
 * @param int        $expire Expiration in seconds (0 = no expiry).
 * @return bool True on success, false if key does not exist.
 */
function wp_cache_replace( $key, $data, $group = '', $expire = 0 ) {
    return $GLOBALS['wp_object_cache']->replace( $key, $data, $group, (int) $expire );
}

/**
 * Set data in the cache (creates or updates).
 *
 * @param int|string $key    Cache key.
 * @param mixed      $data   Data to cache.
 * @param string     $group  Cache group.
 * @param int        $expire Expiration in seconds (0 = no expiry).
 * @return bool True on success.
 */
function wp_cache_set( $key, $data, $group = '', $expire = 0 ) {
    return $GLOBALS['wp_object_cache']->set( $key, $data, $group, (int) $expire );
}

/**
 * Set multiple cache values at once.
 *
 * @param array  $data   Array of key => value pairs.
 * @param string $group  Cache group.
 * @param int    $expire Expiration in seconds.
 * @return array Array of key => bool results.
 */
function wp_cache_set_multiple( $data, $group = '', $expire = 0 ) {
    return $GLOBALS['wp_object_cache']->set_multiple( $data, $group, (int) $expire );
}

/**
 * Delete multiple cache values at once.
 *
 * @param array  $keys  Array of cache keys.
 * @param string $group Cache group.
 * @return array Array of key => bool results.
 */
function wp_cache_delete_multiple( $keys, $group = '' ) {
    return $GLOBALS['wp_object_cache']->delete_multiple( $keys, $group );
}

/**
 * Flush the runtime (in-memory) cache only.
 *
 * @return bool True.
 */
function wp_cache_flush_runtime() {
    return $GLOBALS['wp_object_cache']->flush_runtime();
}

/**
 * Flush cache for a specific group.
 *
 * @param string $group Cache group.
 * @return bool True on success.
 */
function wp_cache_flush_group( $group ) {
    return $GLOBALS['wp_object_cache']->flush_group( $group );
}

/**
 * Check if a group supports flushing.
 *
 * @param string $group Cache group.
 * @return bool True if the group supports flushing.
 */
function wp_cache_supports( $feature ) {
    switch ( $feature ) {
        case 'add_multiple':
        case 'set_multiple':
        case 'get_multiple':
        case 'delete_multiple':
        case 'flush_runtime':
        case 'flush_group':
            return true;
        default:
            return false;
    }
}

/**
 * Add global cache groups.
 *
 * @param string|array $groups A group or list of groups.
 */
function wp_cache_add_global_groups( $groups ) {
    $GLOBALS['wp_object_cache']->add_global_groups( $groups );
}

/**
 * Add non-persistent cache groups.
 *
 * @param string|array $groups A group or list of groups.
 */
function wp_cache_add_non_persistent_groups( $groups ) {
    $GLOBALS['wp_object_cache']->add_non_persistent_groups( $groups );
}

/**
 * Switch to a different blog in multisite.
 *
 * @param int $blog_id Blog ID.
 */
function wp_cache_switch_to_blog( $blog_id ) {
    $GLOBALS['wp_object_cache']->switch_to_blog( $blog_id );
}

/**
 * Minimal APCu-backed WordPress Object Cache.
 */
class WP_Object_Cache {

    /** @var array In-memory runtime cache. */
    private $cache = array();

    /** @var array Groups that should not be persisted to APCu. */
    private $non_persistent_groups = array();

    /** @var array Global groups shared across multisite blogs. */
    private $global_groups = array();

    /** @var int Current blog ID. */
    private $blog_prefix = 0;

    /** @var bool Whether APCu is available. */
    private $apcu_available = false;

    /** @var string Key prefix to namespace APCu entries. */
    private $key_prefix = '';

    /** @var int Cache hits counter. */
    public $cache_hits = 0;

    /** @var int Cache misses counter. */
    public $cache_misses = 0;

    /** @var array Per-group version counters for flush_group support. */
    private $group_versions = array();

    public function __construct() {
        $this->apcu_available = function_exists( 'apcu_store' ) && apcu_enabled();

        $disabled_flag = dirname( __FILE__ ) . '/.apcu-disabled';
        if ( file_exists( $disabled_flag ) ) {
            $this->apcu_available = false;
        }

        $this->blog_prefix    = is_multisite() ? get_current_blog_id() : 0;
        $this->key_prefix     = 'wp_' . ( defined( 'WP_CACHE_KEY_SALT' ) ? WP_CACHE_KEY_SALT : '' );
    }

    /**
     * Build the APCu storage key.
     *
     * @param string $key   Cache key.
     * @param string $group Cache group.
     * @return string APCu key.
     */
    private function build_key( $key, $group ) {
        $prefix = in_array( $group, $this->global_groups, true ) ? '' : (string) $this->blog_prefix;
        $version = isset( $this->group_versions[ $group ] ) ? $this->group_versions[ $group ] : 0;
        return $this->key_prefix . $prefix . ':' . $group . ':v' . $version . ':' . $key;
    }

    /**
     * Check if a group is non-persistent.
     *
     * @param string $group Cache group.
     * @return bool
     */
    private function is_non_persistent( $group ) {
        return in_array( $group, $this->non_persistent_groups, true );
    }

    public function add( $key, $data, $group = 'default', $expire = 0 ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $apcu_key = $this->build_key( $key, $group );

        if ( isset( $this->cache[ $apcu_key ] ) ) {
            return false;
        }

        if ( is_object( $data ) ) {
            $data = clone $data;
        }

        $this->cache[ $apcu_key ] = $data;

        if ( $this->apcu_available && ! $this->is_non_persistent( $group ) ) {
            return apcu_add( $apcu_key, $data, $expire );
        }

        return true;
    }

    public function delete( $key, $group = 'default' ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $apcu_key = $this->build_key( $key, $group );
        unset( $this->cache[ $apcu_key ] );

        if ( $this->apcu_available && ! $this->is_non_persistent( $group ) ) {
            return apcu_delete( $apcu_key );
        }

        return true;
    }

    public function delete_multiple( $keys, $group = 'default' ) {
        $results = array();
        foreach ( $keys as $key ) {
            $results[ $key ] = $this->delete( $key, $group );
        }
        return $results;
    }

    public function flush() {
        $this->cache = array();
        $this->group_versions = array();

        if ( $this->apcu_available ) {
            return apcu_clear_cache();
        }

        return true;
    }

    public function flush_runtime() {
        $this->cache = array();
        return true;
    }

    public function flush_group( $group ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $version = isset( $this->group_versions[ $group ] ) ? $this->group_versions[ $group ] : 0;
        $this->group_versions[ $group ] = $version + 1;

        // Clear runtime cache entries for this group.
        $prefix = $this->build_key( '', $group );
        foreach ( $this->cache as $k => $v ) {
            if ( 0 === strpos( $k, $prefix ) ) {
                unset( $this->cache[ $k ] );
            }
        }

        // Store updated version in APCu so other processes see it.
        if ( $this->apcu_available ) {
            $version_key = $this->key_prefix . 'group_version:' . $group;
            apcu_store( $version_key, $this->group_versions[ $group ], 0 );
        }

        return true;
    }

    public function get( $key, $group = 'default', $force = false, &$found = null ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $apcu_key = $this->build_key( $key, $group );

        if ( ! $force && isset( $this->cache[ $apcu_key ] ) ) {
            $found = true;
            $this->cache_hits++;
            $data = $this->cache[ $apcu_key ];
            return is_object( $data ) ? clone $data : $data;
        }

        if ( $this->apcu_available && ! $this->is_non_persistent( $group ) ) {
            $data = apcu_fetch( $apcu_key, $found );
            if ( $found ) {
                $this->cache_hits++;
                $this->cache[ $apcu_key ] = $data;
                return is_object( $data ) ? clone $data : $data;
            }
        }

        $found = false;
        $this->cache_misses++;
        return false;
    }

    public function get_multiple( $keys, $group = 'default', $force = false ) {
        $results = array();
        foreach ( $keys as $key ) {
            $results[ $key ] = $this->get( $key, $group, $force );
        }
        return $results;
    }

    public function set( $key, $data, $group = 'default', $expire = 0 ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $apcu_key = $this->build_key( $key, $group );

        if ( is_object( $data ) ) {
            $data = clone $data;
        }

        $this->cache[ $apcu_key ] = $data;

        if ( $this->apcu_available && ! $this->is_non_persistent( $group ) ) {
            apcu_store( $apcu_key, $data, $expire );
        }

        return true;
    }

    public function set_multiple( $data, $group = 'default', $expire = 0 ) {
        $results = array();
        foreach ( $data as $key => $value ) {
            $results[ $key ] = $this->set( $key, $value, $group, $expire );
        }
        return $results;
    }

    public function replace( $key, $data, $group = 'default', $expire = 0 ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $apcu_key = $this->build_key( $key, $group );

        if ( ! isset( $this->cache[ $apcu_key ] ) ) {
            if ( $this->apcu_available && ! $this->is_non_persistent( $group ) ) {
                if ( ! apcu_exists( $apcu_key ) ) {
                    return false;
                }
            } else {
                return false;
            }
        }

        return $this->set( $key, $data, $group, $expire );
    }

    public function incr( $key, $offset = 1, $group = 'default' ) {
        if ( empty( $group ) ) {
            $group = 'default';
        }

        $apcu_key = $this->build_key( $key, $group );

        if ( ! isset( $this->cache[ $apcu_key ] ) ) {
            return false;
        }

        $value = (int) $this->cache[ $apcu_key ] + (int) $offset;
        if ( $value < 0 ) {
            $value = 0;
        }

        $this->cache[ $apcu_key ] = $value;

        if ( $this->apcu_available && ! $this->is_non_persistent( $group ) ) {
            apcu_store( $apcu_key, $value, 0 );
        }

        return $value;
    }

    public function decr( $key, $offset = 1, $group = 'default' ) {
        return $this->incr( $key, -1 * (int) $offset, $group );
    }

    public function add_global_groups( $groups ) {
        $groups = (array) $groups;
        foreach ( $groups as $g ) {
            $this->global_groups[] = $g;
        }
        $this->global_groups = array_unique( $this->global_groups );
    }

    public function add_non_persistent_groups( $groups ) {
        $groups = (array) $groups;
        foreach ( $groups as $g ) {
            $this->non_persistent_groups[] = $g;
        }
        $this->non_persistent_groups = array_unique( $this->non_persistent_groups );
    }

    public function switch_to_blog( $blog_id ) {
        $this->blog_prefix = (int) $blog_id;
    }

    public function stats() {
        echo '<p>';
        echo '<strong>Cache Hits:</strong> ' . (int) $this->cache_hits . '<br />';
        echo '<strong>Cache Misses:</strong> ' . (int) $this->cache_misses . '<br />';
        echo '<strong>APCu Available:</strong> ' . ( $this->apcu_available ? 'Yes' : 'No' ) . '<br />';
        echo '</p>';
    }
}
