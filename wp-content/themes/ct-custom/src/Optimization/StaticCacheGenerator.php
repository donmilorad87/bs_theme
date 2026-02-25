<?php
/**
 * Static Cache Generator - Crawls sitemap and saves full-page HTML to disk.
 *
 * Nginx serves these cached files directly via try_files, bypassing PHP entirely.
 *
 * @package BS_Custom
 */

namespace BSCustom\Optimization;

class StaticCacheGenerator {

    /** @var string Cache directory relative to WP content dir. */
    private static $cache_dir = 'cache/bs-static';

    /** @var int Maximum number of pages to cache. */
    const MAX_PAGES = 2000;

    /** @var int HTTP request timeout in seconds. */
    const REQUEST_TIMEOUT = 30;

    /** @var string Option name for cache metadata. */
    const META_OPTION = 'bs_static_cache_meta';

    /** @var string Option name for enabled state. */
    const ENABLED_OPTION = 'bs_static_cache_enabled';

    /** @var int Maximum sub-sitemaps to fetch. */
    const MAX_SUB_SITEMAPS = 100;

    /** @var int Maximum files to delete during purge. */
    const MAX_PURGE_FILES = 50000;

    /**
     * Fetch a URL internally by resolving the site hostname to the nginx Docker service.
     *
     * Uses CURLOPT_RESOLVE so the real site URL is used (correct Host header, cookies,
     * SSL SNI) but DNS is overridden to reach nginx inside Docker.
     *
     * @param string $url The public-facing URL to fetch.
     * @return array|\WP_Error wp_remote_get response or WP_Error.
     */
    private static function internal_fetch( $url ) {
        assert( is_string( $url ), 'URL must be a string' );
        assert( ! empty( $url ), 'URL must not be empty' );

        $parsed = wp_parse_url( home_url( '/' ) );
        $host   = isset( $parsed['host'] ) ? $parsed['host'] : '';
        $port   = 443;

        $nginx_ip = gethostbyname( 'nginx' );
        $resolve  = $host . ':' . $port . ':' . $nginx_ip;

        $curl_resolve_hook = function ( $handle ) use ( $resolve ) {
            curl_setopt( $handle, CURLOPT_RESOLVE, array( $resolve ) );
        };

        add_action( 'http_api_curl', $curl_resolve_hook, 10, 1 );

        $response = wp_remote_get( $url, array(
            'timeout'   => self::REQUEST_TIMEOUT,
            'sslverify' => false,
        ) );

        remove_action( 'http_api_curl', $curl_resolve_hook, 10 );

        return $response;
    }

    /**
     * Generate static HTML cache for all sitemap URLs.
     *
     * @return array Stats with keys: total, cached, errors.
     */
    public static function generate() {
        assert( function_exists( 'home_url' ), 'WordPress must be loaded' );
        assert( function_exists( 'wp_remote_get' ), 'wp_remote_get must exist' );

        set_time_limit( 600 );

        $base_dir = WP_CONTENT_DIR . '/' . self::$cache_dir;
        if ( ! is_dir( $base_dir ) ) {
            wp_mkdir_p( $base_dir );
        }

        $urls  = self::discover_urls();
        $stats = self::cache_urls( $urls );

        $meta = array(
            'count'     => $stats['cached'],
            'timestamp' => time(),
        );
        update_option( self::META_OPTION, $meta );

        return $stats;
    }

