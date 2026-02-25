<?php
/**
 * Asset Optimizer - Combines and optimizes enqueued scripts and styles.
 *
 * @package BS_Custom
 */

namespace BSCustom\Optimization;

class AssetOptimizer {

    /** @var string Cache directory relative to WP content dir. */
    private static $cache_dir = 'cache/bs-optimize';

    /** @var string Combined CSS code for inline output. */
    private static $inline_css = '';

    /** @var string Combined JS code for inline output. */
    private static $inline_js = '';

    /** @var bool Whether DynamicCss output has been merged into optimizer CSS. */
    private static $combined_dynamic_css = false;

    /**
     * Boot the optimizer on frontend only.
     */
    public static function boot() {
        assert( function_exists( 'add_action' ), 'WordPress must be loaded' );
        assert( function_exists( 'is_admin' ), 'is_admin must exist' );

        $apcu_mode = get_option( 'bs_optimize_apcu_enabled', '0' );
        if ( '1' === $apcu_mode ) {
            self::apply_opcache_mode( true );
        }

        $debug_on = get_option( 'bs_optimize_debug_monitor', '0' );
        if ( '1' === $debug_on ) {
            if ( ! defined( 'SAVEQUERIES' ) ) {
                define( 'SAVEQUERIES', true );
            }
        }

        if ( is_admin() ) {
            return;
        }

        add_action( 'wp_print_scripts', array( __CLASS__, 'capture_registered_assets' ), 999 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'process_assets' ), 9999 );
        add_action( 'wp_head', array( __CLASS__, 'output_inline_css' ), 1 );
        add_action( 'wp_footer', array( __CLASS__, 'output_inline_js' ), 9998 );
        add_action( 'wp_footer', array( __CLASS__, 'output_sequential_loader' ), 9999 );

