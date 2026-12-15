<?php
/**
 * ColorVariableMap — single source of truth for CSS custom property → theme_mod bindings.
 *
 * Each entry maps a `--ct-*` CSS variable to its light-theme setting id,
 * light default, dark-theme setting id, and dark default. The dynamic
 * CSS `[data-theme="light|dark"]` blocks iterate this map.
 *
 * @package BlazingSun\Css
 */

declare(strict_types=1);

namespace BlazingSun\Css;

final class ColorVariableMap {

	/**
	 * @return array<string, array{0:string,1:string,2:string,3:string}>
	 */
	public function entries(): array {
		return array(
			/* Topbar */
			'--bs-topbar-bg-color'             => array( 'bs_topbar_bg_color', '#FF6B35', 'bs_topbar_bg_color_dark', '#D45A2B' ),
			'--bs-topbar-text1-color'          => array( 'bs_topbar_text1_color', '#FFFFFF', 'bs_topbar_text1_color_dark', '#FFFFFF' ),
			'--bs-topbar-text2-color'          => array( 'bs_topbar_text2_color', '#FFFFFF', 'bs_topbar_text2_color_dark', '#FFFFFF' ),
			'--bs-topbar-links-color'          => array( 'bs_topbar_links_color', '#FFFFFF', 'bs_topbar_links_color_dark', '#FFFFFF' ),
			'--bs-topbar-links-hover-color'    => array( 'bs_topbar_links_hover_color', '#CCCCCC', 'bs_topbar_links_hover_color_dark', '#FFB088' ),
			/* Header */
			'--bs-header-bg-color'             => array( 'bs_header_bg_color', '#FFFFFF', 'bs_header_bg_color_dark', '#1A1A2E' ),
			'--bs-header-border-color'         => array( 'bs_header_border_color', '#EEEEEE', 'bs_header_border_color_dark', '#2A2A3E' ),
			'--bs-site-title-color'            => array( 'bs_site_title_color', '#333333', 'bs_site_title_color_dark', '#E0E0E0' ),
			/* Menu */
			'--bs-menu-top-color'              => array( 'bs_menu_top_color', '#333333', 'bs_menu_top_color_dark', '#E0E0E0' ),
			'--bs-menu-active-underline-color' => array( 'bs_menu_active_underline_color', '#FF6B35', 'bs_menu_active_underline_color_dark', '#FF8C5A' ),
			'--bs-menu-sub-color'              => array( 'bs_menu_sub_color', '#333333', 'bs_menu_sub_color_dark', '#E0E0E0' ),
			'--bs-menu-sub-border-color'       => array( 'bs_menu_sub_border_color', '#CCCCCC', 'bs_menu_sub_border_color_dark', '#3A3A4E' ),
			'--bs-menu-sub-bg-color'           => array( 'bs_menu_sub_bg_color', '#FFFFFF', 'bs_menu_sub_bg_color_dark', '#242438' ),
			'--bs-menu-sub-hover-bg-color'     => array( 'bs_menu_sub_hover_bg_color', '#F7F7F7', 'bs_menu_sub_hover_bg_color_dark', '#2E2E44' ),
			/* Mobile Menu */
			'--bs-mobile-menu-bg-color'        => array( 'bs_mobile_menu_bg_color', '#FFFFFF', 'bs_mobile_menu_bg_color_dark', '#1A1A2E' ),
			'--bs-mobile-menu-border-color'    => array( 'bs_mobile_menu_border_color', '#EEEEEE', 'bs_mobile_menu_border_color_dark', '#2A2A3E' ),
			/* Breadcrumbs */
			'--bs-breadcrumb-color'            => array( 'bs_breadcrumb_color', '#999999', 'bs_breadcrumb_color_dark', '#888888' ),
			'--bs-breadcrumb-active-color'     => array( 'bs_breadcrumb_active_color', '#333333', 'bs_breadcrumb_active_color_dark', '#E0E0E0' ),
			/* Body */
			'--bs-body-bg-color'               => array( 'bs_body_bg_color', '#FFFFFF', 'bs_body_bg_color_dark', '#16162A' ),
			/* Typography */
			'--bs-h1-color'                    => array( 'bs_h1_color', '#FF6B35', 'bs_h1_color_dark', '#FF8C5A' ),
			'--bs-h2-color'                    => array( 'bs_h2_color', '#FF6B35', 'bs_h2_color_dark', '#FF8C5A' ),
			'--bs-h3-color'                    => array( 'bs_h3_color', '#FF6B35', 'bs_h3_color_dark', '#FF8C5A' ),
			'--bs-h4-color'                    => array( 'bs_h4_color', '#333333', 'bs_h4_color_dark', '#D0D0D0' ),
			'--bs-h5-color'                    => array( 'bs_h5_color', '#333333', 'bs_h5_color_dark', '#D0D0D0' ),
			'--bs-paragraph-color'             => array( 'bs_paragraph_color', '#666666', 'bs_paragraph_color_dark', '#B0B0B0' ),
			'--bs-special-color'               => array( 'bs_special_color', '#333333', 'bs_special_color_dark', '#D0D0D0' ),
			/* Forms */
			'--bs-form-input-bg-color'         => array( 'bs_form_input_bg_color', '#FFFFFF', 'bs_form_input_bg_color_dark', '#1E1E32' ),
			'--bs-form-input-border-color'     => array( 'bs_form_input_border_color', '#DDDDDD', 'bs_form_input_border_color_dark', '#3A3A4E' ),
			'--bs-form-submit-hover-color'     => array( 'bs_form_submit_hover_color', '#E55A28', 'bs_form_submit_hover_color_dark', '#C44A1E' ),
			/* Footer */
			'--bs-footer-bg-color'             => array( 'bs_footer_bg_color', '#333333', 'bs_footer_bg_color_dark', '#0D0D1A' ),
			'--bs-footer-text-color'           => array( 'bs_footer_text_color', '#999999', 'bs_footer_text_color_dark', '#888888' ),
			'--bs-footer-link-color'           => array( 'bs_footer_link_color', '#CCCCCC', 'bs_footer_link_color_dark', '#BBBBBB' ),
			'--bs-footer-link-hover-color'     => array( 'bs_footer_link_hover_color', '#FFFFFF', 'bs_footer_link_hover_color_dark', '#FFFFFF' ),
			/* Social */
			'--bs-social-bg-color'             => array( 'bs_social_bg_color', '#888888', 'bs_social_bg_color_dark', '#555566' ),
			/* Scrollbar */
			'--bs-scroll-track'                => array( 'bs_scroll_track_color', '#F1F1F1', 'bs_scroll_track_color_dark', '#1E1E32' ),
			'--bs-scroll-thumb'                => array( 'bs_scroll_thumb_color', '#C1C1C1', 'bs_scroll_thumb_color_dark', '#3A3A4E' ),
			'--bs-scroll-thumb-hover'          => array( 'bs_scroll_thumb_hover_color', '#A8A8A8', 'bs_scroll_thumb_hover_color_dark', '#50506A' ),
			/* Back to Top */
			'--bs-btt-bg'                      => array( 'bs_back_to_top_bg_color', '#FF6B35', 'bs_back_to_top_bg_color_dark', '#D45A2B' ),
			'--bs-btt-border-color'            => array( 'bs_back_to_top_border_color', '#E5E5E5', 'bs_back_to_top_border_color_dark', '#333333' ),
			/* Search */
			'--bs-sr-bg'                       => array( 'bs_search_bg_color', '#FFFFFF', 'bs_search_bg_color_dark', '#1E1E32' ),
			'--bs-sr-color'                    => array( 'bs_search_text_color', '#333333', 'bs_search_text_color_dark', '#E0E0E0' ),
			'--bs-sr-border'                   => array( 'bs_search_border_color', '#DDDDDD', 'bs_search_border_color_dark', '#3A3A4E' ),
			'--bs-sr-focus'                    => array( 'bs_search_focus_color', '#FF6B35', 'bs_search_focus_color_dark', '#FF8C5A' ),
			'--bs-sr-placeholder'              => array( 'bs_search_placeholder_color', '#999999', 'bs_search_placeholder_color_dark', '#6B6B7A' ),
			'--bs-sr-icon'                     => array( 'bs_search_icon_color', '#6B7280', 'bs_search_icon_color_dark', '#9CA3AF' ),
			'--bs-sr-dd-bg'                    => array( 'bs_search_dd_bg_color', '#FFFFFF', 'bs_search_dd_bg_color_dark', '#1E1E32' ),
			'--bs-sr-dd-border'                => array( 'bs_search_dd_border_color', '#EEEEEE', 'bs_search_dd_border_color_dark', '#2A2A3E' ),
			'--bs-sr-hover'                    => array( 'bs_search_hover_bg_color', '#F7F7F7', 'bs_search_hover_bg_color_dark', '#2E2E44' ),
			'--bs-sr-title-color'              => array( 'bs_search_title_color', '#333333', 'bs_search_title_color_dark', '#E0E0E0' ),
			'--bs-sr-excerpt-color'            => array( 'bs_search_excerpt_color', '#808080', 'bs_search_excerpt_color_dark', '#888888' ),
			'--bs-sr-hl-bg'                    => array( 'bs_search_highlight_bg_color', '#FFE4D6', 'bs_search_highlight_bg_color_dark', '#4A2A1C' ),
			'--bs-sr-hl-color'                 => array( 'bs_search_highlight_color', '#FF6B35', 'bs_search_highlight_color_dark', '#FF8C5A' ),
		);
	}
}
