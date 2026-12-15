<?php
/**
 * GDPR admin partial: categories with their sub-options, popup, law
 * settings, consent log and data requests. One form posting to
 * admin-post.php; assets/admin-gdpr adds and removes the rows.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\Admin\GdprAdminController;
use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr            = GdprSettings::get();
$bs_gdpr_categories = GdprSettings::categories();
$bs_gdpr_can_script = current_user_can( 'unfiltered_html' );
$bs_gdpr_log        = ( new ConsentLog() )->recent( 50 );
$bs_gdpr_policy_url = get_privacy_policy_url();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which tab to show after saving.
$bs_gdpr_tab  = isset( $_GET['bs_tab'] ) ? sanitize_key( wp_unslash( $_GET['bs_tab'] ) ) : '';
$bs_gdpr_tab  = in_array( $bs_gdpr_tab, GdprAdminController::TABS, true ) ? $bs_gdpr_tab : GdprAdminController::TABS[0];
$bs_gdpr_tabs = array(
	'categories' => __( 'Categories & cookies', 'blazing-sun' ),
	'banner'     => __( 'Popup', 'blazing-sun' ),
	'compliance' => __( 'Law & blocking', 'blazing-sun' ),
	'log'        => __( 'Consent log', 'blazing-sun' ),
	'requests'   => __( 'Data requests', 'blazing-sun' ),
);

/** One text field of a sub-option. */
$bs_gdpr_field = static function ( string $name, string $field, string $label, string $value, string $placeholder = '' ): void {
	$id = 'bs_gdpr_' . md5( $name . $field );
	echo '<div class="bs-seo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	echo '<input type="text" class="bs-seo-form__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $field . ']' ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '"></div>';
};

/** One editable sub-option (cookie or script) of a category. */
$bs_gdpr_service_row = static function ( string $category_key, string $service_key, array $service ) use ( $bs_gdpr_field, $bs_gdpr_can_script ): void {
	$name = 'bs_gdpr[categories][' . $category_key . '][services][' . $service_key . ']';
	?>
	<details class="bs-gdpr-svc" data-bs-gdpr-row <?php echo array() === $service ? 'open' : ''; ?>>
		<summary><?php echo esc_html( (string) ( $service['name'] ?? __( 'New cookie or script', 'blazing-sun' ) ) ); ?></summary>
		<div class="bs-gdpr-svc__body">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( (string) ( $service['id'] ?? '' ) ); ?>">
			<?php
			$bs_gdpr_field( $name, 'name', __( 'Name (shown to visitors)', 'blazing-sun' ), (string) ( $service['name'] ?? '' ), __( 'e.g. Google Analytics', 'blazing-sun' ) );
			$bs_gdpr_field( $name, 'provider', __( 'Provider', 'blazing-sun' ), (string) ( $service['provider'] ?? '' ), __( 'e.g. Google Ireland Ltd', 'blazing-sun' ) );
			$bs_gdpr_field( $name, 'description', __( 'Purpose (shown to visitors)', 'blazing-sun' ), (string) ( $service['description'] ?? '' ) );
			$bs_gdpr_field( $name, 'duration', __( 'Kept for', 'blazing-sun' ), (string) ( $service['duration'] ?? '' ), __( 'e.g. 2 years', 'blazing-sun' ) );
			$bs_gdpr_field( $name, 'cookies', __( 'Cookie names (removed when consent is withdrawn)', 'blazing-sun' ), (string) ( $service['cookies'] ?? '' ), '_ga,_ga_*' );
			$bs_gdpr_field( $name, 'block', __( 'Hold back scripts and iframes whose address contains', 'blazing-sun' ), (string) ( $service['block'] ?? '' ), 'googletagmanager.com,youtube.com' );
			?>
			<div class="bs-seo-field bs-gdpr-svc__wide">
				<label for="<?php echo esc_attr( 'bs_gdpr_' . md5( $name . 'script' ) ); ?>"><?php esc_html_e( 'Script to load after the visitor allows it (HTML)', 'blazing-sun' ); ?></label>
				<textarea class="bs-seo-form__textarea code" rows="3" id="<?php echo esc_attr( 'bs_gdpr_' . md5( $name . 'script' ) ); ?>" name="<?php echo esc_attr( $name ); ?>[script]" <?php disabled( ! $bs_gdpr_can_script ); ?>><?php echo esc_textarea( (string) ( $service['script'] ?? '' ) ); ?></textarea>
			</div>
			<p class="bs-gdpr-svc__wide"><button type="button" class="button" data-bs-gdpr-remove><?php esc_html_e( 'Remove this cookie or script', 'blazing-sun' ); ?></button></p>
		</div>
	</details>
	<?php
};

