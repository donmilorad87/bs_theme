<?php
/**
 * WidgetSubscriber — registers the theme's 4 custom widgets, the base
 * sidebars (top bar, left/right sidebars, footer columns, before/after
 * footer) with per-language variants when multilang is enabled, and the
 * editor JS/CSS that backs the widget admin experience (media uploader,
 * translation picker, live translator preview).
 *
 * @package BlazingSun\Theme\Widget
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Widget;

use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Multilang\TranslationService;
use BlazingSun\Widgets\CompanyInfoWidget;
use BlazingSun\Widgets\ContactPointWidget;
use BlazingSun\Widgets\MenuWidget;
use BlazingSun\Widgets\SocialIconsWidget;

final class WidgetSubscriber implements HookSubscriberInterface {

	private const MAX_FOOTER_COLUMNS = 5;
	private const MAX_LANGUAGES      = 50;

	public function get_subscribed_hooks(): array {
		return array(
			'widgets_init'          => array( 'register_widgets' ),
			'admin_enqueue_scripts' => array( 'enqueue_widget_scripts', 10, 1 ),
		);
	}

	public function register_widgets(): void {
		register_widget( CompanyInfoWidget::class );
		register_widget( ContactPointWidget::class );
		register_widget( SocialIconsWidget::class );
		register_widget( MenuWidget::class );

		$languages_enabled = function_exists( 'bs_languages_enabled' ) ? bs_languages_enabled() : true;
		if ( ! $languages_enabled ) {
			$this->sync_default_sidebars();
			$this->register_base_sidebars();
			return;
		}

		foreach ( bs_get_language_manager()->get_enabled() as $i => $lang ) {
			if ( $i >= self::MAX_LANGUAGES ) {
				break;
			}
			$this->register_language_sidebars( (string) ( $lang['iso2'] ?? '' ), (string) ( $lang['native_name'] ?? '' ) );
		}
	}

	public function enqueue_widget_scripts( mixed $hook ): void {
		if ( 'widgets.php' !== $hook && 'customize.php' !== $hook ) {
			return;
		}
		wp_enqueue_media();

		$js_path = get_template_directory() . '/assets/widgets/js/company-info-upload.js';
		wp_enqueue_script(
			'bs-company-info-upload',
			get_template_directory_uri() . '/assets/widgets/js/company-info-upload.js',
			array( 'jquery' ),
			bs_get_asset_version( $js_path ),
			true,
		);

		$picker_js  = get_template_directory() . '/assets/widgets/js/widget-translation-picker.js';
		$picker_css = get_template_directory() . '/assets/widgets/css/widget-translation-picker.css';
		wp_enqueue_script(
			'bs-widget-translation-picker',
			get_template_directory_uri() . '/assets/widgets/js/widget-translation-picker.js',
			array( 'jquery' ),
			bs_get_asset_version( $picker_js ),
			true,
		);
		wp_enqueue_style(
			'bs-widget-translation-picker',
			get_template_directory_uri() . '/assets/widgets/css/widget-translation-picker.css',
			array(),
			bs_get_asset_version( $picker_css ),
		);
		wp_localize_script(
			'bs-widget-translation-picker',
			'bsWidgetTranslationPicker',
			array(
				'keys' => class_exists( TranslationService::class ) ? TranslationService::get_all_keys() : array(),
			),
		);

		$translator_path = get_template_directory() . '/includes/Blocks/shared/editor-translator.js';
		if ( file_exists( $translator_path ) ) {
			wp_enqueue_script(
				'bs-editor-translator',
				get_template_directory_uri() . '/includes/Blocks/shared/editor-translator.js',
				array(),
				(string) filemtime( $translator_path ),
				true,
			);
			wp_localize_script(
				'bs-editor-translator',
				'bsTranslationPreviewData',
				array(
					'iso2'         => function_exists( 'bs_get_current_language' ) ? bs_get_current_language() : 'en',
					'translations' => function_exists( 'bs_get_translator' ) ? bs_get_translator()->get_all_translations() : array(),
				),
			);
		}
	}

	private function register_base_sidebars(): void {
		register_sidebar( $this->sidebar_args( __( 'Top Bar Widgets', 'blazing-sun' ), 'top-bar', 'fw' ) );

		for ( $i = 1; $i <= self::MAX_FOOTER_COLUMNS; $i++ ) {
			register_sidebar(
				$this->sidebar_args(
					/* translators: %s: column number */
					sprintf( __( 'Footer Column %s', 'blazing-sun' ), $i ),
					'footer-column-' . $i,
					'fw',
				),
			);
		}

		register_sidebar( $this->sidebar_args( __( 'Before Footer Widgets', 'blazing-sun' ), 'before-footer', 'fw' ) );
		register_sidebar( $this->sidebar_args( __( 'After Footer Widgets', 'blazing-sun' ), 'after-footer', 'fw' ) );
	}

	private function register_language_sidebars( string $iso2, string $native_name ): void {
		if ( '' === $iso2 ) {
			return;
		}

		/* translators: %s: language name */
		register_sidebar( $this->sidebar_args( sprintf( __( 'Top Bar Widgets (%s)', 'blazing-sun' ), $native_name ), 'top-bar-' . $iso2, 'fw' ) );

		for ( $i = 1; $i <= self::MAX_FOOTER_COLUMNS; $i++ ) {
			/* translators: 1: column number, 2: language name */
			$label = sprintf( __( 'Footer Column %1$d (%2$s)', 'blazing-sun' ), $i, $native_name );
			register_sidebar( $this->sidebar_args( $label, 'footer-column-' . $i . '-' . $iso2, 'fw' ) );
		}

		/* translators: %s: language name */
		register_sidebar( $this->sidebar_args( sprintf( __( 'Before Footer Widgets (%s)', 'blazing-sun' ), $native_name ), 'before-footer-' . $iso2, 'fw' ) );
		/* translators: %s: language name */
		register_sidebar( $this->sidebar_args( sprintf( __( 'After Footer Widgets (%s)', 'blazing-sun' ), $native_name ), 'after-footer-' . $iso2, 'fw' ) );
	}

	/**
	 * @return array<string, string>
	 */
	private function sidebar_args( string $name, string $id, string $style ): array {
		return array(
			'name'          => $name,
			'id'            => $id,
			'before_widget' => '<div id="%1$s" class="bs-' . $style . ' bs-mb16 %2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="bs-fw-t bs-mb16">',
			'after_title'   => '</h4>',
		);
	}

	/**
	 * When languages are disabled, copy default-language widgets into
	 * the base sidebar slots if they're empty.
	 */
	private function sync_default_sidebars(): void {
		if ( ! function_exists( 'wp_get_sidebars_widgets' ) || ! function_exists( 'wp_set_sidebars_widgets' ) ) {
			return;
		}
		$sidebars = wp_get_sidebars_widgets();
		if ( ! is_array( $sidebars ) ) {
			return;
		}

		$default_iso2 = $this->default_language_iso2();
		$pairs        = array(
			'top-bar'         => 'top-bar-' . $default_iso2,
			'sidebar-left'    => 'sidebar-left-' . $default_iso2,
			'sidebar-right'   => 'sidebar-right-' . $default_iso2,
			'footer-column-1' => 'footer-column-1-' . $default_iso2,
			'footer-column-2' => 'footer-column-2-' . $default_iso2,
			'footer-column-3' => 'footer-column-3-' . $default_iso2,
			'footer-column-4' => 'footer-column-4-' . $default_iso2,
			'footer-column-5' => 'footer-column-5-' . $default_iso2,
			'before-footer'   => 'before-footer-' . $default_iso2,
			'after-footer'    => 'after-footer-' . $default_iso2,
		);

		$changed = false;
		foreach ( $pairs as $base => $lang_slot ) {
			$base_widgets = $sidebars[ $base ] ?? array();
			if ( ! empty( $base_widgets ) ) {
				continue;
			}
			$lang_widgets = $sidebars[ $lang_slot ] ?? array();
			if ( ! empty( $lang_widgets ) ) {
				$sidebars[ $base ] = $lang_widgets;
				$changed           = true;
			}
		}
		if ( $changed ) {
			wp_set_sidebars_widgets( $sidebars );
		}
	}

	private function default_language_iso2(): string {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return 'en';
		}
		$default = bs_get_language_manager()->get_default();
		if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
			return sanitize_key( (string) $default['iso2'] );
		}
		return 'en';
	}
}
