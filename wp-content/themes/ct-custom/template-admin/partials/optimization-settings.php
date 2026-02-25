<?php
/**
 * Optimization settings admin partial.
 *
 * @package BS_Custom
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$bs_combine_js  = get_option( 'bs_optimize_combine_js', '0' );
$bs_combine_css = get_option( 'bs_optimize_combine_css', '0' );
$bs_inline_js   = get_option( 'bs_optimize_inline_js', '0' );
$bs_inline_css  = get_option( 'bs_optimize_inline_css', '0' );

$bs_exclude_scripts = get_option( 'bs_optimize_exclude_scripts', '' );
$bs_exclude_styles  = get_option( 'bs_optimize_exclude_styles', '' );

$bs_sequential_raw = get_option( 'bs_optimize_sequential_scripts', '[]' );
$bs_sequential     = json_decode( $bs_sequential_raw, true );
if ( ! is_array( $bs_sequential ) ) {
    $bs_sequential = array();
}

$bs_sequential_text = '';
foreach ( $bs_sequential as $bs_seq_item ) {
    if ( isset( $bs_seq_item['handle'] ) && isset( $bs_seq_item['delay_seconds'] ) ) {
        $bs_sequential_text .= esc_attr( $bs_seq_item['handle'] ) . ':' . absint( $bs_seq_item['delay_seconds'] ) . "\n";
    }
}
$bs_sequential_text = trim( $bs_sequential_text );

$bs_image_autoconvert  = get_option( 'bs_image_autoconvert_enabled', '0' );
$bs_image_webp_quality = get_option( 'bs_image_webp_quality', '82' );
$bs_image_avif_quality = get_option( 'bs_image_avif_quality', '60' );
$bs_avif_available     = function_exists( 'imageavif' );

$bs_apcu_object_cache = get_option( 'bs_optimize_apcu_object_cache', '1' );
$bs_apcu_enabled      = get_option( 'bs_optimize_apcu_enabled', '0' );
$bs_apcu_available    = function_exists( 'apcu_enabled' ) && apcu_enabled();
$bs_debug_monitor     = get_option( 'bs_optimize_debug_monitor', '0' );

$bs_static_cache_enabled = get_option( 'bs_static_cache_enabled', '0' );
$bs_static_cache_meta    = get_option( 'bs_static_cache_meta', array( 'count' => 0, 'timestamp' => 0 ) );
if ( ! is_array( $bs_static_cache_meta ) ) {
    $bs_static_cache_meta = array( 'count' => 0, 'timestamp' => 0 );
}
?>

<div class="ct-optimization-section"
     data-nonce="<?php echo esc_attr( wp_create_nonce( 'admin_save_optimization_settings_nonce' ) ); ?>"
     data-prewarm-nonce="<?php echo esc_attr( wp_create_nonce( 'admin_prewarm_cache_nonce' ) ); ?>"
     data-static-cache-nonce="<?php echo esc_attr( wp_create_nonce( 'admin_static_cache_nonce' ) ); ?>"
     data-ajax-url="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>">

    <h2><?php esc_html_e( 'Optimization', 'ct-custom' ); ?></h2>

    <form id="bs_optimization_form" class="ct-seo-form">
        <div class="ct-seo-field ct-seo-field--toggle">
            <label><?php esc_html_e( 'Combine JavaScript', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_optimize_combine_js" class="ct-seo-toggle__input" <?php checked( '1', $bs_combine_js ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
        </div>

        <div class="ct-seo-field ct-seo-field--toggle ct-optimize-sub-toggle">
            <label><?php esc_html_e( 'Inline JavaScript', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_optimize_inline_js" class="ct-seo-toggle__input" <?php checked( '1', $bs_inline_js ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
            <p class="ct-seo-field__hint"><?php esc_html_e( 'Render combined JS inline at the bottom of the page instead of as a file. Deferred.', 'ct-custom' ); ?></p>
        </div>

        <div class="ct-seo-field ct-seo-field--toggle">
            <label><?php esc_html_e( 'Combine CSS', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_optimize_combine_css" class="ct-seo-toggle__input" <?php checked( '1', $bs_combine_css ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
        </div>

        <div class="ct-seo-field ct-seo-field--toggle ct-optimize-sub-toggle">
            <label><?php esc_html_e( 'Inline CSS', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_optimize_inline_css" class="ct-seo-toggle__input" <?php checked( '1', $bs_inline_css ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
            <p class="ct-seo-field__hint"><?php esc_html_e( 'Render combined CSS inline in the <head> with highest priority. Eliminates render-blocking stylesheet.', 'ct-custom' ); ?></p>
        </div>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'Exclude Scripts', 'ct-custom' ); ?></h3>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'Comma-separated registered script handles to exclude from combining.', 'ct-custom' ); ?></p>
        <div class="ct-seo-field">
            <textarea id="bs_optimize_exclude_scripts" class="ct-seo-form__textarea ct-optimize-textarea" rows="3"
                      placeholder="<?php esc_attr_e( 'jquery, wp-embed, wp-polyfill', 'ct-custom' ); ?>"><?php echo esc_textarea( $bs_exclude_scripts ); ?></textarea>
        </div>

        <h3><?php esc_html_e( 'Exclude Styles', 'ct-custom' ); ?></h3>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'Comma-separated registered style handles to exclude from combining.', 'ct-custom' ); ?></p>
        <div class="ct-seo-field">
            <textarea id="bs_optimize_exclude_styles" class="ct-seo-form__textarea ct-optimize-textarea" rows="3"
                      placeholder="<?php esc_attr_e( 'dashicons, wp-block-library', 'ct-custom' ); ?>"><?php echo esc_textarea( $bs_exclude_styles ); ?></textarea>
        </div>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'Sequential Script Loading', 'ct-custom' ); ?></h3>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'For excluded scripts, set delay in seconds after DOMContentLoaded. Format: handle:seconds (one per line). Example: jquery-migrate:5', 'ct-custom' ); ?></p>
        <div class="ct-seo-field">
            <textarea id="bs_optimize_sequential_scripts" class="ct-seo-form__textarea ct-optimize-textarea" rows="5"
                      placeholder="<?php esc_attr_e( "jquery-migrate:5\nwp-embed:10", 'ct-custom' ); ?>"><?php echo esc_textarea( $bs_sequential_text ); ?></textarea>
        </div>

        <div class="ct-seo-form__actions">
            <button type="button" id="bs_optimization_save" class="button button-primary"><?php esc_html_e( 'Save Optimization Settings', 'ct-custom' ); ?></button>
            <span class="ct-seo-form__status" id="bs_optimization_status"></span>
        </div>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'APCu Object Cache', 'ct-custom' ); ?></h3>
        <?php if ( $bs_apcu_available ) : ?>
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable APCu Object Cache', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_optimize_apcu_object_cache" class="ct-seo-toggle__input" <?php checked( '1', $bs_apcu_object_cache ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
            <p class="ct-seo-field__hint">
                <?php esc_html_e( 'ON = APCu shared memory cache active (persistent across requests). OFF = WordPress default in-memory cache only (per-request).', 'ct-custom' ); ?>
            </p>

            <div id="bs_apcu_cache_details" style="<?php echo '1' !== $bs_apcu_object_cache ? 'display:none;' : ''; ?>">
                <div class="ct-seo-field ct-seo-field--toggle ct-optimize-sub-toggle">
                    <label><?php esc_html_e( 'Enable APCu Production Mode', 'ct-custom' ); ?></label>
                    <label class="ct-seo-toggle">
                        <input type="checkbox" id="bs_optimize_apcu_enabled" class="ct-seo-toggle__input" <?php checked( '1', $bs_apcu_enabled ); ?>>
                        <span class="ct-seo-toggle__slider"></span>
                    </label>
                </div>
                <p class="ct-seo-field__hint">
                    <?php esc_html_e( 'ON = Production mode (OPcache stat=0, no timestamp validation, maximum performance). OFF = Development mode (stat=1, validates file changes).', 'ct-custom' ); ?>
                </p>
                <div class="ct-seo-field ct-optimize-apcu-stats" id="bs_apcu_stats">
                    <?php
                    if ( function_exists( 'apcu_cache_info' ) ) {
                        $bs_apcu_info = apcu_cache_info( true );
                        $bs_apcu_mem  = apcu_sma_info( true );
                        if ( is_array( $bs_apcu_info ) && is_array( $bs_apcu_mem ) ) {
                            $bs_apcu_hits   = isset( $bs_apcu_info['num_hits'] ) ? (int) $bs_apcu_info['num_hits'] : 0;
                            $bs_apcu_misses = isset( $bs_apcu_info['num_misses'] ) ? (int) $bs_apcu_info['num_misses'] : 0;
                            $bs_apcu_entries = isset( $bs_apcu_info['num_entries'] ) ? (int) $bs_apcu_info['num_entries'] : 0;
                            $bs_apcu_mem_used = isset( $bs_apcu_mem['seg_size'], $bs_apcu_mem['avail_mem'] )
                                ? (int) $bs_apcu_mem['seg_size'] - (int) $bs_apcu_mem['avail_mem']
                                : 0;
                            $bs_apcu_mem_total = isset( $bs_apcu_mem['seg_size'] ) ? (int) $bs_apcu_mem['seg_size'] : 0;
                            ?>
                            <p class="ct-seo-field__hint">
                                <strong><?php esc_html_e( 'APCu Stats:', 'ct-custom' ); ?></strong>
                                <?php
                                printf(
                                    /* translators: %1$d hits, %2$d misses, %3$d entries, %4$s used, %5$s total */
                                    esc_html__( 'Hits: %1$d | Misses: %2$d | Entries: %3$d | Memory: %4$s / %5$s', 'ct-custom' ),
                                    $bs_apcu_hits,
                                    $bs_apcu_misses,
                                    $bs_apcu_entries,
                                    size_format( $bs_apcu_mem_used ),
                                    size_format( $bs_apcu_mem_total )
                                );
                                ?>
                            </p>
                            <?php
                        }
                    }
                    ?>
                </div>
            </div>

            <div id="bs_apcu_disabled_notice" style="<?php echo '1' === $bs_apcu_object_cache ? 'display:none;' : ''; ?>">
                <p class="ct-seo-field__hint" style="color: #b45309;">
                    <?php esc_html_e( 'APCu object cache is disabled. WordPress is using the default in-memory cache.', 'ct-custom' ); ?>
                </p>
            </div>
        <?php else : ?>
            <p class="ct-seo-field__hint" style="color: #dc2626;">
                <?php esc_html_e( 'APCu extension is not available. Rebuild the Docker container to enable it.', 'ct-custom' ); ?>
            </p>
        <?php endif; ?>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'Static HTML Cache', 'ct-custom' ); ?></h3>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'Generates static .html files from your sitemap. Nginx serves these directly, bypassing PHP entirely.', 'ct-custom' ); ?></p>

        <div class="ct-seo-field ct-seo-field--toggle">
            <label><?php esc_html_e( 'Enable Static HTML Cache', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_static_cache_enabled" class="ct-seo-toggle__input" <?php checked( '1', $bs_static_cache_enabled ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
        </div>

        <div class="ct-seo-form__actions">
            <button type="button" id="bs_static_cache_generate" class="button"><?php esc_html_e( 'Generate Static Cache', 'ct-custom' ); ?></button>
            <button type="button" id="bs_static_cache_purge" class="button"><?php esc_html_e( 'Purge Static Cache', 'ct-custom' ); ?></button>
            <span class="ct-seo-form__status" id="bs_static_cache_status"></span>
        </div>

        <?php if ( ! empty( $bs_static_cache_meta['count'] ) && ! empty( $bs_static_cache_meta['timestamp'] ) ) : ?>
            <p class="ct-seo-field__hint">
                <?php
                printf(
                    /* translators: %1$d cached pages, %2$s date/time */
                    esc_html__( 'Cached pages: %1$d | Last generated: %2$s', 'ct-custom' ),
                    (int) $bs_static_cache_meta['count'],
                    esc_html( wp_date( 'Y-m-d H:i:s', (int) $bs_static_cache_meta['timestamp'] ) )
                );
                ?>
            </p>
        <?php endif; ?>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'Cache Prewarmer', 'ct-custom' ); ?></h3>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'Visit all published pages to build combined asset caches.', 'ct-custom' ); ?></p>
        <div class="ct-seo-form__actions">
            <button type="button" id="bs_optimization_prewarm" class="button"><?php esc_html_e( 'Prewarm Cache', 'ct-custom' ); ?></button>
            <span class="ct-seo-form__status" id="bs_optimization_prewarm_status"></span>
        </div>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'Image Auto-Conversion', 'ct-custom' ); ?></h3>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'Converts uploaded jpg/png/gif to WebP and AVIF, keeps the smallest file. Applies to all generated thumbnails.', 'ct-custom' ); ?></p>

        <div class="ct-seo-field ct-seo-field--toggle">
            <label><?php esc_html_e( 'Auto-convert uploads to best format', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_image_autoconvert_enabled" class="ct-seo-toggle__input" <?php checked( '1', $bs_image_autoconvert ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
        </div>

        <div class="ct-seo-field">
            <label for="bs_image_webp_quality"><?php esc_html_e( 'WebP Quality (1-100)', 'ct-custom' ); ?></label>
            <input type="number" id="bs_image_webp_quality" min="1" max="100" value="<?php echo esc_attr( $bs_image_webp_quality ); ?>" class="small-text">
        </div>

        <div class="ct-seo-field">
            <label for="bs_image_avif_quality"><?php esc_html_e( 'AVIF Quality (1-100)', 'ct-custom' ); ?></label>
            <input type="number" id="bs_image_avif_quality" min="1" max="100" value="<?php echo esc_attr( $bs_image_avif_quality ); ?>" class="small-text">
        </div>

        <?php if ( ! $bs_avif_available ) : ?>
            <p class="ct-seo-field__hint" style="color: #b45309;">
                <?php esc_html_e( 'AVIF support is not available in your PHP GD build. Only WebP conversion will be used.', 'ct-custom' ); ?>
            </p>
        <?php endif; ?>

        <hr class="ct-admin-divider">

        <h3><?php esc_html_e( 'Debug Monitor', 'ct-custom' ); ?></h3>
        <div class="ct-seo-field ct-seo-field--toggle">
            <label><?php esc_html_e( 'Show Debug Bar on Frontend', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_optimize_debug_monitor" class="ct-seo-toggle__input" <?php checked( '1', $bs_debug_monitor ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
        </div>
        <p class="ct-seo-field__hint"><?php esc_html_e( 'Displays DB query count, query log, cache hit/miss stats, and page load time in a fixed footer bar. Visible only to logged-in administrators.', 'ct-custom' ); ?></p>
    </form>
</div>
