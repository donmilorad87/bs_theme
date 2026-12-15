<?php
/**
 * SEO admin partial.
 *
 * Ten CSS-only sub-tabs:
 * A) Global Settings
 * B) Social Defaults
 * C) Social Icons
 * D) Contact Point
 * E) Sitemap
 * F) LLMs.txt
 * G) Robots.txt
 * H) Redirects
 * I) Hreflang
 * J) Breadcrumbs
 * K) Dashboard
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="bs-admin-section bs-seo-section"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_seo_nonce' ) ); ?>"
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

	<!-- Radio inputs at wrapper level so ~ combinator reaches panels -->
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_global" class="bs-seo-tabs__radio" checked>
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_social" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_social_icons" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_contact_point" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_sitemap" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_llms" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_robots_txt" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_redirects" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_hreflang" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_breadcrumbs" class="bs-seo-tabs__radio">
	<input type="radio" name="bs_seo_tab" id="bs_seo_tab_dashboard" class="bs-seo-tabs__radio">

	<!-- Sub-tab navigation labels -->
	<div class="bs-seo-tabs">
		<label for="bs_seo_tab_global" class="bs-seo-tabs__label"><?php esc_html_e( 'Global Settings', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_social" class="bs-seo-tabs__label"><?php esc_html_e( 'Social Defaults', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_social_icons" class="bs-seo-tabs__label"><?php esc_html_e( 'Social Icons', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_contact_point" class="bs-seo-tabs__label"><?php esc_html_e( 'Contact Point', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_sitemap" class="bs-seo-tabs__label"><?php esc_html_e( 'Sitemap', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_llms" class="bs-seo-tabs__label"><?php esc_html_e( 'LLMs.txt', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_robots_txt" class="bs-seo-tabs__label"><?php esc_html_e( 'Robots.txt', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_redirects" class="bs-seo-tabs__label"><?php esc_html_e( 'Redirects', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_hreflang" class="bs-seo-tabs__label"><?php esc_html_e( 'Hreflang', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_breadcrumbs" class="bs-seo-tabs__label"><?php esc_html_e( 'Breadcrumbs', 'blazing-sun' ); ?></label>
		<label for="bs_seo_tab_dashboard" class="bs-seo-tabs__label"><?php esc_html_e( 'Dashboard', 'blazing-sun' ); ?></label>
	</div>

	<!-- ═══ Sub-Tab A: Global Settings ═══ -->
	<div class="bs-seo-panel bs-seo-panel--global">
		<h3><?php esc_html_e( 'Title Template', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_global_form" class="bs-seo-form">
			<div class="bs-seo-field">
				<label for="bs_seo_title_template"><?php esc_html_e( 'Title Template', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_title_template" class="bs-seo-form__input" value=""
						placeholder="%%title%% %%sep%% %%sitename%%">
				<div class="bs-seo-field__placeholders">
					<button type="button" class="bs-seo-placeholder-btn" data-placeholder="%%title%%">%%title%%</button>
					<button type="button" class="bs-seo-placeholder-btn" data-placeholder="%%sitename%%">%%sitename%%</button>
					<button type="button" class="bs-seo-placeholder-btn" data-placeholder="%%sep%%">%%sep%%</button>
				</div>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_separator"><?php esc_html_e( 'Title Separator', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_separator" class="bs-seo-form__input bs-seo-form__input--small" value="" maxlength="5"
						placeholder="|">
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_default_description"><?php esc_html_e( 'Default Meta Description', 'blazing-sun' ); ?></label>
				<textarea id="bs_seo_default_description" class="bs-seo-form__textarea" rows="3"
							placeholder="<?php esc_attr_e( 'A brief description of your site...', 'blazing-sun' ); ?>"></textarea>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_default_keywords"><?php esc_html_e( 'Default Keywords', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_default_keywords" class="bs-seo-form__input" value=""
						placeholder="<?php esc_attr_e( 'keyword1, keyword2, keyword3', 'blazing-sun' ); ?>">
			</div>

			<hr class="bs-admin-divider">

			<h3><?php esc_html_e( 'Knowledge Graph', 'blazing-sun' ); ?></h3>

			<div class="bs-seo-field">
				<label for="bs_seo_kg_type"><?php esc_html_e( 'Type', 'blazing-sun' ); ?></label>
				<select id="bs_seo_kg_type" class="bs-seo-form__select">
					<option value="Organization"><?php esc_html_e( 'Organization', 'blazing-sun' ); ?></option>
					<option value="Person"><?php esc_html_e( 'Person', 'blazing-sun' ); ?></option>
				</select>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_kg_name"><?php esc_html_e( 'Organization / Person Name', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_kg_name" class="bs-seo-form__input" value=""
						placeholder="<?php esc_attr_e( 'Your Company Name', 'blazing-sun' ); ?>">
			</div>

			<div class="bs-seo-field">
				<label><?php esc_html_e( 'Logo', 'blazing-sun' ); ?></label>
				<div class="bs-seo-media-picker">
					<input type="hidden" id="bs_seo_kg_logo" value="">
					<img id="bs_seo_kg_logo_preview" src="" alt="" class="bs-seo-media-picker__preview" style="display:none;">
					<button type="button" id="bs_seo_kg_logo_btn" class="button"><?php esc_html_e( 'Choose Logo', 'blazing-sun' ); ?></button>
					<button type="button" id="bs_seo_kg_logo_remove" class="button bs-seo-media-picker__remove" style="display:none;">&times;</button>
				</div>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_kg_url"><?php esc_html_e( 'URL', 'blazing-sun' ); ?></label>
				<input type="url" id="bs_seo_kg_url" class="bs-seo-form__input" value=""
						placeholder="https://example.com">
			</div>

			<!-- Organization-specific fields -->
			<div id="bs_seo_org_fields" class="bs-seo-kg-fields">
				<hr class="bs-admin-divider">
				<h3><?php esc_html_e( 'Organization Details', 'blazing-sun' ); ?></h3>

				<div class="bs-seo-field">
					<label for="bs_seo_org_legal_name"><?php esc_html_e( 'Legal Name', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_org_legal_name" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'Your Company Inc.', 'blazing-sun' ); ?>">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_org_founding_date"><?php esc_html_e( 'Founding Date', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_org_founding_date" class="bs-seo-form__input bs-seo-form__input--small" value=""
							placeholder="<?php esc_attr_e( 'YYYY-MM-DD', 'blazing-sun' ); ?>" maxlength="10">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_org_slogan"><?php esc_html_e( 'Slogan', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_org_slogan" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'Your company tagline', 'blazing-sun' ); ?>">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_org_tax_id"><?php esc_html_e( 'Tax ID / VAT ID', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_org_tax_id" class="bs-seo-form__input bs-seo-form__input--small" value=""
							placeholder="<?php esc_attr_e( 'e.g. US12-3456789', 'blazing-sun' ); ?>" maxlength="50">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_org_area_served"><?php esc_html_e( 'Area Served', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_org_area_served" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'e.g. United States, Europe', 'blazing-sun' ); ?>">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_org_number_of_employees"><?php esc_html_e( 'Number of Employees', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_org_number_of_employees" class="bs-seo-form__input bs-seo-form__input--small" value=""
							placeholder="<?php esc_attr_e( 'e.g. 50, 100-500', 'blazing-sun' ); ?>" maxlength="20">
				</div>
			</div>

			<!-- Person-specific fields -->
			<div id="bs_seo_person_fields" class="bs-seo-kg-fields" style="display:none;">
				<hr class="bs-admin-divider">
				<h3><?php esc_html_e( 'Person Details', 'blazing-sun' ); ?></h3>

				<div class="bs-seo-field">
					<label for="bs_seo_person_job_title"><?php esc_html_e( 'Job Title', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_person_job_title" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'e.g. Software Engineer', 'blazing-sun' ); ?>">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_person_works_for"><?php esc_html_e( 'Works For', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_person_works_for" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'Organization name', 'blazing-sun' ); ?>">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_person_birth_date"><?php esc_html_e( 'Birth Date', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_person_birth_date" class="bs-seo-form__input bs-seo-form__input--small" value=""
							placeholder="<?php esc_attr_e( 'YYYY-MM-DD', 'blazing-sun' ); ?>" maxlength="10">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_person_gender"><?php esc_html_e( 'Gender', 'blazing-sun' ); ?></label>
					<select id="bs_seo_person_gender" class="bs-seo-form__select">
						<option value=""><?php esc_html_e( '-- Not specified --', 'blazing-sun' ); ?></option>
						<option value="Male"><?php esc_html_e( 'Male', 'blazing-sun' ); ?></option>
						<option value="Female"><?php esc_html_e( 'Female', 'blazing-sun' ); ?></option>
					</select>
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_person_nationality"><?php esc_html_e( 'Nationality', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_person_nationality" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'e.g. Serbian', 'blazing-sun' ); ?>">
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_person_knows_about"><?php esc_html_e( 'Knows About', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_person_knows_about" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'Web Development, SEO, Marketing', 'blazing-sun' ); ?>">
					<p class="bs-seo-field__hint"><?php esc_html_e( 'Comma-separated topics.', 'blazing-sun' ); ?></p>
				</div>

				<div class="bs-seo-field">
					<label for="bs_seo_person_alumni_of"><?php esc_html_e( 'Alumni Of', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_person_alumni_of" class="bs-seo-form__input" value=""
							placeholder="<?php esc_attr_e( 'University name', 'blazing-sun' ); ?>">
				</div>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_seo_global_save" class="button button-primary"><?php esc_html_e( 'Save Global Settings', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_seo_global_status"></span>
			</div>
		</form>
	</div>

	<!-- ═══ Sub-Tab B: Social Defaults ═══ -->
	<div class="bs-seo-panel bs-seo-panel--social">
		<h3><?php esc_html_e( 'Open Graph Defaults', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_social_form" class="bs-seo-form">
			<div class="bs-seo-field">
				<label><?php esc_html_e( 'Default OG Image', 'blazing-sun' ); ?></label>
				<div class="bs-seo-media-picker">
					<input type="hidden" id="bs_seo_og_image" value="">
					<img id="bs_seo_og_image_preview" src="" alt="" class="bs-seo-media-picker__preview bs-seo-media-picker__preview--og" style="display:none;">
					<button type="button" id="bs_seo_og_image_btn" class="button"><?php esc_html_e( 'Choose Image', 'blazing-sun' ); ?></button>
					<button type="button" id="bs_seo_og_image_remove" class="button bs-seo-media-picker__remove" style="display:none;">&times;</button>
				</div>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_og_sitename"><?php esc_html_e( 'OG Site Name', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_og_sitename" class="bs-seo-form__input" value=""
						placeholder="<?php esc_attr_e( 'My Website', 'blazing-sun' ); ?>">
			</div>

			<p class="bs-seo-field__hint">
				<?php esc_html_e( 'Open Graph is used by Facebook, LinkedIn, Slack, Discord, WhatsApp, and Telegram.', 'blazing-sun' ); ?>
			</p>

			<hr class="bs-admin-divider">

			<h3><?php esc_html_e( 'Facebook', 'blazing-sun' ); ?></h3>

			<div class="bs-seo-field">
				<label for="bs_seo_facebook_app_id"><?php esc_html_e( 'Facebook App ID', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_facebook_app_id" class="bs-seo-form__input bs-seo-form__input--small" value=""
						placeholder="<?php esc_attr_e( '1234567890', 'blazing-sun' ); ?>" maxlength="50">
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_facebook_admins"><?php esc_html_e( 'Facebook Admin IDs', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_facebook_admins" class="bs-seo-form__input" value=""
						placeholder="<?php esc_attr_e( '123456789, 987654321', 'blazing-sun' ); ?>" maxlength="200">
				<p class="bs-seo-field__hint">
					<?php esc_html_e( 'Comma or space separated. Optional.', 'blazing-sun' ); ?>
				</p>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_facebook_page"><?php esc_html_e( 'Facebook Page URL (Publisher)', 'blazing-sun' ); ?></label>
				<input type="url" id="bs_seo_facebook_page" class="bs-seo-form__input" value=""
						placeholder="https://www.facebook.com/yourpage" maxlength="500">
				<p class="bs-seo-field__hint">
					<?php esc_html_e( 'Used for article:publisher on posts.', 'blazing-sun' ); ?>
				</p>
			</div>

			<h3><?php esc_html_e( 'Twitter / X', 'blazing-sun' ); ?></h3>

			<div class="bs-seo-field">
				<label for="bs_seo_twitter_username"><?php esc_html_e( 'Twitter @Username', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_twitter_username" class="bs-seo-form__input bs-seo-form__input--small" value=""
						placeholder="@yourhandle" maxlength="50">
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_twitter_card_type"><?php esc_html_e( 'Default Card Type', 'blazing-sun' ); ?></label>
				<select id="bs_seo_twitter_card_type" class="bs-seo-form__select">
					<option value="summary"><?php esc_html_e( 'Summary', 'blazing-sun' ); ?></option>
					<option value="summary_large_image"><?php esc_html_e( 'Summary with Large Image', 'blazing-sun' ); ?></option>
				</select>
			</div>

			<hr class="bs-admin-divider">

			<h3><?php esc_html_e( 'Other', 'blazing-sun' ); ?></h3>

			<div class="bs-seo-field">
				<label for="bs_seo_pinterest_verify"><?php esc_html_e( 'Pinterest Verification Code', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_pinterest_verify" class="bs-seo-form__input bs-seo-form__input--small" value=""
						placeholder="<?php esc_attr_e( 'Verification code', 'blazing-sun' ); ?>" maxlength="100">
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_social_profiles"><?php esc_html_e( 'Social Profile URLs', 'blazing-sun' ); ?></label>
				<textarea id="bs_seo_social_profiles" class="bs-seo-form__textarea" rows="4"
							placeholder="<?php esc_attr_e( "https://facebook.com/yourpage\nhttps://twitter.com/yourhandle\nhttps://linkedin.com/company/yourcompany", 'blazing-sun' ); ?>"></textarea>
				<p class="bs-seo-field__hint"><?php esc_html_e( 'One URL per line. Used in Schema.org sameAs property.', 'blazing-sun' ); ?></p>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_seo_social_save" class="button button-primary"><?php esc_html_e( 'Save Social Settings', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_seo_social_status"></span>
			</div>
		</form>
	</div>

	<?php
	$bs_social_networks_raw = get_option( 'bs_social_networks', '[]' );
	$bs_social_networks     = json_decode( stripslashes( $bs_social_networks_raw ), true );
	if ( ! is_array( $bs_social_networks ) ) {
		$bs_social_networks = array();
	}

	$bs_social_icons_enabled = get_option( 'bs_social_icons_enabled', 'on' );
	$bs_social_share_enabled = get_theme_mod( 'bs_social_share_enabled', true );

	$bs_contact_point_raw = get_option( 'bs_contact_point', '' );
	$bs_contact_point     = json_decode( stripslashes( $bs_contact_point_raw ), true );
	if ( ! is_array( $bs_contact_point ) ) {
		$bs_contact_point = array();
	}
	$bs_cp_address = isset( $bs_contact_point['address'] ) && is_array( $bs_contact_point['address'] )
		? $bs_contact_point['address'] : array();
	$bs_cp_type    = isset( $bs_contact_point['contact_type'] ) ? $bs_contact_point['contact_type'] : 'customer service';

	$bs_contact_type_choices = array(
		'customer service'    => __( 'Customer Service', 'blazing-sun' ),
		'technical support'   => __( 'Technical Support', 'blazing-sun' ),
		'billing support'     => __( 'Billing Support', 'blazing-sun' ),
		'sales'               => __( 'Sales', 'blazing-sun' ),
		'reservations'        => __( 'Reservations', 'blazing-sun' ),
		'credit card support' => __( 'Credit Card Support', 'blazing-sun' ),
		'emergency'           => __( 'Emergency', 'blazing-sun' ),
		'baggage tracking'    => __( 'Baggage Tracking', 'blazing-sun' ),
		'roadside assistance' => __( 'Roadside Assistance', 'blazing-sun' ),
		'package tracking'    => __( 'Package Tracking', 'blazing-sun' ),
	);
	?>

	<!-- ═══ Sub-Tab C: Social Icons ═══ -->
	<div class="bs-seo-panel bs-seo-panel--bs-si">
		<h3><?php esc_html_e( 'Social Icons', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_social_icons_form" class="bs-seo-form"
				data-networks="<?php echo esc_attr( wp_json_encode( $bs_social_networks ) ); ?>">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Social Icons', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_social_icons_enabled" class="bs-seo-toggle__input"
						<?php checked( 'off' !== $bs_social_icons_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>

			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Share with Friend', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_social_share_enabled" class="bs-seo-toggle__input"
						<?php checked( $bs_social_share_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>

			<div class="bs-seo-field">
				<label><?php esc_html_e( 'Social Networks', 'blazing-sun' ); ?></label>
				<p class="bs-seo-field__hint"><?php esc_html_e( 'Add, edit, or remove social icons. Icon background styling lives in the Customizer.', 'blazing-sun' ); ?></p>
				<ul class="bs-admin-social-list" id="bs_social_icons_list"></ul>
				<p class="bs-admin-no-items" id="bs_social_icons_empty" style="display:none;"><?php esc_html_e( 'No social networks added yet.', 'blazing-sun' ); ?></p>
			</div>

			<div class="bs-admin-form bs-admin-social-form" id="bs_social_icons_editor">
				<div class="bs-admin-field">
					<label for="bs_social_icon_name"><?php esc_html_e( 'Name', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_social_icon_name" maxlength="100" placeholder="<?php esc_attr_e( 'e.g. Facebook', 'blazing-sun' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_social_icon_link"><?php esc_html_e( 'URL', 'blazing-sun' ); ?></label>
					<input type="url" id="bs_social_icon_link" maxlength="500" placeholder="https://">
				</div>
				<div class="bs-admin-field">
					<label><?php esc_html_e( 'Icon', 'blazing-sun' ); ?></label>
					<div class="bs-admin-image-preview">
						<div id="bs_social_icon_preview"><span class="bs-admin-no-image"><?php esc_html_e( 'No icon selected.', 'blazing-sun' ); ?></span></div>
						<button type="button" class="button" id="bs_social_icon_select"><?php esc_html_e( 'Select Icon', 'blazing-sun' ); ?></button>
						<button type="button" class="button" id="bs_social_icon_remove" style="display:none;"><?php esc_html_e( 'Remove', 'blazing-sun' ); ?></button>
					</div>
					<input type="hidden" id="bs_social_icon_media_id" value="0">
					<input type="hidden" id="bs_social_icon_media_url" value="">
				</div>
				<div class="bs-admin-form-actions">
					<button type="button" id="bs_social_icon_add" class="button button-primary"><?php esc_html_e( 'Add Network', 'blazing-sun' ); ?></button>
					<button type="button" id="bs_social_icon_cancel" class="button" style="display:none;"><?php esc_html_e( 'Cancel', 'blazing-sun' ); ?></button>
				</div>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_social_icons_save" class="button button-primary"><?php esc_html_e( 'Save Social Icons', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_social_icons_status"></span>
			</div>
		</form>
	</div>

	<!-- ═══ Sub-Tab D: Contact Point ═══ -->
	<div class="bs-seo-panel bs-seo-panel--contact-point">
		<h3><?php esc_html_e( 'Contact Point', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_contact_point_form" class="bs-seo-form">
			<div class="bs-admin-form">
				<div class="bs-admin-field">
					<label for="bs_cp_company"><?php esc_html_e( 'Company', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_company" maxlength="200" value="<?php echo esc_attr( $bs_contact_point['company'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_telephone"><?php esc_html_e( 'Telephone', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_telephone" maxlength="50" value="<?php echo esc_attr( $bs_contact_point['telephone'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_fax"><?php esc_html_e( 'Fax', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_fax" maxlength="50" value="<?php echo esc_attr( $bs_contact_point['fax_number'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_email"><?php esc_html_e( 'Email', 'blazing-sun' ); ?></label>
					<input type="email" id="bs_cp_email" maxlength="254" value="<?php echo esc_attr( $bs_contact_point['email'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_contact_type"><?php esc_html_e( 'Contact Type', 'blazing-sun' ); ?></label>
					<select id="bs_cp_contact_type">
						<?php foreach ( $bs_contact_type_choices as $bs_type_value => $bs_type_label ) : ?>
							<option value="<?php echo esc_attr( $bs_type_value ); ?>" <?php selected( $bs_cp_type, $bs_type_value ); ?>>
								<?php echo esc_html( $bs_type_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_area_served"><?php esc_html_e( 'Area Served', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_area_served" maxlength="200" value="<?php echo esc_attr( $bs_contact_point['area_served'] ?? '' ); ?>"
							placeholder="<?php esc_attr_e( 'e.g. US, Europe', 'blazing-sun' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_available_language"><?php esc_html_e( 'Available Languages', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_available_language" maxlength="200" value="<?php echo esc_attr( $bs_contact_point['available_language'] ?? '' ); ?>"
							placeholder="<?php esc_attr_e( 'English, Serbian, German', 'blazing-sun' ); ?>">
					<p class="bs-seo-field__hint"><?php esc_html_e( 'Comma-separated languages.', 'blazing-sun' ); ?></p>
				</div>
				<div class="bs-admin-field">
					<label><?php esc_html_e( 'Contact Options', 'blazing-sun' ); ?></label>
					<?php
					$bs_cp_contact_options = isset( $bs_contact_point['contact_option'] ) ? $bs_contact_point['contact_option'] : '';
					$bs_cp_opt_arr         = array_map( 'trim', explode( ',', $bs_cp_contact_options ) );
					?>
					<label class="bs-seo-toggle bs-seo-toggle--inline">
						<input type="checkbox" id="bs_cp_option_toll_free" class="bs-seo-toggle__input"
							<?php checked( in_array( 'TollFree', $bs_cp_opt_arr, true ) ); ?>>
						<span class="bs-seo-toggle__slider"></span>
						<?php esc_html_e( 'Toll Free', 'blazing-sun' ); ?>
					</label>
					<label class="bs-seo-toggle bs-seo-toggle--inline">
						<input type="checkbox" id="bs_cp_option_hearing" class="bs-seo-toggle__input"
							<?php checked( in_array( 'HearingImpairedSupported', $bs_cp_opt_arr, true ) ); ?>>
						<span class="bs-seo-toggle__slider"></span>
						<?php esc_html_e( 'Hearing Impaired Supported', 'blazing-sun' ); ?>
					</label>
				</div>

				<hr class="bs-admin-divider">

				<div class="bs-admin-field">
					<label for="bs_cp_street_number"><?php esc_html_e( 'Street Number', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_street_number" maxlength="20" value="<?php echo esc_attr( $bs_cp_address['street_number'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_street_address"><?php esc_html_e( 'Street Address', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_street_address" maxlength="200" value="<?php echo esc_attr( $bs_cp_address['street_address'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_city"><?php esc_html_e( 'City', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_city" maxlength="100" value="<?php echo esc_attr( $bs_cp_address['city'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_state"><?php esc_html_e( 'State', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_state" maxlength="100" value="<?php echo esc_attr( $bs_cp_address['state'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_postal_code"><?php esc_html_e( 'Postal Code', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_postal_code" maxlength="20" value="<?php echo esc_attr( $bs_cp_address['postal_code'] ?? '' ); ?>">
				</div>
				<div class="bs-admin-field">
					<label for="bs_cp_country"><?php esc_html_e( 'Country', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_cp_country" maxlength="100" value="<?php echo esc_attr( $bs_cp_address['country'] ?? '' ); ?>">
				</div>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_seo_contact_point_save" class="button button-primary"><?php esc_html_e( 'Save Contact Point', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_seo_contact_point_status"></span>
			</div>
		</form>
	</div>

	<!-- ═══ Sub-Tab E: Sitemap ═══ -->
	<div class="bs-seo-panel bs-seo-panel--sitemap">

		<!-- Inner sub-tab radios (CSS-only, scoped inside sitemap panel) -->
		<input type="radio" name="bs_sitemap_subtab" id="bs_sitemap_subtab_general" class="bs-sitemap-subtab__radio" checked>
		<input type="radio" name="bs_sitemap_subtab" id="bs_sitemap_subtab_index" class="bs-sitemap-subtab__radio">

		<!-- Inner sub-tab nav -->
		<div class="bs-sitemap-subtabs">
			<label for="bs_sitemap_subtab_general" class="bs-sitemap-subtabs__label"><?php esc_html_e( 'General', 'blazing-sun' ); ?></label>
			<label for="bs_sitemap_subtab_index" class="bs-sitemap-subtabs__label"><?php esc_html_e( 'Sitemap Index', 'blazing-sun' ); ?></label>
		</div>

		<!-- ─── General sub-panel ─── -->
		<div class="bs-sitemap-subpanel bs-sitemap-subpanel--general">
			<h3><?php esc_html_e( 'XML Sitemap', 'blazing-sun' ); ?></h3>

			<form id="bs_seo_sitemap_form" class="bs-seo-form">
				<div class="bs-seo-field bs-seo-field--toggle">
					<label><?php esc_html_e( 'Enable XML Sitemap', 'blazing-sun' ); ?></label>
					<label class="bs-seo-toggle">
						<input type="checkbox" id="bs_seo_sitemap_enabled" class="bs-seo-toggle__input" checked>
						<span class="bs-seo-toggle__slider"></span>
					</label>
				</div>

				<section class="bs-sitemap-types">
					<h4><?php esc_html_e( 'Include in Sitemap', 'blazing-sun' ); ?></h4>
					<div id="bs_sitemap_type_toggles" class="bs-sitemap-types__grid">
						<!-- Populated by JS -->
					</div>
				</section>

				<div class="bs-seo-form__actions">
					<button type="button" id="bs_seo_sitemap_regenerate" class="button">
						<span class="bs-sitemap-regen__icon" aria-hidden="true">&#8635;</span>
						<?php esc_html_e( 'Regenerate Sitemap', 'blazing-sun' ); ?>
					</button>
					<span class="bs-seo-form__status" id="bs_seo_sitemap_status"></span>
				</div>
			</form>
		</div>

		<!-- ─── Sitemap Index sub-panel ─── -->
		<div class="bs-sitemap-subpanel bs-sitemap-subpanel--index">
			<p class="bs-seo-field__hint"><?php esc_html_e( 'Expand a language to browse post types. Expand a post type to see individual pages. Drag rows to reorder — order is saved automatically.', 'blazing-sun' ); ?></p>
			<div id="bs_sitemap_tree_root" aria-live="polite">
				<!-- Populated by JS -->
			</div>
		</div>

	</div>

	<!-- ═══ Sub-Tab F: LLMs.txt ═══ -->
	<div class="bs-seo-panel bs-seo-panel--llms">
		<h3><?php esc_html_e( 'LLMs.txt', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_llms_form" class="bs-seo-form">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable LLMs.txt', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_seo_llms_enabled" class="bs-seo-toggle__input" checked>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_llms_content"><?php esc_html_e( 'Content', 'blazing-sun' ); ?></label>
				<textarea id="bs_seo_llms_content" class="bs-seo-form__textarea bs-seo-form__textarea--llms" rows="20"
							placeholder="<?php esc_attr_e( 'Click "Generate" to scan your site and build LLMs.txt content.', 'blazing-sun' ); ?>"></textarea>
				<p class="bs-seo-field__hint"><?php esc_html_e( 'Click Generate to scan all pages and posts. You can then edit the content before saving.', 'blazing-sun' ); ?></p>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_seo_llms_generate" class="button"><?php esc_html_e( 'Generate', 'blazing-sun' ); ?></button>
				<button type="button" id="bs_seo_llms_save" class="button button-primary"><?php esc_html_e( 'Save', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_seo_llms_status"></span>
			</div>
		</form>
	</div>

	<!-- ═══ Sub-Tab G: Robots.txt ═══ -->
	<div class="bs-seo-panel bs-seo-panel--robots-txt">
		<h3><?php esc_html_e( 'Robots.txt', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_robots_txt_form" class="bs-seo-form">
			<div class="bs-seo-field">
				<label for="bs_seo_robots_txt_content"><?php esc_html_e( 'Robots.txt Content', 'blazing-sun' ); ?></label>
				<textarea id="bs_seo_robots_txt_content" class="bs-seo-form__textarea" rows="14"
							placeholder="User-agent: *&#10;Allow: /"></textarea>
				<p class="bs-seo-field__hint"><?php esc_html_e( 'Edit the robots.txt content served at /robots.txt. Click "Load Default" to restore the default template.', 'blazing-sun' ); ?></p>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_seo_robots_txt_default" class="button"><?php esc_html_e( 'Load Default', 'blazing-sun' ); ?></button>
				<button type="button" id="bs_seo_robots_txt_save" class="button button-primary"><?php esc_html_e( 'Save', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_seo_robots_txt_status"></span>
			</div>
		</form>
	</div>

	<!-- ═══ Sub-Tab H: Redirects ═══ -->
	<div class="bs-seo-panel bs-seo-panel--redirects">
		<h3><?php esc_html_e( 'Redirects', 'blazing-sun' ); ?></h3>

		<div class="bs-seo-redirects">
			<div class="bs-seo-redirects__add">
				<div class="bs-seo-redirects__add-row">
					<div class="bs-seo-redirects__add-field">
						<label for="bs_seo_redirect_from"><?php esc_html_e( 'From URL', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_seo_redirect_from" class="bs-seo-form__input" placeholder="/old-page/">
					</div>
					<div class="bs-seo-redirects__add-field">
						<label for="bs_seo_redirect_to"><?php esc_html_e( 'To URL', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_seo_redirect_to" class="bs-seo-form__input" placeholder="/new-page/">
					</div>
					<div class="bs-seo-redirects__add-field bs-seo-redirects__add-field--type">
						<label for="bs_seo_redirect_type"><?php esc_html_e( 'Type', 'blazing-sun' ); ?></label>
						<select id="bs_seo_redirect_type" class="bs-seo-form__select">
							<option value="301">301</option>
							<option value="302">302</option>
						</select>
					</div>
					<div class="bs-seo-redirects__add-field bs-seo-redirects__add-field--btn">
						<button type="button" id="bs_seo_redirect_add" class="button button-primary"><?php esc_html_e( 'Add Redirect', 'blazing-sun' ); ?></button>
					</div>
				</div>
			</div>

			<table class="bs-seo-redirects__table" id="bs_seo_redirects_table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'From', 'blazing-sun' ); ?></th>
						<th><?php esc_html_e( 'To', 'blazing-sun' ); ?></th>
						<th><?php esc_html_e( 'Type', 'blazing-sun' ); ?></th>
						<th><?php esc_html_e( 'Hits', 'blazing-sun' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'blazing-sun' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr class="bs-seo-redirects__loading">
						<td colspan="5"><?php esc_html_e( 'Loading redirects...', 'blazing-sun' ); ?></td>
					</tr>
				</tbody>
			</table>

			<div class="bs-seo-redirects__bulk">
				<button type="button" id="bs_seo_redirects_export" class="button"><?php esc_html_e( 'Export', 'blazing-sun' ); ?></button>
				<button type="button" id="bs_seo_redirects_import" class="button"><?php esc_html_e( 'Import', 'blazing-sun' ); ?></button>
				<input type="file" id="bs_seo_redirects_import_file" accept=".json,.csv" style="display:none;">
			</div>
		</div>
	</div>

	<!-- ═══ Sub-Tab H: Hreflang ═══ -->
	<div class="bs-seo-panel bs-seo-panel--hreflang">
		<h3><?php esc_html_e( 'Hreflang Table', 'blazing-sun' ); ?></h3>
		<p class="bs-seo-field__hint">
			<?php esc_html_e( 'Align pages and posts across languages. Items on the same row are treated as hreflang alternatives.', 'blazing-sun' ); ?>
		</p>

		<div id="bs_seo_hreflang_table" class="bs-seo-hreflang">
			<p class="bs-seo-hreflang__loading"><?php esc_html_e( 'Loading hreflang table…', 'blazing-sun' ); ?></p>
		</div>

		<div class="bs-seo-form__actions">
			<button type="button" id="bs_seo_hreflang_save" class="button button-primary">
				<?php esc_html_e( 'Save Hreflang Table', 'blazing-sun' ); ?>
			</button>
			<span class="bs-seo-form__status" id="bs_seo_hreflang_status"></span>
		</div>

		<div class="bs-seo-hreflang-modal" id="bs_seo_hreflang_modal" aria-hidden="true" style="display:none;">
			<div class="bs-seo-hreflang-modal__backdrop" data-hreflang-modal-close></div>
			<div class="bs-seo-hreflang-modal__panel" role="dialog" aria-modal="true" aria-labelledby="bs_seo_hreflang_modal_title">
				<h4 id="bs_seo_hreflang_modal_title"><?php esc_html_e( 'Edit Hreflang', 'blazing-sun' ); ?></h4>
				<p class="bs-seo-hreflang-modal__meta" id="bs_seo_hreflang_modal_meta"></p>

				<label for="bs_seo_hreflang_modal_lang"><?php esc_html_e( 'Hreflang', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_hreflang_modal_lang" class="bs-seo-form__input bs-seo-form__input--small" placeholder="en">

				<label for="bs_seo_hreflang_modal_url"><?php esc_html_e( 'Href URL', 'blazing-sun' ); ?></label>
				<input type="url" id="bs_seo_hreflang_modal_url" class="bs-seo-form__input" placeholder="https://example.com/page">

				<div class="bs-seo-hreflang-picker">
					<label for="bs_seo_hreflang_picker_search"><?php esc_html_e( 'Pick Page/Post ID', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_seo_hreflang_picker_search" class="bs-seo-form__input" placeholder="<?php esc_attr_e( 'Search pages/posts...', 'blazing-sun' ); ?>">
					<select id="bs_seo_hreflang_picker_select" class="bs-seo-form__select" size="6"></select>
					<div class="bs-seo-form__actions">
						<button type="button" class="button button-primary" id="bs_seo_hreflang_picker_apply">
							<?php esc_html_e( 'Pick ID', 'blazing-sun' ); ?>
						</button>
						<button type="button" class="button" id="bs_seo_hreflang_picker_unlink">
							<?php esc_html_e( 'Remove ID Link', 'blazing-sun' ); ?>
						</button>
					</div>
					<p class="bs-seo-hreflang-modal__meta" id="bs_seo_hreflang_picker_info"></p>
				</div>

				<div class="bs-seo-form__actions">
					<button type="button" class="button button-primary" id="bs_seo_hreflang_modal_save">
						<?php esc_html_e( 'Save', 'blazing-sun' ); ?>
					</button>
					<button type="button" class="button" id="bs_seo_hreflang_modal_cancel">
						<?php esc_html_e( 'Cancel', 'blazing-sun' ); ?>
					</button>
					<button type="button" class="button" id="bs_seo_hreflang_modal_clear">
						<?php esc_html_e( 'Clear Override', 'blazing-sun' ); ?>
					</button>
				</div>
			</div>
		</div>
	</div>

	<!-- ═══ Sub-Tab I: Breadcrumbs ═══ -->
	<div class="bs-seo-panel bs-seo-panel--bs-bc">
		<h3><?php esc_html_e( 'Breadcrumbs', 'blazing-sun' ); ?></h3>

		<form id="bs_seo_breadcrumbs_form" class="bs-seo-form">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Breadcrumbs', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_seo_breadcrumbs_enabled" class="bs-seo-toggle__input">
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_breadcrumbs_separator"><?php esc_html_e( 'Separator', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_breadcrumbs_separator" class="bs-seo-form__input bs-seo-form__input--small" value="" maxlength="10"
						placeholder="/">
			</div>

			<div class="bs-seo-field">
				<label for="bs_seo_breadcrumbs_home_label"><?php esc_html_e( 'Home Label', 'blazing-sun' ); ?></label>
				<input type="text" id="bs_seo_breadcrumbs_home_label" class="bs-seo-form__input bs-seo-form__input--small" value=""
						placeholder="Home" maxlength="50">
			</div>

			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Show on Pages', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_seo_breadcrumbs_pages" class="bs-seo-toggle__input" checked>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>

			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Show on Posts', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_seo_breadcrumbs_posts" class="bs-seo-toggle__input" checked>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>

			<div class="bs-seo-form__actions">
				<button type="button" id="bs_seo_breadcrumbs_save" class="button button-primary"><?php esc_html_e( 'Save Breadcrumb Settings', 'blazing-sun' ); ?></button>
				<span class="bs-seo-form__status" id="bs_seo_breadcrumbs_status"></span>
			</div>
		</form>
	</div>

	<!-- ═══ Sub-Tab J: Dashboard ═══ -->
	<div class="bs-seo-panel bs-seo-panel--dashboard">
		<h3><?php esc_html_e( 'SEO Dashboard', 'blazing-sun' ); ?></h3>

		<div class="bs-seo-dashboard">
			<div class="bs-seo-dashboard__cards" id="bs_seo_dashboard_cards">
				<!-- Cards rendered by JS -->
			</div>

			<div class="bs-seo-dashboard__filters">
				<select id="bs_seo_dashboard_type_filter" class="bs-seo-form__select">
					<option value="all"><?php esc_html_e( 'All Post Types', 'blazing-sun' ); ?></option>
					<option value="page"><?php esc_html_e( 'Pages', 'blazing-sun' ); ?></option>
					<option value="post"><?php esc_html_e( 'Posts', 'blazing-sun' ); ?></option>
				</select>

				<?php
				/* Build language options — default language pre-selected. */
				$_dash_lang_opts    = array();
				$_dash_default_iso2 = '';

				if ( function_exists( 'bs_get_language_manager' ) ) {
					$_dash_lmgr         = bs_get_language_manager();
					$_dash_default      = $_dash_lmgr->get_default();
					$_dash_default_iso2 = ( null !== $_dash_default && isset( $_dash_default['iso2'] ) )
						? $_dash_default['iso2'] : '';

					foreach ( $_dash_lmgr->get_all() as $_dl ) {
						if ( isset( $_dl['enabled'] ) && ! $_dl['enabled'] ) {
							continue;
						}
						$_dash_lang_opts[] = $_dl;
					}
				}
				?>
				<select id="bs_seo_dashboard_lang_filter" class="bs-seo-form__select">
					<option value=""><?php esc_html_e( 'All Languages', 'blazing-sun' ); ?></option>
					<?php foreach ( $_dash_lang_opts as $_dlo ) : ?>
						<option value="<?php echo esc_attr( $_dlo['iso2'] ); ?>"
							<?php selected( $_dlo['iso2'], $_dash_default_iso2 ); ?>>
							<?php echo esc_html( isset( $_dlo['native_name'] ) ? $_dlo['native_name'] : $_dlo['iso2'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<input type="text" id="bs_seo_dashboard_search" class="bs-seo-form__input bs-seo-form__input--search"
						placeholder="<?php esc_attr_e( 'Search pages...', 'blazing-sun' ); ?>">
			</div>

			<div class="bs-seo-dashboard__table" id="bs_seo_dashboard_table">
				<p class="bs-seo-dashboard__loading"><?php esc_html_e( 'Loading SEO data...', 'blazing-sun' ); ?></p>
			</div>

			<div class="bs-seo-dashboard__pagination" id="bs_seo_dashboard_pagination"></div>

			<div class="bs-seo-dashboard__actions">
				<button type="button" id="bs_seo_bulk_analyze" class="button button-primary"><?php esc_html_e( 'Bulk Analyze', 'blazing-sun' ); ?></button>
				<button type="button" id="bs_seo_ping_engines" class="button"><?php esc_html_e( 'Ping Search Engines', 'blazing-sun' ); ?></button>
			</div>
		</div>
	</div>


</div>
