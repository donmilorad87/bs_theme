<?php
/**
 * Search settings admin partial.
 *
 * Provides reindex button and page exclusion list.
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_search_engine = \BlazingSun\Search\EngineSettings::load()->public_view();
$bs_search_saved  = __( 'Saved — leave empty to keep it', 'blazing-sun' );
?>

<div class="bs-admin-section bs-search-section"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_search_nonce' ) ); ?>"
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

	<h2><?php esc_html_e( 'Search Engine', 'blazing-sun' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'MySQL works on every hosting and needs nothing else. Elasticsearch needs its own server (a VPS); it understands word forms, Serbian Latin and Cyrillic, and typos better. The MySQL index is always kept up to date, so when Elasticsearch does not answer, search uses MySQL automatically.', 'blazing-sun' ); ?>
	</p>

	<form class="bs-seo-form bs-search-engine" data-bs-search-engine>
		<div class="bs-seo-field">
			<label for="bs_search_engine"><?php esc_html_e( 'Engine', 'blazing-sun' ); ?></label>
			<select id="bs_search_engine" class="bs-seo-field__select" data-bs-engine-field="engine">
				<option value="mysql" <?php selected( $bs_search_engine['engine'], 'mysql' ); ?>><?php esc_html_e( 'MySQL (default)', 'blazing-sun' ); ?></option>
				<option value="elasticsearch" <?php selected( $bs_search_engine['engine'], 'elasticsearch' ); ?>><?php esc_html_e( 'Elasticsearch', 'blazing-sun' ); ?></option>
			</select>
		</div>

		<div class="bs-search-engine__es" data-bs-engine-es <?php echo 'elasticsearch' === $bs_search_engine['engine'] ? '' : 'hidden'; ?>>
			<div class="bs-seo-field">
				<label for="bs_search_es_url"><?php esc_html_e( 'Elasticsearch URL', 'blazing-sun' ); ?></label>
				<input type="url" id="bs_search_es_url" class="bs-seo-form__input" data-bs-engine-field="url" value="<?php echo esc_attr( $bs_search_engine['url'] ); ?>" placeholder="http://elasticsearch:9200">
			</div>
			<div class="bs-seo-field">
				<label for="bs_search_es_username"><?php esc_html_e( 'Username (optional)', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_search_es_username" class="bs-seo-form__input" autocomplete="off" data-bs-engine-field="username" value="<?php echo esc_attr( $bs_search_engine['username'] ); ?>">
			</div>
			<div class="bs-seo-field">
				<label for="bs_search_es_password"><?php esc_html_e( 'Password (optional)', 'blazing-sun' ); ?></label>
				<input type="password" id="bs_search_es_password" class="bs-seo-form__input" autocomplete="new-password" data-bs-engine-field="password" value=""
					placeholder="<?php echo esc_attr( $bs_search_engine['has_password'] ? $bs_search_saved : '' ); ?>">
			</div>
			<div class="bs-seo-field">
				<label for="bs_search_es_api_key"><?php esc_html_e( 'API key (optional, instead of username and password)', 'blazing-sun' ); ?></label>
				<input type="password" id="bs_search_es_api_key" class="bs-seo-form__input" autocomplete="new-password" data-bs-engine-field="api_key" value=""
					placeholder="<?php echo esc_attr( $bs_search_engine['has_api_key'] ? $bs_search_saved : '' ); ?>">
			</div>
			<div class="bs-seo-field">
				<label for="bs_search_es_index"><?php esc_html_e( 'Index name', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_search_es_index" class="bs-seo-form__input" data-bs-engine-field="index_name" value="<?php echo esc_attr( $bs_search_engine['index_name'] ); ?>">
				<p class="bs-seo-field__hint"><?php esc_html_e( 'Built from this site\'s address, so two sites on one Elasticsearch server never share an index. Change it only if you know why.', 'blazing-sun' ); ?></p>
			</div>
			<?php if ( $bs_search_engine['has_password'] || $bs_search_engine['has_api_key'] ) : ?>
				<div class="bs-seo-field">
					<label class="bs-search-engine__check">
						<input type="checkbox" data-bs-engine-field="clear_credentials" value="1">
						<?php esc_html_e( 'Remove the saved username, password and API key', 'blazing-sun' ); ?>
					</label>
				</div>
			<?php endif; ?>
		</div>

		<div class="bs-seo-form__actions">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'blazing-sun' ); ?></button>
			<button type="button" class="button" data-bs-engine-test <?php echo 'elasticsearch' === $bs_search_engine['engine'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Test connection', 'blazing-sun' ); ?></button>
		</div>
		<p class="bs-search-engine__status" data-bs-engine-status role="status" aria-live="polite"></p>
	</form>

	<hr class="bs-admin-divider">

	<h2><?php esc_html_e( 'Search Index', 'blazing-sun' ); ?></h2>

	<p class="description">
		<?php esc_html_e( 'Build or rebuild the search index to enable fuzzy search on your site. Pages and posts are automatically indexed when created or updated.', 'blazing-sun' ); ?>
	</p>

	<div class="bs-search-actions">
		<button type="button" id="bs_search_reindex" class="bs-btn bs-btn--primary">
			<?php esc_html_e( 'Reindex All', 'blazing-sun' ); ?>
		</button>
		<span id="bs_search_status" class="bs-search-status"></span>
	</div>

	<hr class="bs-admin-divider">

	<h3><?php esc_html_e( 'Indexed Pages', 'blazing-sun' ); ?></h3>
	<p class="description">
		<?php esc_html_e( 'Uncheck pages to exclude them from search results. All pages are included by default.', 'blazing-sun' ); ?>
	</p>

	<div class="bs-search-filter">
		<input type="text" id="bs_search_filter" class="bs-search-filter__input"
				placeholder="<?php esc_attr_e( 'Filter pages...', 'blazing-sun' ); ?>">
	</div>

	<div id="bs_search_pages_list" class="bs-search-pages">
		<p class="bs-search-loading"><?php esc_html_e( 'Loading...', 'blazing-sun' ); ?></p>
	</div>
</div>
