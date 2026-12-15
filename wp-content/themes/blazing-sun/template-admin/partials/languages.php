<?php
/**
 * Languages admin partial.
 *
 * Three CSS-only sub-tabs:
 * A) Language Management
 * B) Translation Editor
 * C) Page Translations
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_lang_mgr    = bs_get_language_manager();
$bs_languages   = $bs_lang_mgr->get_all();
$bs_default     = $bs_lang_mgr->get_default();
$bs_default_iso = ( null !== $bs_default ) ? $bs_default['iso2'] : 'en';
?>

<div class="bs-admin-section bs-lang-section"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_lang_nonce' ) ); ?>"
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

	<!-- Radio inputs at wrapper level so ~ combinator reaches panels -->
	<input type="radio" name="bs_lang_tab" id="bs_lang_tab_manage" class="bs-lang-tabs__radio" checked>
	<input type="radio" name="bs_lang_tab" id="bs_lang_tab_translate" class="bs-lang-tabs__radio">
	<input type="radio" name="bs_lang_tab" id="bs_lang_tab_pages" class="bs-lang-tabs__radio">

	<!-- Sub-tab navigation labels -->
	<div class="bs-lang-tabs">
		<label for="bs_lang_tab_manage" class="bs-lang-tabs__label"><?php esc_html_e( 'Languages', 'blazing-sun' ); ?></label>
		<label for="bs_lang_tab_translate" class="bs-lang-tabs__label"><?php esc_html_e( 'Translations', 'blazing-sun' ); ?></label>
		<label for="bs_lang_tab_pages" class="bs-lang-tabs__label"><?php esc_html_e( 'Page Translations', 'blazing-sun' ); ?></label>
	</div>

	<!-- ═══ Sub-Tab A: Language Management ═══ -->
	<div class="bs-lang-panel bs-lang-panel--manage">
		<h3><?php esc_html_e( 'Add Language', 'blazing-sun' ); ?></h3>

		<form id="bs_add_language_form" class="bs-lang-add-form">
			<div class="bs-lang-add-form__row">
				<div class="bs-lang-add-form__field">
					<label for="bs_lang_iso2"><?php esc_html_e( 'ISO 639-1 Code (2 letters)', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_lang_iso2" maxlength="2" pattern="[a-z]{2}" required
							placeholder="<?php esc_attr_e( 'e.g. fr', 'blazing-sun' ); ?>">
					<span class="bs-lang-add-form__error" id="bs_lang_iso2_error"></span>
				</div>
				<div class="bs-lang-add-form__field">
					<label for="bs_lang_iso3"><?php esc_html_e( 'ISO 639-2 Code (3 letters)', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_lang_iso3" maxlength="3" pattern="[a-z]{3}"
							placeholder="<?php esc_attr_e( 'e.g. fra', 'blazing-sun' ); ?>">
					<span class="bs-lang-add-form__error" id="bs_lang_iso3_error"></span>
				</div>
			</div>
			<div class="bs-lang-add-form__row">
				<div class="bs-lang-add-form__field">
					<label for="bs_lang_native_name"><?php esc_html_e( 'Native Name', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_lang_native_name" maxlength="100" required
							placeholder="<?php esc_attr_e( 'e.g. Français', 'blazing-sun' ); ?>">
					<span class="bs-lang-add-form__error" id="bs_lang_native_name_error"></span>
				</div>
				<div class="bs-lang-add-form__field">
					<label for="bs_lang_locale"><?php esc_html_e( 'Primary Locale', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_lang_locale" maxlength="10" pattern="[a-z]{2}_[A-Z]{2}"
							placeholder="<?php esc_attr_e( 'e.g. fr_FR', 'blazing-sun' ); ?>">
					<span class="bs-lang-add-form__error" id="bs_lang_locale_error"></span>
				</div>
			</div>
			<div class="bs-lang-add-form__row">
				<div class="bs-lang-add-form__field bs-lang-add-form__field--flag">
					<label><?php esc_html_e( 'Flag', 'blazing-sun' ); ?></label>
					<div class="bs-lang-flag-picker">
						<input type="hidden" id="bs_lang_flag" value="">
						<img id="bs_lang_flag_preview" src="" alt="" class="bs-lang-flag-picker__preview" style="display:none;">
						<button type="button" id="bs_lang_flag_btn" class="button"><?php esc_html_e( 'Choose Flag', 'blazing-sun' ); ?></button>
						<button type="button" id="bs_lang_flag_remove" class="button bs-lang-flag-picker__remove" style="display:none;">&times;</button>
					</div>
				</div>
			</div>
			<div class="bs-lang-add-form__actions">
				<button type="submit" class="button button-primary" id="bs_lang_submit_btn" disabled><?php esc_html_e( 'Add Language', 'blazing-sun' ); ?></button>
				<span class="bs-lang-add-form__status"></span>
			</div>
		</form>

		<hr class="bs-admin-divider">

		<h3><?php esc_html_e( 'Registered Languages', 'blazing-sun' ); ?></h3>

		<table class="bs-lang-table" id="bs_language_table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Flag', 'blazing-sun' ); ?></th>
					<th><?php esc_html_e( 'Code', 'blazing-sun' ); ?></th>
					<th><?php esc_html_e( 'Name', 'blazing-sun' ); ?></th>
					<th><?php esc_html_e( 'Locales', 'blazing-sun' ); ?></th>
					<th><?php esc_html_e( 'Default', 'blazing-sun' ); ?></th>
					<th><?php esc_html_e( 'Enabled', 'blazing-sun' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'blazing-sun' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$bs_max_langs  = 50;
				$bs_lang_count = 0;
				foreach ( $bs_languages as $bs_lang ) :
					if ( $bs_lang_count >= $bs_max_langs ) {
						break; }
					++$bs_lang_count;
					$bs_is_default = ! empty( $bs_lang['is_default'] );
					$bs_is_enabled = ! empty( $bs_lang['enabled'] );
					?>
				<tr data-iso2="<?php echo esc_attr( $bs_lang['iso2'] ); ?>">
					<td>
						<?php if ( ! empty( $bs_lang['flag'] ) ) : ?>
							<img src="<?php echo esc_url( $bs_lang['flag'] ); ?>" alt="" class="bs-lang-table__flag">
						<?php else : ?>
							<span class="bs-lang-table__flag-placeholder"><?php echo esc_html( strtoupper( $bs_lang['iso2'] ) ); ?></span>
						<?php endif; ?>
					</td>
					<td><code><?php echo esc_html( $bs_lang['iso2'] ); ?></code></td>
					<td><?php echo esc_html( $bs_lang['native_name'] ); ?></td>
					<td><?php echo esc_html( implode( ', ', isset( $bs_lang['locales'] ) ? $bs_lang['locales'] : array() ) ); ?></td>
					<td>
						<?php if ( $bs_is_default ) : ?>
							<span class="bs-lang-table__badge bs-lang-table__badge--default"><?php esc_html_e( 'Default', 'blazing-sun' ); ?></span>
						<?php else : ?>
							<button type="button" class="button button-small bs-lang-set-default"><?php esc_html_e( 'Set Default', 'blazing-sun' ); ?></button>
						<?php endif; ?>
					</td>
					<td>
						<label class="bs-lang-toggle">
							<input type="checkbox" class="bs-lang-toggle__input bs-lang-enable-toggle"
									<?php checked( $bs_is_enabled ); ?>
									<?php disabled( $bs_is_default ); ?>>
							<span class="bs-lang-toggle__slider"></span>
						</label>
					</td>
					<td>
						<button type="button" class="button button-small bs-lang-edit"
								data-iso2="<?php echo esc_attr( $bs_lang['iso2'] ); ?>"
								data-iso3="<?php echo esc_attr( isset( $bs_lang['iso3'] ) ? $bs_lang['iso3'] : '' ); ?>"
								data-native-name="<?php echo esc_attr( $bs_lang['native_name'] ); ?>"
								data-locale="<?php echo esc_attr( ! empty( $bs_lang['locales'] ) ? $bs_lang['locales'][0] : '' ); ?>"
								data-flag="<?php echo esc_attr( isset( $bs_lang['flag'] ) ? $bs_lang['flag'] : '' ); ?>"
								title="<?php esc_attr_e( 'Edit', 'blazing-sun' ); ?>"><?php esc_html_e( 'Edit', 'blazing-sun' ); ?></button>
						<?php if ( ! $bs_is_default ) : ?>
							<button type="button" class="button button-small bs-lang-remove" title="<?php esc_attr_e( 'Remove', 'blazing-sun' ); ?>">&times;</button>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<!-- Edit Language Modal -->
		<div class="bs-lang-edit-modal" id="bs_lang_edit_modal" role="dialog" aria-labelledby="bs_lang_edit_title" aria-modal="true" style="display:none;">
			<div class="bs-lang-edit-modal__backdrop"></div>
			<div class="bs-lang-edit-modal__panel">
				<h3 class="bs-lang-edit-modal__title" id="bs_lang_edit_title">
					<?php esc_html_e( 'Edit Language', 'blazing-sun' ); ?>
					<span class="bs-lang-edit-modal__badge" id="bs_edit_iso2_badge"></span>
				</h3>
				<form id="bs_edit_language_form" class="bs-lang-add-form">
					<input type="hidden" id="bs_edit_iso2" value="">
					<div class="bs-lang-add-form__row">
						<div class="bs-lang-add-form__field">
							<label for="bs_edit_native_name"><?php esc_html_e( 'Native Name', 'blazing-sun' ); ?></label>
							<input type="text" id="bs_edit_native_name" maxlength="100" required
									placeholder="<?php esc_attr_e( 'e.g. Français', 'blazing-sun' ); ?>">
						</div>
						<div class="bs-lang-add-form__field">
							<label for="bs_edit_iso3"><?php esc_html_e( 'ISO 639-2 Code (3 letters)', 'blazing-sun' ); ?></label>
							<input type="text" id="bs_edit_iso3" maxlength="3" pattern="[a-z]{3}"
									placeholder="<?php esc_attr_e( 'e.g. fra', 'blazing-sun' ); ?>">
						</div>
					</div>
					<div class="bs-lang-add-form__row">
						<div class="bs-lang-add-form__field">
							<label for="bs_edit_locale"><?php esc_html_e( 'Primary Locale', 'blazing-sun' ); ?></label>
							<input type="text" id="bs_edit_locale" maxlength="10" pattern="[a-z]{2}_[A-Z]{2}"
									placeholder="<?php esc_attr_e( 'e.g. fr_FR', 'blazing-sun' ); ?>">
						</div>
						<div class="bs-lang-add-form__field bs-lang-add-form__field--flag">
							<label><?php esc_html_e( 'Flag', 'blazing-sun' ); ?></label>
							<div class="bs-lang-flag-picker">
								<input type="hidden" id="bs_edit_flag" value="">
								<img id="bs_edit_flag_preview" src="" alt="" class="bs-lang-flag-picker__preview" style="display:none;">
								<button type="button" id="bs_edit_flag_btn" class="button"><?php esc_html_e( 'Choose Flag', 'blazing-sun' ); ?></button>
								<button type="button" id="bs_edit_flag_remove" class="button bs-lang-flag-picker__remove" style="display:none;">&times;</button>
							</div>
						</div>
					</div>
					<div class="bs-lang-edit-modal__actions">
						<button type="button" id="bs_edit_cancel" class="button"><?php esc_html_e( 'Cancel', 'blazing-sun' ); ?></button>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'blazing-sun' ); ?></button>
						<span class="bs-lang-edit-modal__status" id="bs_edit_status"></span>
					</div>
				</form>
			</div>
		</div>
	</div>

	<!-- ═══ Sub-Tab B: Translation Editor ═══ -->
	<div class="bs-lang-panel bs-lang-panel--translate">
		<div class="bs-trans-editor">
			<div class="bs-trans-editor__sidebar">
				<div class="bs-trans-editor__search">
					<input type="text" id="bs_trans_search" placeholder="<?php esc_attr_e( 'Search keys...', 'blazing-sun' ); ?>">
				</div>
				<div class="bs-trans-editor__actions">
					<button type="button" id="bs_trans_add_key" class="button button-small"><?php esc_html_e( '+ Add Key', 'blazing-sun' ); ?></button>
				</div>
				<ul class="bs-trans-editor__key-list" id="bs_trans_key_list">
					<li class="bs-trans-editor__key-loading"><?php esc_html_e( 'Loading...', 'blazing-sun' ); ?></li>
				</ul>
			</div>
			<div class="bs-trans-editor__main">
				<div class="bs-trans-editor__placeholder" id="bs_trans_placeholder">
					<p><?php esc_html_e( 'Select a translation key from the sidebar to edit its values.', 'blazing-sun' ); ?></p>
				</div>
				<div class="bs-trans-editor__fields" id="bs_trans_fields" style="display:none;">
					<div class="bs-trans-editor__key-header">
						<h4 id="bs_trans_current_key"></h4>
						<div class="bs-trans-type-toggle" id="bs_trans_type_toggle">
							<button type="button" class="bs-trans-type-toggle__btn bs-trans-type-toggle__btn--active"
									data-type="singular" id="bs_trans_type_singular"><?php esc_html_e( 'Singular', 'blazing-sun' ); ?></button>
							<button type="button" class="bs-trans-type-toggle__btn"
									data-type="plural" id="bs_trans_type_plural"><?php esc_html_e( 'Plural', 'blazing-sun' ); ?></button>
						</div>
						<button type="button" id="bs_trans_delete_key" class="button button-small bs-trans-editor__delete"><?php esc_html_e( 'Delete Key', 'blazing-sun' ); ?></button>
					</div>
					<div class="bs-trans-placeholders" id="bs_trans_placeholders" style="display:none;">
						<span class="bs-trans-placeholders__label"><?php esc_html_e( 'Arguments:', 'blazing-sun' ); ?></span>
						<span class="bs-trans-placeholders__list" id="bs_trans_placeholder_list"></span>
						<span class="bs-trans-placeholders__hint"><?php esc_html_e( 'Use ##name## syntax in translation text', 'blazing-sun' ); ?></span>
					</div>
					<div id="bs_trans_lang_fields">
						<!-- Dynamically populated per-language input fields -->
					</div>
					<span class="bs-trans-editor__status" id="bs_trans_status"></span>
				</div>
			</div>
		</div>

		<hr class="bs-admin-divider">

		<div class="bs-trans-bulk">
			<button type="button" id="bs_trans_export" class="button"><?php esc_html_e( 'Export Translations', 'blazing-sun' ); ?></button>
			<button type="button" id="bs_trans_import" class="button"><?php esc_html_e( 'Import Translations', 'blazing-sun' ); ?></button>
			<input type="file" id="bs_trans_import_file" accept=".json" style="display:none;">
		</div>

		<!-- Add Translation Key Modal -->
		<div class="bs-add-key-modal" id="bs_add_key_modal" role="dialog" aria-labelledby="bs_add_key_title" aria-modal="true" style="display:none;">
			<div class="bs-add-key-modal__backdrop"></div>
			<div class="bs-add-key-modal__panel">
				<h3 class="bs-add-key-modal__title" id="bs_add_key_title"><?php esc_html_e( 'Add Translation Key', 'blazing-sun' ); ?></h3>
				<div class="bs-add-key-modal__body">
					<label for="bs_add_key_input"><?php esc_html_e( 'Translation Key', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_add_key_input" class="bs-admin-input"
							placeholder="<?php esc_attr_e( 'e.g. BUTTON_LABEL', 'blazing-sun' ); ?>"
							maxlength="100" autocomplete="off">
					<p class="bs-add-key-modal__hint"><?php esc_html_e( 'Use uppercase letters, numbers, and underscores. Other characters will be converted automatically.', 'blazing-sun' ); ?></p>
				</div>
				<div class="bs-add-key-modal__actions">
					<button type="button" id="bs_add_key_cancel" class="button"><?php esc_html_e( 'Cancel', 'blazing-sun' ); ?></button>
					<button type="button" id="bs_add_key_confirm" class="button button-primary"><?php esc_html_e( 'Add Key', 'blazing-sun' ); ?></button>
				</div>
			</div>
		</div>
	</div>

	<!-- ═══ Sub-Tab C: Page Translations ═══ -->
	<div class="bs-lang-panel bs-lang-panel--pages">
		<div class="bs-page-trans__filter">
			<label for="bs_page_lang_filter"><?php esc_html_e( 'Language:', 'blazing-sun' ); ?></label>
			<select id="bs_page_lang_filter">
				<?php
				$bs_p_lang_count = 0;
				foreach ( $bs_languages as $bs_p_lang ) :
					if ( $bs_p_lang_count >= $bs_max_langs ) {
						break; }
					++$bs_p_lang_count;
					?>
					<option value="<?php echo esc_attr( $bs_p_lang['iso2'] ); ?>"
							<?php selected( $bs_p_lang['iso2'], $bs_default_iso ); ?>>
						<?php echo esc_html( $bs_p_lang['native_name'] . ' (' . $bs_p_lang['iso2'] . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<div id="bs_page_list" class="bs-page-trans__list">
			<p class="bs-page-trans__loading"><?php esc_html_e( 'Select a language to load pages.', 'blazing-sun' ); ?></p>
		</div>
	</div>

</div>