/** One category card with its sub-options. */
$bs_gdpr_category_card = static function ( string $key, string $id, array $category ) use ( $bs_gdpr_service_row ): void {
	$name = 'bs_gdpr[categories][' . $key . ']';
	?>
	<article class="bs-gdpr-cat" data-bs-gdpr-row data-bs-gdpr-key="<?php echo esc_attr( $key ); ?>">
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $id ); ?>">
		<div class="bs-gdpr-cat__head">
			<div class="bs-seo-field">
				<label for="<?php echo esc_attr( 'bs_gdpr_cat_' . $key ); ?>"><?php esc_html_e( 'Category name', 'blazing-sun' ); ?></label>
				<input type="text" class="bs-seo-form__input" id="<?php echo esc_attr( 'bs_gdpr_cat_' . $key ); ?>" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( (string) ( $category['label'] ?? '' ) ); ?>">
			</div>
			<?php if ( 'necessary' === $id ) : ?>
				<span class="bs-gdpr-cat__note"><?php esc_html_e( 'Always on — visitors cannot switch it off', 'blazing-sun' ); ?></span>
			<?php else : ?>
				<button type="button" class="button" data-bs-gdpr-remove><?php esc_html_e( 'Remove category', 'blazing-sun' ); ?></button>
			<?php endif; ?>
		</div>
		<div class="bs-seo-field">
			<label for="<?php echo esc_attr( 'bs_gdpr_cat_d_' . $key ); ?>"><?php esc_html_e( 'Description (shown when the visitor clicks the question mark)', 'blazing-sun' ); ?></label>
			<textarea class="bs-seo-form__textarea" rows="2" id="<?php echo esc_attr( 'bs_gdpr_cat_d_' . $key ); ?>" name="<?php echo esc_attr( $name ); ?>[description]"><?php echo esc_textarea( (string) ( $category['description'] ?? '' ) ); ?></textarea>
		</div>

		<h3><?php esc_html_e( 'Sub-options: cookies and scripts in this category', 'blazing-sun' ); ?></h3>
		<ul class="bs-gdpr-builtin">
			<?php foreach ( (array) ( $category['services'] ?? array() ) as $bs_gdpr_service ) : ?>
				<?php if ( str_starts_with( $bs_gdpr_service['id'], 'bs_' ) ) : ?>
					<li><strong><?php echo esc_html( $bs_gdpr_service['name'] ); ?></strong> — <?php echo esc_html( $bs_gdpr_service['description'] ); ?> <?php esc_html_e( '(set by the theme, listed automatically)', 'blazing-sun' ); ?></li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
		<div data-bs-gdpr-list="service">
			<?php
			foreach ( (array) ( $category['services'] ?? array() ) as $bs_gdpr_i => $bs_gdpr_service ) {
				if ( ! str_starts_with( $bs_gdpr_service['id'], 'bs_' ) ) {
					$bs_gdpr_service_row( $key, (string) $bs_gdpr_i, $bs_gdpr_service );
				}
			}
			?>
		</div>
		<button type="button" class="button" data-bs-gdpr-add="service"><?php esc_html_e( '+ Add cookie or script', 'blazing-sun' ); ?></button>
	</article>
	<?php
};