    /**
     * Discover all page URLs by crawling the sitemap tree level by level.
     *
     * Uses a queue (no recursion per NASA rule 1). Starts at sitemap_index.xml,
     * follows <sitemapindex> entries deeper, collects <urlset> entries as pages.
     * Supports arbitrary nesting depth (language indexes -> type sitemaps -> pages).
     *
     * @return array List of absolute page URLs.
     */
    public static function discover_urls() {
        assert( function_exists( 'home_url' ), 'home_url must exist' );
        assert( function_exists( 'wp_remote_get' ), 'wp_remote_get must exist' );

        $queue     = array( home_url( '/sitemap_index.xml' ) );
        $page_urls = array();
        $visited   = array();
        $fetches   = 0;
        $max_fetch = self::MAX_SUB_SITEMAPS;

        for ( $qi = 0; $qi < count( $queue ) && $qi < $max_fetch; $qi++ ) {
            if ( count( $page_urls ) >= self::MAX_PAGES ) {
                break;
            }

            $sitemap_url = $queue[ $qi ];

            if ( isset( $visited[ $sitemap_url ] ) ) {
                continue;
            }
            $visited[ $sitemap_url ] = true;

            $response = self::internal_fetch( $sitemap_url );

            if ( is_wp_error( $response ) ) {
                continue;
            }

            $code = wp_remote_retrieve_response_code( $response );
            if ( 200 !== $code ) {
                continue;
            }

            $body = wp_remote_retrieve_body( $response );
            if ( empty( $body ) ) {
                continue;
            }

            $parsed = self::parse_sitemap( $body );

            if ( 'index' === $parsed['type'] ) {
                for ( $j = 0; $j < count( $parsed['urls'] ) && count( $queue ) < $max_fetch; $j++ ) {
                    $queue[] = $parsed['urls'][ $j ];
                }
            } else {
                for ( $j = 0; $j < count( $parsed['urls'] ) && count( $page_urls ) < self::MAX_PAGES; $j++ ) {
                    $page_urls[] = $parsed['urls'][ $j ];
                }
            }

            $fetches++;
        }

        return array_unique( $page_urls );
    }

    /**
     * Parse a sitemap XML body and determine its type.
     *
     * Returns 'index' for <sitemapindex> (contains sub-sitemap refs)
     * and 'urlset' for <urlset> (contains actual page URLs).
     *
     * @param string $xml_body Raw XML string.
     * @return array With keys: type ('index'|'urlset'), urls (array of strings).
     */
    public static function parse_sitemap( $xml_body ) {
        assert( is_string( $xml_body ), 'XML body must be a string' );
        assert( ! empty( $xml_body ), 'XML body must not be empty' );

        $result = array( 'type' => 'urlset', 'urls' => array() );

        $prev = libxml_use_internal_errors( true );
        $xml  = simplexml_load_string( $xml_body );
        libxml_use_internal_errors( $prev );

        if ( false === $xml ) {
            return $result;
        }

        $root_name = $xml->getName();

        if ( 'sitemapindex' === $root_name ) {
            $result['type'] = 'index';
        }

        $xml->registerXPathNamespace( 'sm', 'http://www.sitemaps.org/schemas/sitemap/0.9' );

        if ( 'index' === $result['type'] ) {
            $locs = $xml->xpath( '/sm:sitemapindex/sm:sitemap/sm:loc' );
        } else {
            $locs = $xml->xpath( '/sm:urlset/sm:url/sm:loc' );
        }

        if ( ! is_array( $locs ) ) {
            return $result;
        }

        for ( $i = 0; $i < count( $locs ) && $i < self::MAX_PAGES; $i++ ) {
            $url = trim( (string) $locs[ $i ] );
            if ( ! empty( $url ) ) {
                $result['urls'][] = $url;
            }
        }

        return $result;
    }

