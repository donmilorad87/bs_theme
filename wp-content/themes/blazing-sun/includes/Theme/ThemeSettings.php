<?php
/**
 * ThemeSettings — backward-compatible facade.
 *
 * The original 3,956-line god class has been decomposed into:
 *   - BlazingSun\Theme\Admin\*AjaxController       (one per topical tab)
 *   - BlazingSun\Theme\Admin\CustomizerDefaultsProvider
 *   - BlazingSun\Theme\Admin\ExportCollector, ImportProcessor
 *   - BlazingSun\Theme\Admin\AuthPagesManager, BlogCommentsSync
 *   - BlazingSun\Theme\Admin\ContactFormSanitizer
 *   - BlazingSun\Theme\Admin\TranslationFileRepository
 *   - BlazingSun\Theme\Admin\LanguageTaxonomyManager, LanguagePostDuplicator, LanguagePostRemover
 *
 * Hook registration still flows through functions.php's legacy
 * `add_action('wp_ajax_X', [$settings, 'X'])` binding — every public
 * method below is a 1-line delegation to the container-resolved
 * controller.
 *
 * The two `maybe_migrate_*` methods remain here because they're called
 * from the one-time startup migration in functions.php and touch the
 * CustomizerDefaultsProvider. They'll fold into a dedicated
 * MigrationService in Phase E when functions.php is decomposed.
 *
 * @package BlazingSun\Theme
 */

declare(strict_types=1);

namespace BlazingSun\Theme;

use BlazingSun\Theme\Admin\BlogSettingsAjaxController;
use BlazingSun\Theme\Admin\ContactFormsAjaxController;
use BlazingSun\Theme\Admin\CustomizerDefaultsProvider;
use BlazingSun\Theme\Admin\EmailJwtAjaxController;
use BlazingSun\Theme\Admin\GeneralSettingsAjaxController;
use BlazingSun\Theme\Admin\ImportExportAjaxController;
use BlazingSun\Theme\Admin\LanguagesAjaxController;
use BlazingSun\Theme\Admin\OptimizationAjaxController;
use BlazingSun\Theme\Admin\PageTranslationAjaxController;
use BlazingSun\Theme\Admin\TranslationsAjaxController;

final class ThemeSettings {

	/* ═══ General / Blog ══════════════════════════════════ */

	public function bs_admin_save_general_settings(): void {
		bs_container()->get( GeneralSettingsAjaxController::class )->save();
	}

	public function bs_admin_save_blog_settings(): void {
		bs_container()->get( BlogSettingsAjaxController::class )->save();
	}

	/* ═══ Contact Forms ═══════════════════════════════════ */

	public function bs_admin_get_contact_forms(): void {
		bs_container()->get( ContactFormsAjaxController::class )->list_forms();
	}

	public function bs_admin_get_contact_form(): void {
		bs_container()->get( ContactFormsAjaxController::class )->get_form();
	}

	public function bs_admin_save_contact_form(): void {
		bs_container()->get( ContactFormsAjaxController::class )->save_form();
	}

	public function bs_admin_delete_contact_form(): void {
		bs_container()->get( ContactFormsAjaxController::class )->delete_form();
	}

	public function bs_admin_get_contact_messages_count(): void {
		bs_container()->get( ContactFormsAjaxController::class )->get_unread_messages_count();
	}

	/* ═══ Import / Export ═════════════════════════════════ */

	public function bs_admin_export_settings(): void {
		bs_container()->get( ImportExportAjaxController::class )->export();
	}

	public function bs_admin_import_settings(): void {
		bs_container()->get( ImportExportAjaxController::class )->import();
	}

	/* ═══ Email + JWT ═════════════════════════════════════ */

	public function bs_admin_save_email_config(): void {
		bs_container()->get( EmailJwtAjaxController::class )->save_email_config();
	}

	public function bs_admin_save_jwt_auth(): void {
		bs_container()->get( EmailJwtAjaxController::class )->save_jwt_auth();
	}

	/* ═══ Languages ═══════════════════════════════════════ */

	public function bs_admin_save_languages(): void {
		bs_container()->get( LanguagesAjaxController::class )->save();
	}