/** One on / off switch. */
$bs_gdpr_toggle = static function ( string $field, string $label, bool $on, string $hint ): void {
	?>
	<div class="bs-seo-field bs-seo-field--toggle">
		<label for="<?php echo esc_attr( 'bs_gdpr_' . $field ); ?>"><?php echo esc_html( $label ); ?></label>
		<label class="bs-seo-toggle">
			<input type="checkbox" class="bs-seo-toggle__input" id="<?php echo esc_attr( 'bs_gdpr_' . $field ); ?>" name="bs_gdpr[<?php echo esc_attr( $field ); ?>]" value="1" <?php checked( $on ); ?>>
			<span class="bs-seo-toggle__slider"></span>
		</label>
	</div>
	<p class="description"><?php echo esc_html( $hint ); ?></p>
	<?php
};

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by the redirect after saving.
if ( isset( $_GET['bs_saved'] ) ) {
	echo '<div class="bs-admin-notice bs-admin-notice--success" role="status">' . esc_html__( 'GDPR settings saved.', 'blazing-sun' ) . '</div>';
}
?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-admin-section bs-gdpr">
	<input type="hidden" name="action" value="<?php echo esc_attr( GdprAdminController::ACTION ); ?>">
	<?php wp_nonce_field( GdprAdminController::ACTION ); ?>

	<?php foreach ( $bs_gdpr_tabs as $bs_gdpr_tab_id => $bs_gdpr_tab_label ) : ?>
		<input type="radio" name="bs_gdpr_tab" value="<?php echo esc_attr( $bs_gdpr_tab_id ); ?>" id="bs_gdpr_tab_<?php echo esc_attr( $bs_gdpr_tab_id ); ?>" class="bs-seo-tabs__radio" <?php checked( $bs_gdpr_tab, $bs_gdpr_tab_id ); ?>>
	<?php endforeach; ?>

	<div class="bs-seo-tabs">
		<?php foreach ( $bs_gdpr_tabs as $bs_gdpr_tab_id => $bs_gdpr_tab_label ) : ?>
			<label for="bs_gdpr_tab_<?php echo esc_attr( $bs_gdpr_tab_id ); ?>" class="bs-seo-tabs__label"><?php echo esc_html( $bs_gdpr_tab_label ); ?></label>
		<?php endforeach; ?>
	</div>

	<div class="bs-seo-panel bs-seo-panel--categories">
		<h2><?php esc_html_e( 'Categories & cookies', 'blazing-sun' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Each category is one switch in the visitor\'s cookie popup. Its sub-options are the cookies and scripts that belong to it: they appear when the visitor clicks the question mark, each with its own switch. Clear a name to remove it.', 'blazing-sun' ); ?>
			<?php if ( ! $bs_gdpr_can_script ) : ?>
				<strong><?php esc_html_e( 'Your account may not save scripts (unfiltered HTML); existing scripts are kept unchanged.', 'blazing-sun' ); ?></strong>
			<?php endif; ?>
		</p>

		<div data-bs-gdpr-list="category">
			<?php
			foreach ( $bs_gdpr_categories as $bs_gdpr_id => $bs_gdpr_category ) {
				$bs_gdpr_category_card( (string) $bs_gdpr_id, (string) $bs_gdpr_id, $bs_gdpr_category );
			}
			?>
		</div>
		<button type="button" class="button" data-bs-gdpr-add="category"><?php esc_html_e( '+ Add category', 'blazing-sun' ); ?></button>
	</div>

	<div class="bs-seo-panel bs-seo-panel--banner">
		<h2><?php esc_html_e( 'Popup', 'blazing-sun' ); ?></h2>
		<div class="bs-seo-field">
			<label for="bs_gdpr_banner_text"><?php esc_html_e( 'Banner text', 'blazing-sun' ); ?></label>
			<textarea id="bs_gdpr_banner_text" name="bs_gdpr[banner_text]" rows="3" class="bs-seo-form__textarea"><?php echo esc_textarea( $bs_gdpr['banner_text'] ); ?></textarea>
			<p class="bs-seo-field__hint"><?php esc_html_e( 'Leave empty to use the default text, which follows the site language.', 'blazing-sun' ); ?></p>
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_position"><?php esc_html_e( 'Position', 'blazing-sun' ); ?></label>
			<select id="bs_gdpr_position" name="bs_gdpr[position]" class="bs-seo-form__select">
				<option value="bottom" <?php selected( $bs_gdpr['position'], 'bottom' ); ?>><?php esc_html_e( 'Bar at the bottom', 'blazing-sun' ); ?></option>
				<option value="center" <?php selected( $bs_gdpr['position'], 'center' ); ?>><?php esc_html_e( 'Box in the middle', 'blazing-sun' ); ?></option>
				<option value="corner" <?php selected( $bs_gdpr['position'], 'corner' ); ?>><?php esc_html_e( 'Box in the bottom-left corner', 'blazing-sun' ); ?></option>
			</select>
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_cookie_days"><?php esc_html_e( 'Ask again after (days)', 'blazing-sun' ); ?></label>
			<input type="number" id="bs_gdpr_cookie_days" name="bs_gdpr[cookie_days]" min="1" max="395" class="bs-seo-form__input bs-seo-form__input--small" value="<?php echo esc_attr( (string) $bs_gdpr['cookie_days'] ); ?>">
			<p class="bs-seo-field__hint"><?php esc_html_e( 'How long a visitor\'s choice is remembered. 180 days is a safe value in every EU country.', 'blazing-sun' ); ?></p>
		</div>
		<div class="bs-seo-field">
			<label><?php esc_html_e( 'Privacy policy link', 'blazing-sun' ); ?></label>
			<?php if ( $bs_gdpr_policy_url ) : ?>
				<?php esc_html_e( 'The popup and the forms link to your privacy policy page.', 'blazing-sun' ); ?>
			<?php else : ?>
				<strong><?php esc_html_e( 'No privacy policy page is set, so the popup cannot link to it.', 'blazing-sun' ); ?></strong>
			<?php endif; ?>
			<a href="<?php echo esc_url( admin_url( 'options-privacy.php' ) ); ?>"><?php esc_html_e( 'Choose the page', 'blazing-sun' ); ?></a>
		</div>
	</div>

	<div class="bs-seo-panel bs-seo-panel--compliance">
		<h2><?php esc_html_e( 'Law & blocking', 'blazing-sun' ); ?></h2>

		<h3><?php esc_html_e( 'Which rule applies to your visitors', 'blazing-sun' ); ?></h3>
		<label class="bs-gdpr-choice">
			<input type="radio" name="bs_gdpr[mode]" value="optin" <?php checked( $bs_gdpr['mode'], 'optin' ); ?>>
			<span>
				<?php esc_html_e( 'Ask first (opt-in)', 'blazing-sun' ); ?>
				<small><?php esc_html_e( 'Nothing except the Necessary category runs until the visitor accepts. Required by GDPR (EU), UK GDPR, Swiss FADP, Brazil LGPD. The strictest choice, valid everywhere.', 'blazing-sun' ); ?></small>
			</span>
		</label>
		<label class="bs-gdpr-choice">
			<input type="radio" name="bs_gdpr[mode]" value="optout" <?php checked( $bs_gdpr['mode'], 'optout' ); ?>>
			<span>
				<?php esc_html_e( 'Allow until refused (opt-out)', 'blazing-sun' ); ?>
				<small><?php esc_html_e( 'Everything runs until the visitor clicks "Do not sell or share my personal information". Only for sites whose visitors are covered by US state laws (CCPA / CPRA and similar). Not valid in the EU.', 'blazing-sun' ); ?></small>
			</span>
		</label>

		<?php
		$bs_gdpr_toggle( 'respect_gpc', __( 'Honour Global Privacy Control', 'blazing-sun' ), $bs_gdpr['respect_gpc'], __( 'A browser that sends the "do not sell or share" signal is treated as a refusal in opt-out mode. Required in California.', 'blazing-sun' ) );
		$bs_gdpr_toggle( 'block_external', __( 'Hold back everything from other domains', 'blazing-sun' ), $bs_gdpr['block_external'], __( 'Every script and iframe that does not come from this site waits for the visitor\'s consent, even when it is not listed as a sub-option. To let a trusted address through (for example your CDN), add it as a sub-option of the Necessary category.', 'blazing-sun' ) );
		$bs_gdpr_toggle( 'consent_mode', __( 'Google Consent Mode v2', 'blazing-sun' ), $bs_gdpr['consent_mode'], __( 'Tells Google tags (Analytics, Ads, Tag Manager) what the visitor allowed: Marketing controls the advertising signals, Statistics the analytics signal, Preferences the functionality signals.', 'blazing-sun' ) );
		?>

		<h3><?php esc_html_e( 'Proof of consent', 'blazing-sun' ); ?></h3>
		<div class="bs-seo-field">
			<label for="bs_gdpr_retention"><?php esc_html_e( 'Keep consent records (months)', 'blazing-sun' ); ?></label>
			<input type="number" id="bs_gdpr_retention" name="bs_gdpr[retention_months]" min="1" max="120" class="bs-seo-form__input bs-seo-form__input--small" value="<?php echo esc_attr( (string) $bs_gdpr['retention_months'] ); ?>">
		</div>
		<label class="bs-gdpr-choice">
			<input type="checkbox" name="bs_gdpr[reset_consents]" value="1">
			<span>
				<?php esc_html_e( 'Ask every visitor again', 'blazing-sun' ); ?>
				<small>
					<?php
					/* translators: %d: consent version number */
					echo esc_html( sprintf( __( 'Tick this and save after you add a category, cookie or script: earlier choices no longer cover it. Current consent version: %d.', 'blazing-sun' ), $bs_gdpr['version'] ) );
					?>
				</small>
			</span>
		</label>
	</div>

	<div class="bs-seo-panel bs-seo-panel--log">
		<h2><?php esc_html_e( 'Consent log', 'blazing-sun' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Every choice a visitor saves is recorded here as proof of consent. The latest 50 are shown.', 'blazing-sun' ); ?>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . GdprAdminController::EXPORT_ACTION ), GdprAdminController::EXPORT_ACTION ) ); ?>"><?php esc_html_e( 'Download as CSV', 'blazing-sun' ); ?></a>
		</p>
		<div class="bs-gdpr-log">
			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Date (UTC)', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Consent ID', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Allowed', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Version', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'IP (shortened)', 'blazing-sun' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( array() === $bs_gdpr_log ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No consent recorded yet.', 'blazing-sun' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $bs_gdpr_log as $bs_gdpr_entry ) : ?>
						<tr>
							<td><?php echo esc_html( $bs_gdpr_entry['created_at'] ); ?></td>
							<td><code><?php echo esc_html( $bs_gdpr_entry['consent_id'] ); ?></code></td>
							<td><?php echo esc_html( (int) $bs_gdpr_entry['user_id'] > 0 ? '#' . (int) $bs_gdpr_entry['user_id'] : '—' ); ?></td>
							<td><?php echo esc_html( '' === $bs_gdpr_entry['choices'] ? __( 'Necessary only', 'blazing-sun' ) : $bs_gdpr_entry['choices'] ); ?></td>
							<td><?php echo esc_html( $bs_gdpr_entry['version'] ); ?></td>
							<td><?php echo esc_html( $bs_gdpr_entry['ip'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<div class="bs-seo-panel bs-seo-panel--requests">
		<h2><?php esc_html_e( 'Data requests', 'blazing-sun' ); ?></h2>
		<ul class="bs-gdpr-list">
			<li><?php esc_html_e( 'Registered users see, download and delete their own data on the profile page (Privacy tab).', 'blazing-sun' ); ?></li>
			<li>
				<?php esc_html_e( 'For people without an account, use the tools that are part of WordPress itself. This theme adds its own data (contact messages, profile photo, consent records) to them:', 'blazing-sun' ); ?>
				<a href="<?php echo esc_url( admin_url( 'export-personal-data.php' ) ); ?>"><?php esc_html_e( 'Export Personal Data', 'blazing-sun' ); ?></a>,
				<a href="<?php echo esc_url( admin_url( 'erase-personal-data.php' ) ); ?>"><?php esc_html_e( 'Erase Personal Data', 'blazing-sun' ); ?></a>
			</li>
			<li>
				<?php esc_html_e( 'Put this shortcode on your cookie policy page to list every category with its cookies, provider, purpose and duration:', 'blazing-sun' ); ?>
				<code>[bs_cookie_declaration]</code>
			</li>
			<li>
				<?php esc_html_e( 'A script in your own templates can be held back the same way:', 'blazing-sun' ); ?>
				<code>&lt;script type="text/plain" data-bs-consent="statistics"&gt;…&lt;/script&gt;</code>
			</li>
		</ul>
	</div>

	<div class="bs-seo-form__actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save GDPR settings', 'blazing-sun' ); ?></button>
	</div>

	<template id="bs_gdpr_tpl_category"><?php $bs_gdpr_category_card( '__c__', '', array() ); ?></template>
	<template id="bs_gdpr_tpl_service"><?php $bs_gdpr_service_row( '__c__', '__s__', array() ); ?></template>
</form>
