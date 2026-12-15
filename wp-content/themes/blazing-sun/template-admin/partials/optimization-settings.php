<?php
/**
 * Optimization settings admin partial.
 *
 * @package BlazingSun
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
$bs_static_cache_meta    = get_option(
	'bs_static_cache_meta',
	array(
		'count'     => 0,
		'timestamp' => 0,
	)
);
if ( ! is_array( $bs_static_cache_meta ) ) {
	$bs_static_cache_meta = array(
		'count'     => 0,
		'timestamp' => 0,
	);
}
?>

<?php
$bs_cache_stats   = ( new \BlazingSun\Cache\Admin\CacheStatsService() )->snapshot();
$bs_cache_choices = ( new \BlazingSun\Cache\Admin\CacheStatsService() )->backend_choices();
$bs_cache_mode    = (string) ( $bs_cache_stats['mode'] ?? 'hybrid' );
$bs_cache_active  = (string) ( $bs_cache_stats['active_backend'] ?? 'unknown' );
$bs_cache_redis   = is_array( $bs_cache_stats['redis'] ?? null ) ? $bs_cache_stats['redis'] : array();
$bs_cache_mc      = is_array( $bs_cache_stats['memcached'] ?? null ) ? $bs_cache_stats['memcached'] : array();
$bs_cache_usable  = ( new \BlazingSun\Cache\Admin\CacheStatsService() )->usable_choices( $bs_cache_stats );
?>

<div class="bs-optimization-section"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_admin_save_optimization_settings_nonce' ) ); ?>"
	data-prewarm-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_admin_prewarm_cache_nonce' ) ); ?>"
	data-static-cache-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_admin_static_cache_nonce' ) ); ?>"
	data-cache-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_cache_admin_nonce' ) ); ?>"
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

	<!-- Radio inputs at wrapper level so the ~ combinator reaches the panels. -->
	<input type="radio" name="bs_opt_tab" id="bs_opt_tab_object_cache" class="bs-seo-tabs__radio" checked>
	<input type="radio" name="bs_opt_tab" id="bs_opt_tab_page_cache" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_opt_tab" id="bs_opt_tab_assets" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_opt_tab" id="bs_opt_tab_images" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_opt_tab" id="bs_opt_tab_cdn" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_opt_tab" id="bs_opt_tab_debug" class="bs-seo-tabs__radio">

	<div class="bs-seo-tabs">
		<label for="bs_opt_tab_object_cache" class="bs-seo-tabs__label"><?php esc_html_e( 'Object Cache', 'blazing-sun' ); ?></label>
		<label for="bs_opt_tab_page_cache" class="bs-seo-tabs__label"><?php esc_html_e( 'Page Cache', 'blazing-sun' ); ?></label>
		<label for="bs_opt_tab_assets" class="bs-seo-tabs__label"><?php esc_html_e( 'Assets', 'blazing-sun' ); ?></label>
		<label for="bs_opt_tab_images" class="bs-seo-tabs__label"><?php esc_html_e( 'Images', 'blazing-sun' ); ?></label>
		<label for="bs_opt_tab_cdn" class="bs-seo-tabs__label"><?php esc_html_e( 'CDN', 'blazing-sun' ); ?></label>
		<label for="bs_opt_tab_debug" class="bs-seo-tabs__label"><?php esc_html_e( 'Debug', 'blazing-sun' ); ?></label>
	</div>

	<!-- ═══ Tab: Object Cache ═══ -->
	<div class="bs-seo-panel bs-seo-panel--object-cache">
	<!-- ── Cache backend (APCu / Redis / Hybrid) ──────────────────── -->
	<section class="bs-cache-backend" data-bs-cache-panel>
		<h3><?php esc_html_e( 'Cache backend', 'blazing-sun' ); ?></h3>
		<p class="description">
			<?php esc_html_e( 'Hybrid is recommended: APCu (fastest) backed by Redis (shared across PHP-FPM workers). If the chosen backend is not installed or stops answering, the site keeps working with no persistent cache.', 'blazing-sun' ); ?>
		</p>
		<form id="bs_cache_backend_form" class="bs-seo-form">
			<div class="bs-seo-field">
				<?php foreach ( $bs_cache_choices as $bs_choice_value => $bs_choice_label ) : ?>
					<?php $bs_choice_usable = ! empty( $bs_cache_usable[ $bs_choice_value ] ); ?>
					<label class="bs-cache-backend__choice<?php echo $bs_choice_usable ? '' : ' bs-cache-backend__choice--unavailable'; ?>">
						<input type="radio" name="bs_cache_backend" value="<?php echo esc_attr( $bs_choice_value ); ?>" <?php checked( $bs_cache_mode, $bs_choice_value ); ?> <?php disabled( ! $bs_choice_usable && $bs_cache_mode !== $bs_choice_value ); ?>>
						<?php echo esc_html( $bs_choice_label ); ?>
						<?php if ( ! $bs_choice_usable ) : ?>
							<em><?php esc_html_e( '— not available on this server', 'blazing-sun' ); ?></em>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="bs-seo-form__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save backend', 'blazing-sun' ); ?></button>
				<button type="button" class="button" data-bs-cache-flush="all"><?php esc_html_e( 'Flush object cache', 'blazing-sun' ); ?></button>
			</div>
		</form>

		<!-- Live stats -->
		<div class="bs-cache-stats">
			<div class="bs-cache-stats-panel">
				<h4><?php esc_html_e( 'APCu (L1)', 'blazing-sun' ); ?></h4>
				<?php if ( ! empty( $bs_cache_stats['apcu']['available'] ) ) : ?>
					<dl class="bs-cache-stats__list">
						<dt><?php esc_html_e( 'Hits', 'blazing-sun' ); ?></dt><dd><?php echo (int) $bs_cache_stats['apcu']['hits']; ?></dd>
						<dt><?php esc_html_e( 'Misses', 'blazing-sun' ); ?></dt><dd><?php echo (int) $bs_cache_stats['apcu']['misses']; ?></dd>
						<dt><?php esc_html_e( 'Entries', 'blazing-sun' ); ?></dt><dd><?php echo (int) $bs_cache_stats['apcu']['entries']; ?></dd>
						<dt><?php esc_html_e( 'Memory', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( size_format( (int) ( $bs_cache_stats['apcu']['memory'] ?? 0 ) ) ); ?> / <?php echo esc_html( size_format( (int) ( $bs_cache_stats['apcu']['memory_max'] ?? 0 ) ) ); ?></dd>
					</dl>
				<?php else : ?>
					<em>
						<?php
						echo esc_html(
							$bs_apcu_available
								? __( 'APCu is switched off by the "Enable APCu Object Cache" setting below.', 'blazing-sun' )
								: __( 'APCu extension not loaded.', 'blazing-sun' )
						);
						?>
					</em>
				<?php endif; ?>
			</div>
			<div class="bs-cache-stats-panel">
				<h4><?php esc_html_e( 'Redis (L2)', 'blazing-sun' ); ?></h4>
				<?php if ( ! empty( $bs_cache_redis['available'] ) ) : ?>
					<dl class="bs-cache-stats__list">
						<dt><?php esc_html_e( 'Host', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( (string) ( $bs_cache_redis['host'] ?? '' ) ); ?>:<?php echo (int) ( $bs_cache_redis['port'] ?? 0 ); ?></dd>
						<dt><?php esc_html_e( 'Version', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( (string) ( $bs_cache_redis['version'] ?? '' ) ); ?></dd>
						<dt><?php esc_html_e( 'Keys', 'blazing-sun' ); ?></dt><dd><?php echo (int) ( $bs_cache_redis['keys'] ?? 0 ); ?></dd>
						<dt><?php esc_html_e( 'Memory used', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( size_format( (int) ( $bs_cache_redis['memory_used'] ?? 0 ) ) ); ?></dd>
						<dt><?php esc_html_e( 'Hits / Misses (server)', 'blazing-sun' ); ?></dt><dd><?php echo (int) ( $bs_cache_redis['server_hits'] ?? 0 ); ?> / <?php echo (int) ( $bs_cache_redis['server_misses'] ?? 0 ); ?></dd>
					</dl>
				<?php else : ?>
					<em><?php esc_html_e( 'Redis not reachable.', 'blazing-sun' ); ?></em>
					<p class="description"><?php esc_html_e( 'Check WORDPRESS_REDIS_HOST / _PORT in .env or set them in the form below.', 'blazing-sun' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="bs-cache-stats-panel">
				<h4><?php esc_html_e( 'Memcached', 'blazing-sun' ); ?></h4>
				<?php if ( ! empty( $bs_cache_mc['available'] ) ) : ?>
					<dl class="bs-cache-stats__list">
						<dt><?php esc_html_e( 'Host', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( (string) ( $bs_cache_mc['host'] ?? '' ) ); ?>:<?php echo (int) ( $bs_cache_mc['port'] ?? 0 ); ?></dd>
						<dt><?php esc_html_e( 'Version', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( (string) ( $bs_cache_mc['version'] ?? '' ) ); ?></dd>
						<dt><?php esc_html_e( 'Keys', 'blazing-sun' ); ?></dt><dd><?php echo (int) ( $bs_cache_mc['keys'] ?? 0 ); ?></dd>
						<dt><?php esc_html_e( 'Memory used', 'blazing-sun' ); ?></dt><dd><?php echo esc_html( size_format( (int) ( $bs_cache_mc['memory_used'] ?? 0 ) ) ); ?></dd>
						<dt><?php esc_html_e( 'Hits / Misses (server)', 'blazing-sun' ); ?></dt><dd><?php echo (int) ( $bs_cache_mc['server_hits'] ?? 0 ); ?> / <?php echo (int) ( $bs_cache_mc['server_misses'] ?? 0 ); ?></dd>
					</dl>
				<?php else : ?>
					<em>
						<?php
						echo esc_html(
							empty( $bs_cache_mc['extension'] )
								? __( 'Memcached PHP extension not loaded.', 'blazing-sun' )
								: __( 'Memcached server not reachable.', 'blazing-sun' )
						);
						?>
					</em>
				<?php endif; ?>
			</div>
			<div class="bs-cache-stats-panel">
				<h4><?php esc_html_e( 'Active backend', 'blazing-sun' ); ?></h4>
				<dl class="bs-cache-stats__list">
					<dt><?php esc_html_e( 'In use now', 'blazing-sun' ); ?></dt><dd><code><?php echo esc_html( $bs_cache_active ); ?></code></dd>
					<dt><?php esc_html_e( 'Hits / Misses (request)', 'blazing-sun' ); ?></dt><dd><?php echo (int) ( $bs_cache_stats['hits'] ?? 0 ); ?> / <?php echo (int) ( $bs_cache_stats['misses'] ?? 0 ); ?></dd>
				</dl>
			</div>
		</div>
	</section>
	<!-- ── /Cache backend ──────────────────────────────────────────── -->

	<div class="bs-seo-form">
		<h3><?php esc_html_e( 'APCu Object Cache', 'blazing-sun' ); ?></h3>
		<?php if ( $bs_apcu_available ) : ?>
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable APCu Object Cache', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_optimize_apcu_object_cache" class="bs-seo-toggle__input" <?php checked( '1', $bs_apcu_object_cache ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
			<p class="bs-seo-field__hint">
				<?php esc_html_e( 'ON = APCu shared memory cache active (persistent across requests). OFF = WordPress default in-memory cache only (per-request).', 'blazing-sun' ); ?>
			</p>

			<div id="bs_apcu_cache_details" style="<?php echo '1' !== $bs_apcu_object_cache ? 'display:none;' : ''; ?>">
				<div class="bs-seo-field bs-seo-field--toggle bs-optimize-sub-toggle">
					<label><?php esc_html_e( 'Enable APCu Production Mode', 'blazing-sun' ); ?></label>
					<label class="bs-seo-toggle">
						<input type="checkbox" id="bs_optimize_apcu_enabled" class="bs-seo-toggle__input" <?php checked( '1', $bs_apcu_enabled ); ?>>
						<span class="bs-seo-toggle__slider"></span>
					</label>
				</div>
				<p class="bs-seo-field__hint">
					<?php esc_html_e( 'ON = Production mode (OPcache stat=0, no timestamp validation, maximum performance). OFF = Development mode (stat=1, validates file changes).', 'blazing-sun' ); ?>
				</p>
				<div class="bs-seo-field bs-optimize-apcu-stats" id="bs_apcu_stats">
					<?php
					if ( function_exists( 'apcu_cache_info' ) ) {
						$bs_apcu_info = apcu_cache_info( true );
						$bs_apcu_mem  = apcu_sma_info( true );
						if ( is_array( $bs_apcu_info ) && is_array( $bs_apcu_mem ) ) {
							$bs_apcu_hits      = isset( $bs_apcu_info['num_hits'] ) ? (int) $bs_apcu_info['num_hits'] : 0;
							$bs_apcu_misses    = isset( $bs_apcu_info['num_misses'] ) ? (int) $bs_apcu_info['num_misses'] : 0;
							$bs_apcu_entries   = isset( $bs_apcu_info['num_entries'] ) ? (int) $bs_apcu_info['num_entries'] : 0;
							$bs_apcu_mem_used  = isset( $bs_apcu_mem['seg_size'], $bs_apcu_mem['avail_mem'] )
								? (int) $bs_apcu_mem['seg_size'] - (int) $bs_apcu_mem['avail_mem']
								: 0;
							$bs_apcu_mem_total = isset( $bs_apcu_mem['seg_size'] ) ? (int) $bs_apcu_mem['seg_size'] : 0;
							?>
							<p class="bs-seo-field__hint">
								<strong><?php esc_html_e( 'APCu Stats:', 'blazing-sun' ); ?></strong>
								<?php
								printf(
									/* translators: %1$d hits, %2$d misses, %3$d entries, %4$s used, %5$s total */
									esc_html__( 'Hits: %1$d | Misses: %2$d | Entries: %3$d | Memory: %4$s / %5$s', 'blazing-sun' ),
									(int) $bs_apcu_hits,
									(int) $bs_apcu_misses,
									(int) $bs_apcu_entries,
									esc_html( size_format( $bs_apcu_mem_used ) ),
									esc_html( size_format( $bs_apcu_mem_total ) )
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
				<p class="bs-seo-field__hint bs-seo-field__hint--warning">
					<?php esc_html_e( 'APCu is off. The object cache uses Redis only, or per-request memory when Redis is not reachable.', 'blazing-sun' ); ?>
				</p>
			</div>
		<?php else : ?>
			<p class="bs-seo-field__hint bs-seo-field__hint--error">
				<?php esc_html_e( 'APCu extension is not available. Rebuild the Docker container to enable it.', 'blazing-sun' ); ?>
			</p>
		<?php endif; ?>
	</div>
	</div>

	<!-- ═══ Tab: Page Cache ═══ -->
	<div class="bs-seo-panel bs-seo-panel--page-cache">
	<div class="bs-seo-form">
		<h3><?php esc_html_e( 'Static HTML Cache', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'Turns the public site into plain HTML files. Every page is saved the first time a visitor opens it ("Generate" saves all sitemap pages up front) and is then sent without starting WordPress. wp-admin, logged-in users, searches and form submissions always use WordPress. The files are cleared automatically when content, menus or theme settings change.', 'blazing-sun' ); ?></p>
		<?php if ( '1' === $bs_static_cache_enabled ) : ?>
			<?php $bs_static_status = \BlazingSun\Optimization\StaticCacheInstaller::status(); ?>
			<ul class="bs-static-status">
				<li class="<?php echo $bs_static_status['htaccess'] ? 'is-on' : 'is-off'; ?>">
					<?php
					echo esc_html(
						$bs_static_status['htaccess']
							? __( 'Apache / LiteSpeed rules installed in .htaccess: cached pages are sent without PHP.', 'blazing-sun' )
							: __( 'No .htaccess rules (the file is missing or not writable, or the server is nginx).', 'blazing-sun' )
					);
					?>
				</li>
				<li class="<?php echo $bs_static_status['drop_in'] && $bs_static_status['wp_cache'] ? 'is-on' : 'is-off'; ?>">
					<?php
					if ( ! $bs_static_status['drop_in'] ) {
						esc_html_e( 'PHP fallback not installed: wp-content/advanced-cache.php belongs to another plugin or wp-content is not writable.', 'blazing-sun' );
					} elseif ( ! $bs_static_status['wp_cache'] ) {
						esc_html_e( "PHP fallback installed but switched off: add define( 'WP_CACHE', true ); to wp-config.php.", 'blazing-sun' );
					} else {
						esc_html_e( 'PHP fallback installed: where the server rules do not apply, cached pages are sent before WordPress loads.', 'blazing-sun' );
					}
					?>
				</li>
			</ul>
		<?php endif; ?>

		<div class="bs-seo-field bs-seo-field--toggle">
			<label><?php esc_html_e( 'Enable Static HTML Cache', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_static_cache_enabled" class="bs-seo-toggle__input" <?php checked( '1', $bs_static_cache_enabled ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
		</div>

		<div class="bs-seo-form__actions">
			<button type="button" id="bs_static_cache_generate" class="button"><?php esc_html_e( 'Generate Static Cache', 'blazing-sun' ); ?></button>
			<button type="button" id="bs_static_cache_purge" class="button"><?php esc_html_e( 'Purge Static Cache', 'blazing-sun' ); ?></button>
			<span class="bs-seo-form__status" id="bs_static_cache_status"></span>
		</div>

		<?php if ( ! empty( $bs_static_cache_meta['count'] ) && ! empty( $bs_static_cache_meta['timestamp'] ) ) : ?>
			<p class="bs-seo-field__hint">
				<?php
				printf(
					/* translators: %1$d cached pages, %2$s date/time */
					esc_html__( 'Cached pages: %1$d | Last generated: %2$s', 'blazing-sun' ),
					(int) $bs_static_cache_meta['count'],
					esc_html( wp_date( 'Y-m-d H:i:s', (int) $bs_static_cache_meta['timestamp'] ) )
				);
				?>
			</p>
		<?php endif; ?>

		<hr class="bs-admin-divider">

		<h3><?php esc_html_e( 'Cache Prewarmer', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'Visit all published pages to build combined asset caches.', 'blazing-sun' ); ?></p>
		<div class="bs-seo-form__actions">
			<button type="button" id="bs_optimization_prewarm" class="button"><?php esc_html_e( 'Prewarm Cache', 'blazing-sun' ); ?></button>
			<span class="bs-seo-form__status" id="bs_optimization_prewarm_status"></span>
		</div>
	</div>
	</div>

	<!-- ═══ Tab: Assets ═══ -->
	<div class="bs-seo-panel bs-seo-panel--assets">
	<div class="bs-seo-form">
		<div class="bs-seo-field bs-seo-field--toggle">
			<label><?php esc_html_e( 'Combine JavaScript', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_optimize_combine_js" class="bs-seo-toggle__input" <?php checked( '1', $bs_combine_js ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
		</div>

		<div class="bs-seo-field bs-seo-field--toggle bs-optimize-sub-toggle">
			<label><?php esc_html_e( 'Inline JavaScript', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_optimize_inline_js" class="bs-seo-toggle__input" <?php checked( '1', $bs_inline_js ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
			<p class="bs-seo-field__hint"><?php esc_html_e( 'Render combined JS inline at the bottom of the page instead of as a file. Deferred.', 'blazing-sun' ); ?></p>
		</div>

		<div class="bs-seo-field bs-seo-field--toggle">
			<label><?php esc_html_e( 'Combine CSS', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_optimize_combine_css" class="bs-seo-toggle__input" <?php checked( '1', $bs_combine_css ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
		</div>

		<div class="bs-seo-field bs-seo-field--toggle bs-optimize-sub-toggle">
			<label><?php esc_html_e( 'Inline CSS', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_optimize_inline_css" class="bs-seo-toggle__input" <?php checked( '1', $bs_inline_css ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
			<p class="bs-seo-field__hint"><?php esc_html_e( 'Render combined CSS inline in the <head> with highest priority. Eliminates render-blocking stylesheet.', 'blazing-sun' ); ?></p>
		</div>

		<hr class="bs-admin-divider">

		<h3><?php esc_html_e( 'Exclude Scripts', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'Comma-separated registered script handles to exclude from combining.', 'blazing-sun' ); ?></p>
		<div class="bs-seo-field">
			<textarea id="bs_optimize_exclude_scripts" class="bs-seo-form__textarea bs-optimize-textarea" rows="3"
						placeholder="<?php esc_attr_e( 'jquery, wp-embed, wp-polyfill', 'blazing-sun' ); ?>"><?php echo esc_textarea( $bs_exclude_scripts ); ?></textarea>
		</div>

		<h3><?php esc_html_e( 'Exclude Styles', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'Comma-separated registered style handles to exclude from combining.', 'blazing-sun' ); ?></p>
		<div class="bs-seo-field">
			<textarea id="bs_optimize_exclude_styles" class="bs-seo-form__textarea bs-optimize-textarea" rows="3"
						placeholder="<?php esc_attr_e( 'dashicons, wp-block-library', 'blazing-sun' ); ?>"><?php echo esc_textarea( $bs_exclude_styles ); ?></textarea>
		</div>

		<hr class="bs-admin-divider">

		<h3><?php esc_html_e( 'Sequential Script Loading', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'For excluded scripts, set delay in seconds after DOMContentLoaded. Format: handle:seconds (one per line). Example: jquery-migrate:5', 'blazing-sun' ); ?></p>
		<div class="bs-seo-field">
			<textarea id="bs_optimize_sequential_scripts" class="bs-seo-form__textarea bs-optimize-textarea" rows="5"
						placeholder="<?php esc_attr_e( "jquery-migrate:5\nwp-embed:10", 'blazing-sun' ); ?>"><?php echo esc_textarea( $bs_sequential_text ); ?></textarea>
		</div>
	</div>
	</div>

	<!-- ═══ Tab: Images ═══ -->
	<div class="bs-seo-panel bs-seo-panel--images">
	<div class="bs-seo-form">
		<h3><?php esc_html_e( 'Image Auto-Conversion', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'Converts uploaded jpg/png/gif to WebP and AVIF, keeps the smallest file. Applies to all generated thumbnails.', 'blazing-sun' ); ?></p>

		<div class="bs-seo-field bs-seo-field--toggle">
			<label><?php esc_html_e( 'Auto-convert uploads to best format', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_image_autoconvert_enabled" class="bs-seo-toggle__input" <?php checked( '1', $bs_image_autoconvert ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
		</div>

		<div class="bs-seo-field">
			<label for="bs_image_webp_quality"><?php esc_html_e( 'WebP Quality (1-100)', 'blazing-sun' ); ?></label>
			<input type="number" id="bs_image_webp_quality" min="1" max="100" value="<?php echo esc_attr( $bs_image_webp_quality ); ?>" class="small-text">
		</div>

		<div class="bs-seo-field">
			<label for="bs_image_avif_quality"><?php esc_html_e( 'AVIF Quality (1-100)', 'blazing-sun' ); ?></label>
			<input type="number" id="bs_image_avif_quality" min="1" max="100" value="<?php echo esc_attr( $bs_image_avif_quality ); ?>" class="small-text">
		</div>

		<?php if ( ! $bs_avif_available ) : ?>
			<p class="bs-seo-field__hint bs-seo-field__hint--warning">
				<?php esc_html_e( 'AVIF support is not available in your PHP GD build. Only WebP conversion will be used.', 'blazing-sun' ); ?>
			</p>
		<?php endif; ?>
	</div>
	</div>

	<!-- ═══ Tab: CDN (independent of the cache settings) ═══ -->
	<div class="bs-seo-panel bs-seo-panel--cdn">
		<?php require __DIR__ . '/optimization-cdn.php'; ?>
	</div>

	<!-- ═══ Tab: Debug ═══ -->
	<div class="bs-seo-panel bs-seo-panel--debug">
	<div class="bs-seo-form">
		<h3><?php esc_html_e( 'Debug Monitor', 'blazing-sun' ); ?></h3>
		<div class="bs-seo-field bs-seo-field--toggle">
			<label><?php esc_html_e( 'Show Debug Bar on Frontend', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_optimize_debug_monitor" class="bs-seo-toggle__input" <?php checked( '1', $bs_debug_monitor ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
		</div>
		<p class="bs-seo-field__hint"><?php esc_html_e( 'Displays DB query count, query log, cache hit/miss stats, and page load time in a fixed footer bar. Visible only to logged-in administrators.', 'blazing-sun' ); ?></p>
	</div>
	</div>

	<!-- One save button for the settings on every tab. -->
	<div class="bs-seo-form__actions">
		<button type="button" id="bs_optimization_save" class="button button-primary"><?php esc_html_e( 'Save Optimization Settings', 'blazing-sun' ); ?></button>
		<span class="bs-seo-form__status" id="bs_optimization_status"></span>
	</div>
</div>