	public function bs_admin_add_language(): void {
		bs_container()->get( LanguagesAjaxController::class )->add();
	}

	public function bs_admin_remove_language(): void {
		bs_container()->get( LanguagesAjaxController::class )->remove();
	}

	public function bs_admin_set_default_language(): void {
		bs_container()->get( LanguagesAjaxController::class )->set_default();
	}

	public function bs_admin_update_language(): void {
		bs_container()->get( LanguagesAjaxController::class )->update();
	}

	/* ═══ Translations ════════════════════════════════════ */

	public function bs_admin_get_translation_keys(): void {
		bs_container()->get( TranslationsAjaxController::class )->get_keys();
	}

	public function bs_admin_save_translation(): void {
		bs_container()->get( TranslationsAjaxController::class )->save_translation();
	}

	public function bs_admin_add_translation_key(): void {
		bs_container()->get( TranslationsAjaxController::class )->add_key();
	}

	public function bs_admin_delete_translation_key(): void {
		bs_container()->get( TranslationsAjaxController::class )->delete_key();
	}

	public function bs_admin_export_translations(): void {
		bs_container()->get( TranslationsAjaxController::class )->export();
	}

	public function bs_admin_import_translations(): void {
		bs_container()->get( TranslationsAjaxController::class )->import();
	}

	/* ═══ Page Translations ═══════════════════════════════ */

	public function bs_admin_get_pages_by_language(): void {
		bs_container()->get( PageTranslationAjaxController::class )->list_by_language();
	}

	public function bs_admin_save_page_translation(): void {
		bs_container()->get( PageTranslationAjaxController::class )->save_translation();
	}

	public function bs_admin_duplicate_page(): void {
		bs_container()->get( PageTranslationAjaxController::class )->duplicate();
	}

	/* ═══ Optimization ════════════════════════════════════ */

	public function bs_admin_save_optimization_settings(): void {
		bs_container()->get( OptimizationAjaxController::class )->save_settings();
	}

	public function bs_admin_generate_static_cache(): void {
		bs_container()->get( OptimizationAjaxController::class )->generate_static_cache();
	}

	public function bs_admin_purge_static_cache(): void {
		bs_container()->get( OptimizationAjaxController::class )->purge_static_cache();
	}

	public function bs_admin_prewarm_cache(): void {
		bs_container()->get( OptimizationAjaxController::class )->prewarm_cache();
	}

	/* ═══ Startup migrations (one-time, kept here until Phase E) ══ */