    /**
     * Fetch and cache each URL as a static HTML file.
     *
     * @param array $urls List of absolute URLs to cache.
     * @return array Stats with keys: total, cached, errors.
     */
    public static function cache_urls( $urls ) {
        assert( is_array( $urls ), 'URLs must be an array' );
        assert( function_exists( 'wp_remote_get' ), 'wp_remote_get must exist' );

        $stats = array(
            'total'  => count( $urls ),
            'cached' => 0,
            'errors' => 0,
        );

        $max = self::MAX_PAGES;

        for ( $i = 0; $i < count( $urls ) && $i < $max; $i++ ) {
            $url      = $urls[ $i ];
            $response = self::internal_fetch( $url );

            if ( is_wp_error( $response ) ) {
                $stats['errors']++;
                continue;
            }

            $status_code = wp_remote_retrieve_response_code( $response );
            if ( 200 !== $status_code ) {
                $stats['errors']++;
                continue;
            }

            $html = wp_remote_retrieve_body( $response );
            if ( empty( $html ) ) {
                $stats['errors']++;
                continue;
            }

            $cache_path = self::url_to_cache_path( $url );
            if ( empty( $cache_path ) ) {
                $stats['errors']++;
                continue;
            }

            $dir = dirname( $cache_path );
            if ( ! is_dir( $dir ) ) {
                $created = wp_mkdir_p( $dir );
                if ( ! $created ) {
                    $stats['errors']++;
                    continue;
                }
            }

            $written = file_put_contents( $cache_path, $html );
            if ( false === $written ) {
                $stats['errors']++;
                continue;
            }

            $stats['cached']++;
        }

        return $stats;
    }

    /**
     * Convert a full URL to a cache file path.
     *
     * @param string $url Absolute URL.
     * @return string Absolute cache file path, or empty string if invalid.
     */
    public static function url_to_cache_path( $url ) {
        assert( is_string( $url ), 'URL must be a string' );
        assert( ! empty( $url ), 'URL must not be empty' );

        $home = home_url( '/' );

        if ( 0 !== strpos( $url, $home ) ) {
            return '';
        }

        $relative = substr( $url, strlen( $home ) );

        $relative = strtok( $relative, '?' );
        $relative = strtok( $relative, '#' );
        $relative = trim( $relative, '/' );

        if ( false !== strpos( $relative, '..' ) ) {
            return '';
        }

        if ( 0 === strpos( $relative, 'wp-admin' ) ) {
            return '';
        }

        if ( 0 === strpos( $relative, 'wp-json' ) ) {
            return '';
        }

        $base = WP_CONTENT_DIR . '/' . self::$cache_dir;

        if ( '' === $relative ) {
            return $base . '/index.html';
        }

        return $base . '/' . $relative . '/index.html';
    }

    /**
     * Delete the entire static cache directory.
     *
     * Uses iterative approach (no recursion per NASA rule 1).
     * Uses RecursiveDirectoryIterator with CHILD_FIRST ordering.
     *
     * @return int Number of files deleted.
     */
    public static function purge() {
        assert( defined( 'WP_CONTENT_DIR' ), 'WP_CONTENT_DIR must be defined' );

        $path = WP_CONTENT_DIR . '/' . self::$cache_dir;

        if ( ! is_dir( $path ) ) {
            delete_option( self::META_OPTION );
            return 0;
        }

        $deleted = 0;
        $max     = self::MAX_PURGE_FILES;

        $flags    = \RecursiveDirectoryIterator::SKIP_DOTS;
        $dir_iter = new \RecursiveDirectoryIterator( $path, $flags );
        $iterator = new \RecursiveIteratorIterator(
            $dir_iter,
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        $count = 0;
        foreach ( $iterator as $item ) {
            if ( $count >= $max ) {
                break;
            }

            if ( $item->isDir() ) {
                rmdir( $item->getPathname() );
            } else {
                unlink( $item->getPathname() );
                $deleted++;
            }

            $count++;
        }

        if ( is_dir( $path ) ) {
            rmdir( $path );
        }

        delete_option( self::META_OPTION );

        return $deleted;
    }

    /**
     * Get stored cache metadata.
     *
     * @return array With keys: count, timestamp.
     */
    public static function get_meta() {
        assert( function_exists( 'get_option' ), 'get_option must exist' );

        $meta = get_option( self::META_OPTION, array(
            'count'     => 0,
            'timestamp' => 0,
        ) );

        if ( ! is_array( $meta ) ) {
            return array( 'count' => 0, 'timestamp' => 0 );
        }

        return $meta;
    }

    /**
     * Check if static cache is enabled.
     *
     * @return bool
     */
    public static function is_enabled() {
        assert( function_exists( 'get_option' ), 'get_option must exist' );

        return '1' === get_option( self::ENABLED_OPTION, '0' );
    }
}