        if ( '1' === $debug_on ) {
            add_action( 'wp_head', array( __CLASS__, 'output_debug_styles' ), 99 );
            add_action( 'wp_footer', array( __CLASS__, 'output_debug_bar' ), 99999 );
        }
    }

    /**
     * Capture all registered script/style handles into a transient for admin UI discovery.
     */
    public static function capture_registered_assets() {
        assert( isset( $GLOBALS['wp_scripts'] ), 'wp_scripts global must exist' );
        assert( isset( $GLOBALS['wp_styles'] ), 'wp_styles global must exist' );

        $scripts = $GLOBALS['wp_scripts'];
        $styles  = $GLOBALS['wp_styles'];

        $registered = array(
            'scripts' => array(),
            'styles'  => array(),
        );

        $max_items = 500;
        $count     = 0;
        foreach ( $scripts->registered as $handle => $dep ) {
            if ( $count >= $max_items ) {
                break;
            }
            $registered['scripts'][ $handle ] = isset( $dep->src ) ? $dep->src : '';
            $count++;
        }

        $count = 0;
        foreach ( $styles->registered as $handle => $dep ) {
            if ( $count >= $max_items ) {
                break;
            }
            $registered['styles'][ $handle ] = isset( $dep->src ) ? $dep->src : '';
            $count++;
        }

        set_transient( 'bs_optimize_registered_assets', wp_json_encode( $registered ), DAY_IN_SECONDS );
    }

    /**
     * Get a cached optimization option.
     *
     * @param string $option  Option name.
     * @param string $default Default value.
     * @return string Option value.
     */
    private static function get_cached_option( $option, $default = '' ) {
        $cached = wp_cache_get( $option, 'bs_optimize' );
        if ( false !== $cached ) {
            return $cached;
        }

        $value = get_option( $option, $default );
        wp_cache_set( $option, $value, 'bs_optimize', 300 );

        return $value;
    }

    /**
     * Process and combine enqueued assets.
     */
    public static function process_assets() {
        assert( isset( $GLOBALS['wp_scripts'] ), 'wp_scripts global must exist' );
        assert( isset( $GLOBALS['wp_styles'] ), 'wp_styles global must exist' );

        $combine_js  = self::get_cached_option( 'bs_optimize_combine_js', '0' );
        $combine_css = self::get_cached_option( 'bs_optimize_combine_css', '0' );

        if ( '1' !== $combine_js && '1' !== $combine_css ) {
            return;
        }

        $exclude_scripts_raw = self::get_cached_option( 'bs_optimize_exclude_scripts', '' );
        $exclude_styles_raw  = self::get_cached_option( 'bs_optimize_exclude_styles', '' );

        $exclude_scripts = self::parse_handle_list( $exclude_scripts_raw );
        $exclude_styles  = self::parse_handle_list( $exclude_styles_raw );

        if ( '1' === $combine_js ) {
            $inline_js = ( '1' === self::get_cached_option( 'bs_optimize_inline_js', '0' ) );
            self::combine_scripts( $exclude_scripts, $inline_js );
        }

        if ( '1' === $combine_css ) {
            $inline_css = ( '1' === self::get_cached_option( 'bs_optimize_inline_css', '0' ) );
            self::combine_styles( $exclude_styles, $inline_css );
        }
    }

    /**
     * Output inline CSS in <head> with highest priority.
     */
    public static function output_inline_css() {
        if ( empty( self::$inline_css ) ) {
            return;
        }

        echo '<style id="bs-optimized-inline-css">' . self::$inline_css . '</style>';
    }

    /**
     * Output inline JS at the bottom of the page.
     */
    public static function output_inline_js() {
        if ( empty( self::$inline_js ) ) {
            return;
        }

        echo '<script id="bs-optimized-inline-js" defer>' . self::$inline_js . '</script>';
    }

    /**
     * Check whether DynamicCss inline style output should be skipped.
     *
     * @return bool
     */
    public static function should_skip_dynamic_css_output() {
        return self::$combined_dynamic_css;
    }

    /**
     * Combine enqueued scripts into a single file or inline output.
     *
     * @param array $exclude_handles Handles to exclude from combining.
     * @param bool  $inline          Whether to render inline instead of as a file.
     */
    private static function combine_scripts( $exclude_handles, $inline = false ) {
        assert( is_array( $exclude_handles ), 'Exclude handles must be an array' );
        assert( isset( $GLOBALS['wp_scripts'] ), 'wp_scripts global must exist' );

        $wp_scripts = $GLOBALS['wp_scripts'];
        $wp_scripts->all_deps( $wp_scripts->queue );

        $to_combine   = array();
        $combined_code = '';
        $site_url      = site_url();
        $abspath       = ABSPATH;

        $max_scripts = 500;
        $count       = 0;

        foreach ( $wp_scripts->to_do as $handle ) {
            if ( $count >= $max_scripts ) {
                break;
            }
            $count++;

            if ( in_array( $handle, $exclude_handles, true ) ) {
                continue;
            }

            if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
                continue;
            }

            $dep = $wp_scripts->registered[ $handle ];
            $src = isset( $dep->src ) ? $dep->src : '';

            if ( empty( $src ) ) {
                continue;
            }

            $file_path = self::url_to_path( $src, $site_url, $abspath );
            if ( empty( $file_path ) || ! is_readable( $file_path ) ) {
                continue;
            }

            $contents = file_get_contents( $file_path );
            if ( false === $contents ) {
                continue;
            }

            $extra_script_data = $wp_scripts->get_data( $handle, 'data' );
            if ( is_string( $extra_script_data ) && '' !== $extra_script_data ) {
                $combined_code .= "/* handle: {$handle}-js-extra */\n";
                $combined_code .= $extra_script_data . "\n";
            }

            if ( method_exists( $wp_scripts, 'print_translations' ) ) {
                $translations = $wp_scripts->print_translations( $handle, false );
                if ( is_string( $translations ) && '' !== $translations ) {
                    $combined_code .= "/* handle: {$handle}-js-translations */\n";
                    $combined_code .= $translations . "\n";
                }
            }

            $before_inline = '';
            $after_inline  = '';

            if ( method_exists( $wp_scripts, 'get_inline_script_data' ) ) {
                $before_inline = $wp_scripts->get_inline_script_data( $handle, 'before' );
                $after_inline  = $wp_scripts->get_inline_script_data( $handle, 'after' );
            } else {
                $before_data = $wp_scripts->get_data( $handle, 'before' );
                $after_data  = $wp_scripts->get_data( $handle, 'after' );

                if ( is_array( $before_data ) ) {
                    $before_inline = trim( implode( "\n", $before_data ) );
                }
                if ( is_array( $after_data ) ) {
                    $after_inline = trim( implode( "\n", $after_data ) );
                }
            }

            if ( is_string( $before_inline ) && '' !== $before_inline ) {
                $combined_code .= "/* handle: {$handle}-js-before */\n";
                $combined_code .= $before_inline . "\n";
            }

            $combined_code .= "/* handle: {$handle} */\n";
            $combined_code .= "(function(){\n" . $contents . "\n})();\n";

            if ( is_string( $after_inline ) && '' !== $after_inline ) {
                $combined_code .= "/* handle: {$handle}-js-after */\n";
                $combined_code .= $after_inline . "\n";
            }
            $to_combine[]   = $handle;
        }

        if ( empty( $to_combine ) ) {
            return;
        }

        $max_dequeue = 500;
        $dq_count    = 0;
        foreach ( $to_combine as $handle ) {
            if ( $dq_count >= $max_dequeue ) {
                break;
            }
            wp_dequeue_script( $handle );
            wp_deregister_script( $handle );
            $dq_count++;
        }

        if ( $inline ) {
            self::$inline_js = $combined_code;
            return;
        }

        $cache_path = self::get_cache_dir();
        if ( false === $cache_path ) {
            return;
        }

        $hash      = md5( $combined_code );
        $file_name = "combined-{$hash}.js";
        $file_path = $cache_path . '/' . $file_name;

        if ( ! file_exists( $file_path ) ) {
            file_put_contents( $file_path, $combined_code );
        }

        $cache_url = content_url( self::$cache_dir . '/' . $file_name );
        wp_enqueue_script(
            'bs-optimized-combined-js',
            $cache_url,
            array(),
            $hash,
            array( 'strategy' => 'defer', 'in_footer' => true )
        );
    }

    /**
     * Combine enqueued styles into a single file or inline output.
     *
     * @param array $exclude_handles Handles to exclude from combining.
     * @param bool  $inline          Whether to render inline instead of as a file.
     */
    private static function combine_styles( $exclude_handles, $inline = false ) {
        assert( is_array( $exclude_handles ), 'Exclude handles must be an array' );
        assert( isset( $GLOBALS['wp_styles'] ), 'wp_styles global must exist' );

        self::$combined_dynamic_css = false;

        $wp_styles = $GLOBALS['wp_styles'];
        $wp_styles->all_deps( $wp_styles->queue );

        $to_combine   = array();
        $combined_code = '';
        $site_url      = site_url();
        $abspath       = ABSPATH;

        $max_styles = 500;
        $count      = 0;

        foreach ( $wp_styles->to_do as $handle ) {
            if ( $count >= $max_styles ) {
                break;
            }
            $count++;

            if ( in_array( $handle, $exclude_handles, true ) ) {
                continue;
            }

            if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
                continue;
            }

            $dep = $wp_styles->registered[ $handle ];
            $src = isset( $dep->src ) ? $dep->src : '';
            $src = is_string( $src ) ? $src : '';

            $style_code = '';
            $can_dequeue = true;

            $media = isset( $dep->args ) && is_string( $dep->args ) ? $dep->args : 'all';

            if ( '' !== $src ) {
                $file_path = self::url_to_path( $src, $site_url, $abspath );
                if ( empty( $file_path ) || ! is_readable( $file_path ) ) {
                    $can_dequeue = false;
                } else {
                    $contents = file_get_contents( $file_path );
                    if ( false === $contents ) {
                        $can_dequeue = false;
                    } else {
                        $clean_src = strtok( $src, '?' );
                        $base_url  = dirname( $clean_src );
                        $contents  = self::rewrite_css_urls( $contents, $base_url );

                        if ( 'all' !== $media ) {
                            $contents = "@media {$media} {\n{$contents}\n}\n";
                        }

                        $style_code .= "/* handle: {$handle} */\n";
                        $style_code .= $contents . "\n";
                    }
                }
            }

            if ( '' === $src || $can_dequeue ) {
                $inline_chunks = self::get_inline_style_chunks( $wp_styles, $handle );
                if ( ! empty( $inline_chunks ) ) {
                    $inline_code = trim( implode( "\n", $inline_chunks ) );
                    if ( '' !== $inline_code ) {
                        if ( 'all' !== $media ) {
                            $inline_code = "@media {$media} {\n{$inline_code}\n}\n";
                        }

                        $style_code .= "/* handle: {$handle}-inline */\n";
                        $style_code .= $inline_code . "\n";
                    }
                }
            }

            if ( '' === $style_code ) {
                continue;
            }

            $combined_code .= $style_code;

            if ( '' === $src || $can_dequeue ) {
                $to_combine[] = $handle;
            }
        }

        $dynamic_css = self::collect_dynamic_css_for_combine();
        if ( '' !== $dynamic_css ) {
            $combined_code .= "/* handle: ct-custom-dynamic-css */\n";
            $combined_code .= $dynamic_css . "\n";
            self::$combined_dynamic_css = true;
        }

        if ( '' === trim( $combined_code ) ) {
            return;
        }

        $max_dequeue = 500;
        $dq_count    = 0;
        foreach ( $to_combine as $handle ) {
            if ( $dq_count >= $max_dequeue ) {
                break;
            }
            wp_dequeue_style( $handle );
            wp_deregister_style( $handle );
            $dq_count++;
        }

        if ( $inline ) {
            self::$inline_css = $combined_code;
            return;
        }

        $cache_path = self::get_cache_dir();
        if ( false === $cache_path ) {
            return;
        }

        $hash      = md5( $combined_code );
        $file_name = "combined-{$hash}.css";
        $file_path = $cache_path . '/' . $file_name;

        if ( ! file_exists( $file_path ) ) {
            file_put_contents( $file_path, $combined_code );
        }

        $cache_url = content_url( self::$cache_dir . '/' . $file_name );
        wp_enqueue_style( 'bs-optimized-combined-css', $cache_url, array(), $hash );
    }

    /**
     * Collect inline CSS snippets for a style handle.
     *
     * @param \WP_Styles $wp_styles WP styles registry.
     * @param string     $handle    Style handle.
     * @return array<int, string>
     */
    private static function get_inline_style_chunks( $wp_styles, $handle ) {
        $chunks = array();

        if ( method_exists( $wp_styles, 'get_inline_style_data' ) ) {
            $inline = $wp_styles->get_inline_style_data( $handle );
            if ( is_string( $inline ) && '' !== trim( $inline ) ) {
                $chunks[] = trim( $inline );
            }

            return $chunks;
        }

        $before_data = $wp_styles->get_data( $handle, 'before' );
        $after_data  = $wp_styles->get_data( $handle, 'after' );

        if ( is_array( $before_data ) && ! empty( $before_data ) ) {
            $chunks[] = trim( implode( "\n", $before_data ) );
        } elseif ( is_string( $before_data ) && '' !== trim( $before_data ) ) {
            $chunks[] = trim( $before_data );
        }

        if ( is_array( $after_data ) && ! empty( $after_data ) ) {
            $chunks[] = trim( implode( "\n", $after_data ) );
        } elseif ( is_string( $after_data ) && '' !== trim( $after_data ) ) {
            $chunks[] = trim( $after_data );
        }

        return $chunks;
    }

    /**
     * Collect theme customizer dynamic CSS so it can be merged with combined CSS.
     *
     * @return string
     */
    private static function collect_dynamic_css_for_combine() {
        if ( ! class_exists( '\BSCustom\Customizer\DynamicCss' ) ) {
            return '';
        }

        $css = \BSCustom\Customizer\DynamicCss::build();
        if ( ! is_string( $css ) || '' === trim( $css ) ) {
            return '';
        }

        if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
            $css .= "\nbody { background-color:var(--ct-body-bg-color); }\n";
        }

        return $css;
    }

    /**
     * Output inline script for sequential (delayed) loading of excluded scripts.
     */
    public static function output_sequential_loader() {
        $sequential_raw = self::get_cached_option( 'bs_optimize_sequential_scripts', '[]' );

        assert( is_string( $sequential_raw ), 'Sequential scripts option must be a string' );

        $sequential = json_decode( $sequential_raw, true );
        if ( ! is_array( $sequential ) || empty( $sequential ) ) {
            return;
        }

        assert( is_array( $sequential ), 'Decoded sequential scripts must be an array' );

        $wp_scripts = $GLOBALS['wp_scripts'];
        $entries    = array();
        $max_items  = 50;
        $count      = 0;

        foreach ( $sequential as $item ) {
            if ( $count >= $max_items ) {
                break;
            }

            if ( ! isset( $item['handle'] ) || ! isset( $item['delay_seconds'] ) ) {
                continue;
            }

            $handle = sanitize_key( $item['handle'] );
            $delay  = absint( $item['delay_seconds'] );

            if ( $delay > 300 ) {
                $delay = 300;
            }

            if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
                continue;
            }

            $src = $wp_scripts->registered[ $handle ]->src;
            if ( empty( $src ) ) {
                continue;
            }

            if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
                $src = site_url( $src );
            }

            wp_dequeue_script( $handle );

            $entries[] = array(
                'src'   => esc_url( $src ),
                'delay' => $delay * 1000,
            );
            $count++;
        }

        if ( empty( $entries ) ) {
            return;
        }

        $json = wp_json_encode( $entries );
        echo '<script id="bs-sequential-loader">';
        echo '(function(){';
        echo 'var e=' . $json . ';';
        echo 'function l(s){var t=document.createElement("script");t.src=s;t.async=true;document.body.appendChild(t);}';
        echo 'if(document.readyState==="loading"){';
        echo 'document.addEventListener("DOMContentLoaded",function(){for(var i=0;i<e.length;i++){(function(x){setTimeout(function(){l(x.src);},x.delay);})(e[i]);}});';
        echo '}else{';
        echo 'for(var i=0;i<e.length;i++){(function(x){setTimeout(function(){l(x.src);},x.delay);})(e[i]);}';
        echo '}';
        echo '})();';
        echo '</script>';
    }

    /**
     * Visit all published pages to prewarm combined asset caches.
     *
     * @return int Number of pages visited.
     */
    public static function prewarm_all_pages() {
        assert( function_exists( 'get_posts' ), 'get_posts must exist' );
        assert( function_exists( 'wp_remote_get' ), 'wp_remote_get must exist' );

        $post_types = get_post_types( array( 'public' => true ), 'names' );
        $urls       = array();
        $max_urls   = 500;

        $urls[] = home_url( '/' );

        $posts = get_posts( array(
            'post_type'      => array_values( $post_types ),
            'post_status'    => 'publish',
            'posts_per_page' => $max_urls,
            'fields'         => 'ids',
        ) );

        $count = 0;
        foreach ( $posts as $post_id ) {
            if ( $count >= $max_urls ) {
                break;
            }
            $url = get_permalink( $post_id );
            if ( $url ) {
                $urls[] = $url;
            }
            $count++;
        }

        $urls    = array_unique( $urls );
        $visited = 0;

        foreach ( $urls as $url ) {
            if ( $visited >= $max_urls ) {
                break;
            }

            wp_remote_get( $url, array(
                'timeout'   => 30,
                'sslverify' => false,
                'blocking'  => true,
            ) );

            $visited++;
        }

        return $visited;
    }

    /**
     * Get or create the cache directory path.
     *
     * @return string|false Absolute path to cache dir, or false on failure.
     */
    private static function get_cache_dir() {
        $path = WP_CONTENT_DIR . '/' . self::$cache_dir;

        assert( is_string( $path ), 'Cache path must be a string' );

        if ( ! is_dir( $path ) ) {
            $created = wp_mkdir_p( $path );
            if ( ! $created ) {
                return false;
            }
        }

        assert( is_dir( $path ), 'Cache directory must exist after creation' );

        return $path;
    }

    /**
     * Clear the cache directory.
     *
     * @return int Number of files deleted.
     */
    public static function clear_cache() {
        wp_cache_flush_group( 'bs_optimize' );

        $path = WP_CONTENT_DIR . '/' . self::$cache_dir;

        assert( is_string( $path ), 'Cache path must be a string' );

        if ( ! is_dir( $path ) ) {
            return 0;
        }

        $files   = glob( $path . '/combined-*' );
        $deleted = 0;
        $max     = 1000;

        if ( ! is_array( $files ) ) {
            return 0;
        }

        foreach ( $files as $file ) {
            if ( $deleted >= $max ) {
                break;
            }
            if ( is_file( $file ) ) {
                unlink( $file );
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Convert a URL to a local filesystem path.
     *
     * @param string $url      The URL to convert.
     * @param string $site_url The site URL.
     * @param string $abspath  WordPress ABSPATH.
     * @return string Empty string if not local.
     */
    private static function url_to_path( $url, $site_url, $abspath ) {
        assert( is_string( $url ), 'URL must be a string' );
        assert( is_string( $site_url ), 'Site URL must be a string' );

        $url = strtok( $url, '?' );

        if ( 0 === strpos( $url, '//' ) ) {
            $url = 'https:' . $url;
        }

        if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
            return rtrim( $abspath, '/' ) . $url;
        }

        if ( 0 === strpos( $url, $site_url ) ) {
            $relative = substr( $url, strlen( $site_url ) );
            $relative = ltrim( $relative, '/' );
            return rtrim( $abspath, '/' ) . '/' . $relative;
        }

        $content_url = content_url();
        if ( 0 === strpos( $url, $content_url ) ) {
            $relative = substr( $url, strlen( $content_url ) );
            $relative = ltrim( $relative, '/' );
            return WP_CONTENT_DIR . '/' . $relative;
        }

        $includes_url = includes_url();
        if ( 0 === strpos( $url, $includes_url ) ) {
            $relative = substr( $url, strlen( $includes_url ) );
            $relative = ltrim( $relative, '/' );
            return rtrim( ABSPATH, '/' ) . '/wp-includes/' . $relative;
        }

        return '';
    }

    /**
     * Rewrite relative url() references in CSS to absolute URLs.
     *
     * @param string $css      CSS content.
     * @param string $base_url Base URL for resolving relative paths.
     * @return string CSS with rewritten URLs.
     */
    private static function rewrite_css_urls( $css, $base_url ) {
        assert( is_string( $css ), 'CSS must be a string' );
        assert( is_string( $base_url ), 'Base URL must be a string' );

        return preg_replace_callback(
            '/url\(\s*[\'"]?(?!data:|https?:|\/\/)(\.\.\/|\.\/)?([^\'"\)]+)[\'"]?\s*\)/i',
            function ( $matches ) use ( $base_url ) {
                $relative = isset( $matches[1] ) ? $matches[1] : '';
                $path     = isset( $matches[2] ) ? $matches[2] : '';

                if ( ! empty( $relative ) && 0 === strpos( $relative, '..' ) ) {
                    $resolved = dirname( $base_url ) . '/' . $path;
                } else {
                    $resolved = $base_url . '/' . $path;
                }

                return 'url("' . $resolved . '")';
            },
            $css
        );
    }

    /**
     * Output debug bar CSS in head.
     */
    public static function output_debug_styles() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        echo '<style id="bs-debug-bar-css">
#bs-debug-bar{position:fixed;bottom:0;left:0;right:0;z-index:999999;font-family:"SF Mono","Fira Code","Fira Mono","Roboto Mono","Courier New",monospace;font-size:11px;line-height:1.4;background:#1e1e2e;color:#cdd6f4;border-top:2px solid #f38ba8;max-height:50vh;display:flex;flex-direction:column}
#bs-debug-bar *{box-sizing:border-box}
.bs-debug-bar__header{display:flex;align-items:center;gap:12px;padding:6px 12px;background:#181825;border-bottom:1px solid #313244;flex-shrink:0;flex-wrap:wrap}
.bs-debug-bar__stat{padding:2px 8px;border-radius:3px;white-space:nowrap}
.bs-debug-bar__stat--queries{background:#31324480;color:#89b4fa}
.bs-debug-bar__stat--time{background:#31324480;color:#a6e3a1}
.bs-debug-bar__stat--cache-hit{background:#31324480;color:#a6e3a1}
.bs-debug-bar__stat--cache-miss{background:#31324480;color:#f38ba8}
.bs-debug-bar__stat--apcu{background:#31324480;color:#f9e2af}
.bs-debug-bar__stat--memory{background:#31324480;color:#cba6f7}
.bs-debug-bar__toggle{margin-left:auto;background:#45475a;color:#cdd6f4;border:none;padding:3px 10px;border-radius:3px;cursor:pointer;font-family:inherit;font-size:11px}
.bs-debug-bar__toggle:hover{background:#585b70}
.bs-debug-bar__close{background:#f38ba8;color:#1e1e2e;border:none;padding:3px 10px;border-radius:3px;cursor:pointer;font-family:inherit;font-size:11px;font-weight:700}
.bs-debug-bar__close:hover{background:#eba0ac}
.bs-debug-bar__body{overflow-y:auto;flex:1;display:none}
.bs-debug-bar__body--open{display:block}
.bs-debug-bar__table{width:100%;border-collapse:collapse}
.bs-debug-bar__table th{position:sticky;top:0;background:#181825;padding:4px 8px;text-align:left;color:#89b4fa;border-bottom:1px solid #313244;font-weight:600}
.bs-debug-bar__table td{padding:4px 8px;border-bottom:1px solid #31324480;vertical-align:top;word-break:break-all}
.bs-debug-bar__table tr:hover td{background:#31324440}
.bs-debug-bar__table .bs-debug-slow{color:#f38ba8;font-weight:700}
.bs-debug-bar__table .bs-debug-caller{color:#6c7086;font-size:10px}
</style>';
    }

    /**
     * Render the debug bar in the footer (admins only).
     */
    public static function output_debug_bar() {
        error_log( '[BS_DEBUG] output_debug_bar called. is_user_logged_in=' . ( is_user_logged_in() ? 'yes' : 'no' ) . ' can_manage=' . ( current_user_can( 'manage_options' ) ? 'yes' : 'no' ) . ' user_id=' . get_current_user_id() );
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        global $wpdb, $wp_object_cache;

        $load_time = 0;
        if ( defined( 'WP_START_TIMESTAMP' ) ) {
            $load_time = microtime( true ) - WP_START_TIMESTAMP;
        } elseif ( isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ) {
            $load_time = microtime( true ) - $_SERVER['REQUEST_TIME_FLOAT'];
        }

        $query_count = 0;
        $queries     = array();
        $total_qtime = 0;

        if ( defined( 'SAVEQUERIES' ) && SAVEQUERIES && isset( $wpdb->queries ) && is_array( $wpdb->queries ) ) {
            $query_count = count( $wpdb->queries );
            $max_display = 200;
            $idx         = 0;
            foreach ( $wpdb->queries as $q ) {
                if ( $idx >= $max_display ) {
                    break;
                }
                $sql    = isset( $q[0] ) ? $q[0] : '';
                $qtime  = isset( $q[1] ) ? (float) $q[1] : 0;
                $caller = isset( $q[2] ) ? $q[2] : '';
                $total_qtime += $qtime;
                $queries[] = array(
                    'sql'    => $sql,
                    'time'   => $qtime,
                    'caller' => $caller,
                );
                $idx++;
            }
        }

        $cache_hits   = 0;
        $cache_misses = 0;
        if ( isset( $wp_object_cache ) && isset( $wp_object_cache->cache_hits ) ) {
            $cache_hits   = (int) $wp_object_cache->cache_hits;
            $cache_misses = (int) $wp_object_cache->cache_misses;
        }

        $apcu_info_str = '';
        if ( function_exists( 'apcu_enabled' ) && apcu_enabled() && function_exists( 'apcu_cache_info' ) ) {
            $ainfo = apcu_cache_info( true );
            $amem  = apcu_sma_info( true );
            if ( is_array( $ainfo ) && is_array( $amem ) ) {
                $ahits    = isset( $ainfo['num_hits'] ) ? (int) $ainfo['num_hits'] : 0;
                $amisses  = isset( $ainfo['num_misses'] ) ? (int) $ainfo['num_misses'] : 0;
                $aentries = isset( $ainfo['num_entries'] ) ? (int) $ainfo['num_entries'] : 0;
                $amem_used  = isset( $amem['seg_size'], $amem['avail_mem'] ) ? (int) $amem['seg_size'] - (int) $amem['avail_mem'] : 0;
                $amem_total = isset( $amem['seg_size'] ) ? (int) $amem['seg_size'] : 0;
                $apcu_info_str = sprintf(
                    'APCu H:%d M:%d E:%d Mem:%s/%s',
                    $ahits,
                    $amisses,
                    $aentries,
                    size_format( $amem_used ),
                    size_format( $amem_total )
                );
            }
        }

        $peak_mem = memory_get_peak_usage( true );

        echo '<div id="bs-debug-bar">';
        echo '<div class="bs-debug-bar__header">';
        echo '<span class="bs-debug-bar__stat bs-debug-bar__stat--queries">';
        echo 'Queries: ' . (int) $query_count;
        if ( $total_qtime > 0 ) {
            echo ' (' . number_format( $total_qtime * 1000, 1 ) . 'ms)';
        }
        echo '</span>';
        echo '<span class="bs-debug-bar__stat bs-debug-bar__stat--time">Page: ' . number_format( $load_time * 1000, 1 ) . 'ms</span>';
        echo '<span class="bs-debug-bar__stat bs-debug-bar__stat--cache-hit">Cache Hit: ' . (int) $cache_hits . '</span>';
        echo '<span class="bs-debug-bar__stat bs-debug-bar__stat--cache-miss">Cache Miss: ' . (int) $cache_misses . '</span>';

        if ( ! empty( $apcu_info_str ) ) {
            echo '<span class="bs-debug-bar__stat bs-debug-bar__stat--apcu">' . esc_html( $apcu_info_str ) . '</span>';
        }

        echo '<span class="bs-debug-bar__stat bs-debug-bar__stat--memory">Mem: ' . esc_html( size_format( $peak_mem ) ) . '</span>';

        echo '<button type="button" class="bs-debug-bar__toggle" onclick="var b=document.getElementById(\'bs-debug-queries\');b.classList.toggle(\'bs-debug-bar__body--open\');this.textContent=b.classList.contains(\'bs-debug-bar__body--open\')?\'Hide Queries\':\'Show Queries\'">';
        echo 'Show Queries</button>';
        echo '<button type="button" class="bs-debug-bar__close" onclick="document.getElementById(\'bs-debug-bar\').style.display=\'none\'">X</button>';
        echo '</div>';

        echo '<div id="bs-debug-queries" class="bs-debug-bar__body">';
        if ( ! empty( $queries ) ) {
            echo '<table class="bs-debug-bar__table">';
            echo '<thead><tr><th>#</th><th>Time</th><th>SQL</th><th>Caller</th></tr></thead>';
            echo '<tbody>';
            $max_render = 200;
            $qi         = 0;
            foreach ( $queries as $i => $q ) {
                if ( $qi >= $max_render ) {
                    break;
                }
                $slow_class = ( $q['time'] > 0.05 ) ? ' class="bs-debug-slow"' : '';
                $time_ms    = number_format( $q['time'] * 1000, 2 );

                echo '<tr>';
                echo '<td>' . ( $i + 1 ) . '</td>';
                echo '<td' . $slow_class . '>' . esc_html( $time_ms ) . 'ms</td>';
                echo '<td>' . esc_html( $q['sql'] ) . '</td>';

                $caller_short = $q['caller'];
                if ( strlen( $caller_short ) > 120 ) {
                    $caller_short = substr( $caller_short, -120 );
                }
                echo '<td class="bs-debug-caller">' . esc_html( $caller_short ) . '</td>';
                echo '</tr>';
                $qi++;
            }
            echo '</tbody></table>';

            if ( $query_count > $max_render ) {
                echo '<div style="padding:8px 12px;color:#6c7086">Showing ' . $max_render . ' of ' . $query_count . ' queries</div>';
            }
        } else {
            echo '<div style="padding:12px;color:#6c7086">No query data. SAVEQUERIES may not be active for this request.</div>';
        }
        echo '</div>';
        echo '</div>';
    }

    /**
     * Apply OPcache production/development mode settings at runtime.
     *
     * Production (APCu ON):  stat=0, validate_timestamps=0
     * Development (APCu OFF): stat=1, validate_timestamps=1
     *
     * @param bool $production Whether to enable production mode.
     */
    public static function apply_opcache_mode( $production ) {
        assert( is_bool( $production ), 'Production flag must be boolean' );

        if ( ! function_exists( 'opcache_reset' ) ) {
            return;
        }

        $stat      = $production ? '0' : '1';
        $validate  = $production ? '0' : '1';

        ini_set( 'opcache.validate_timestamps', $validate );
        ini_set( 'opcache.revalidate_freq', $production ? '0' : '60' );

        opcache_reset();
    }

    /**
     * Parse a comma-separated handle list into an array.
     *
     * @param string $raw Comma-separated string.
     * @return array Trimmed, non-empty handle names.
     */
    private static function parse_handle_list( $raw ) {
        assert( is_string( $raw ) || empty( $raw ), 'Handle list must be a string or empty' );

        if ( empty( $raw ) || ! is_string( $raw ) ) {
            return array();
        }

        $parts   = explode( ',', $raw );
        $handles = array();
        $max     = 200;
        $count   = 0;

        foreach ( $parts as $part ) {
            if ( $count >= $max ) {
                break;
            }
            $trimmed = trim( $part );
            if ( '' !== $trimmed ) {
                $handles[] = $trimmed;
                $count++;
            }
        }

        return $handles;
    }
}