	/**
	 * One-time migration: copy email/JWT theme_mods to options.
	 */
	public function maybe_migrate_email_jwt_to_options(): void {
		if ( get_option( 'bs_email_jwt_migrated' ) ) {
			return;
		}

		$defaults          = bs_container()->get( CustomizerDefaultsProvider::class );
		$email_config_defs = $defaults->email_config();
		$email_tpl_defs    = $defaults->email_template();
		$jwt_defs          = $defaults->jwt_auth();

		$email_config = array(
			'host'       => get_theme_mod( 'bs_smtp_host', $email_config_defs['bs_smtp_host'] ),
			'port'       => (int) get_theme_mod( 'bs_smtp_port', $email_config_defs['bs_smtp_port'] ),
			'username'   => get_theme_mod( 'bs_smtp_username', $email_config_defs['bs_smtp_username'] ),
			'password'   => get_theme_mod( 'bs_smtp_password', $email_config_defs['bs_smtp_password'] ),
			'encryption' => get_theme_mod( 'bs_smtp_encryption', $email_config_defs['bs_smtp_encryption'] ),
			'from_email' => get_theme_mod( 'bs_smtp_from_email', $email_config_defs['bs_smtp_from_email'] ),
			'from_name'  => get_theme_mod( 'bs_smtp_from_name', $email_config_defs['bs_smtp_from_name'] ),
		);

		$email_template = array(
			'title_font_size'   => (int) get_theme_mod( 'bs_email_title_font_size', $email_tpl_defs['bs_email_title_font_size'] ),
			'title_color'       => get_theme_mod( 'bs_email_title_color', $email_tpl_defs['bs_email_title_color'] ),
			'title_color_dark'  => get_theme_mod( 'bs_email_title_color_dark', $email_tpl_defs['bs_email_title_color_dark'] ),
			'title_bold'        => (bool) get_theme_mod( 'bs_email_title_bold', $email_tpl_defs['bs_email_title_bold'] ),
			'title_transform'   => get_theme_mod( 'bs_email_title_transform', $email_tpl_defs['bs_email_title_transform'] ),
			'text_font_size'    => (int) get_theme_mod( 'bs_email_text_font_size', $email_tpl_defs['bs_email_text_font_size'] ),
			'text_color'        => get_theme_mod( 'bs_email_text_color', $email_tpl_defs['bs_email_text_color'] ),
			'text_color_dark'   => get_theme_mod( 'bs_email_text_color_dark', $email_tpl_defs['bs_email_text_color_dark'] ),
			'text_line_height'  => (float) get_theme_mod( 'bs_email_text_line_height', $email_tpl_defs['bs_email_text_line_height'] ),
			'border_color'      => get_theme_mod( 'bs_email_border_color', $email_tpl_defs['bs_email_border_color'] ),
			'border_color_dark' => get_theme_mod( 'bs_email_border_color_dark', $email_tpl_defs['bs_email_border_color_dark'] ),
			'bg_color'          => get_theme_mod( 'bs_email_bg_color', $email_tpl_defs['bs_email_bg_color'] ),
			'bg_color_dark'     => get_theme_mod( 'bs_email_bg_color_dark', $email_tpl_defs['bs_email_bg_color_dark'] ),
			'accent_color'      => get_theme_mod( 'bs_email_accent_color', $email_tpl_defs['bs_email_accent_color'] ),
			'accent_color_dark' => get_theme_mod( 'bs_email_accent_color_dark', $email_tpl_defs['bs_email_accent_color_dark'] ),
		);

		$jwt_auth = array(
			'enabled'          => true,
			'secret'           => get_theme_mod( 'bs_jwt_secret', $jwt_defs['bs_jwt_secret'] ),
			'expiration_hours' => (int) get_theme_mod( 'bs_jwt_expiration_hours', $jwt_defs['bs_jwt_expiration_hours'] ),
		);

		update_option( 'bs_email_config', wp_json_encode( $email_config ) );
		update_option( 'bs_email_template', wp_json_encode( $email_template ) );
		update_option( 'bs_jwt_auth', wp_json_encode( $jwt_auth ) );
		update_option( 'bs_email_jwt_migrated', '1' );
	}

	/**
	 * One-time migration: copy email template option values to theme_mods.
	 */
	public function maybe_migrate_email_template_to_theme_mods(): void {
		if ( get_option( 'bs_email_template_to_mods_migrated' ) ) {
			return;
		}

		$raw    = get_option( 'bs_email_template', '{}' );
		$config = json_decode( is_string( $raw ) ? $raw : '{}', true );

		if ( is_array( $config ) ) {
			$key_map = array(
				'title_font_size'   => 'bs_email_title_font_size',
				'title_color'       => 'bs_email_title_color',
				'title_color_dark'  => 'bs_email_title_color_dark',
				'title_bold'        => 'bs_email_title_bold',
				'title_transform'   => 'bs_email_title_transform',
				'text_font_size'    => 'bs_email_text_font_size',
				'text_color'        => 'bs_email_text_color',
				'text_color_dark'   => 'bs_email_text_color_dark',
				'text_line_height'  => 'bs_email_text_line_height',
				'border_color'      => 'bs_email_border_color',
				'border_color_dark' => 'bs_email_border_color_dark',
				'bg_color'          => 'bs_email_bg_color',
				'bg_color_dark'     => 'bs_email_bg_color_dark',
				'accent_color'      => 'bs_email_accent_color',
				'accent_color_dark' => 'bs_email_accent_color_dark',
			);

			$count = 0;
			foreach ( $key_map as $option_key => $mod_key ) {
				if ( $count >= 15 ) {
					break;
				}
				++$count;
				if ( isset( $config[ $option_key ] ) ) {
					set_theme_mod( $mod_key, $config[ $option_key ] );
				}
			}
		}

		update_option( 'bs_email_template_to_mods_migrated', '1' );
	}
}
