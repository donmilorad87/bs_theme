<?php
/**
 * CustomizerDefaultsProvider — single source of truth for every
 * Customizer setting's default value, grouped by functional section.
 *
 * Consumed by the export collector (to know which theme_mods exist) and
 * by the one-time migration helpers that seed option values.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class CustomizerDefaultsProvider {

	/**
	 * @return array<string, mixed>
	 */
	public function all(): array {
		return array_merge(
			$this->theme_toggle(),
			$this->topbar(),
			$this->header(),
			$this->menu(),
			$this->mobile_menu(),
			$this->breadcrumb(),
			$this->body(),
			$this->footer(),
			$this->form(),
			$this->social(),
			$this->back_to_top(),
			$this->pages(),
			$this->typography(),
			$this->site_identity(),
			$this->email_template(),
		);
	}

	/** @return array<string, mixed> */
	public function theme_toggle(): array {
		return array(
			'bs_theme_toggle_enabled'    => true,
			'bs_theme_color_mode'        => 'light',
			'bs_theme_toggle_position'   => 'header',
			'bs_lang_switcher_position'  => 'top_header',
			'bs_languages_enabled'       => true,
			'bs_blog_enabled'            => true,
			'bs_blog_comments_disabled'  => false,
			'bs_user_management_enabled' => true,
			'bs_auth_links_position'     => 'top_header',
		);
	}

	/** @return array<string, mixed> */
	public function topbar(): array {
		return array(
			'bs_topbar_enabled'                => true,
			'bs_topbar_bg_color'               => '#FF6B35',
			'bs_topbar_bg_color_dark'          => '#D45A2B',
			'bs_topbar_text1_content'          => 'CALL US NOW!',
			'bs_topbar_text1_size'             => 14,
			'bs_topbar_text1_color'            => '#FFFFFF',
			'bs_topbar_text1_color_dark'       => '#FFFFFF',
			'bs_topbar_text1_bold'             => true,
			'bs_topbar_text1_italic'           => false,
			'bs_topbar_text1_uppercase'        => false,
			'bs_topbar_text1_margin_left'      => 0,
			'bs_topbar_text1_margin_right'     => 10,
			'bs_topbar_text1_margin_top'       => 0,
			'bs_topbar_text2_content'          => '',
			'bs_topbar_text2_size'             => 14,
			'bs_topbar_text2_color'            => '#FFFFFF',
			'bs_topbar_text2_color_dark'       => '#FFFFFF',
			'bs_topbar_text2_bold'             => false,
			'bs_topbar_text2_italic'           => false,
			'bs_topbar_text2_uppercase'        => false,
			'bs_topbar_text2_margin_left'      => 0,
			'bs_topbar_text2_margin_right'     => 0,
			'bs_topbar_text2_margin_top'       => 0,
			'bs_topbar_links_color'            => '#FFFFFF',
			'bs_topbar_links_color_dark'       => '#FFFFFF',
			'bs_topbar_links_size'             => 14,
			'bs_topbar_links_hover_color'      => '#CCCCCC',
			'bs_topbar_links_hover_color_dark' => '#FFB088',
			'bs_topbar_links_bold'             => true,
			'bs_topbar_links_italic'           => false,
			'bs_topbar_links_uppercase'        => true,
			'bs_topbar_links_margin_left'      => 0,
			'bs_topbar_links_margin_right'     => 0,
			'bs_topbar_links_margin_top'       => 0,
		);
	}

	/** @return array<string, mixed> */
	public function header(): array {
		return array(
			'bs_header_bg_color'           => '#FFFFFF',
			'bs_header_bg_color_dark'      => '#1A1A2E',
			'bs_header_border_color'       => '#EEEEEE',
			'bs_header_border_color_dark'  => '#2A2A3E',
			'bs_site_title_color'          => '#333333',
			'bs_site_title_color_dark'     => '#E0E0E0',
			'bs_header_logo_width'         => 200,
			'bs_header_logo_margin_left'   => 0,
			'bs_header_logo_margin_right'  => 0,
			'bs_header_logo_margin_top'    => 10,
			'bs_header_logo_margin_bottom' => 10,
		);
	}

	/** @return array<string, mixed> */
	public function menu(): array {
		return array(
			'bs_menu_top_font_size'               => 14,
			'bs_menu_top_color'                   => '#333333',
			'bs_menu_top_color_dark'              => '#E0E0E0',
			'bs_menu_top_bold'                    => false,
			'bs_menu_top_italic'                  => false,
			'bs_menu_top_uppercase'               => true,
			'bs_menu_top_margin_left'             => 10,
			'bs_menu_top_margin_right'            => 10,
			'bs_menu_top_margin_top'              => 0,
			'bs_menu_active_underline_color'      => '#FF6B35',
			'bs_menu_active_underline_color_dark' => '#FF8C5A',
			'bs_menu_sub_font_size'               => 13,
			'bs_menu_sub_color'                   => '#333333',
			'bs_menu_sub_color_dark'              => '#E0E0E0',
			'bs_menu_sub_bold'                    => false,
			'bs_menu_sub_italic'                  => false,
			'bs_menu_sub_uppercase'               => true,
			'bs_menu_sub_margin_left'             => 0,
			'bs_menu_sub_margin_right'            => 0,
			'bs_menu_sub_margin_top'              => 0,
			'bs_menu_sub_border_color'            => '#CCCCCC',
			'bs_menu_sub_border_color_dark'       => '#3A3A4E',
			'bs_menu_sub_border_width'            => 1,
			'bs_menu_sub_border_style'            => 'solid',
			'bs_menu_sub_bg_color'                => '#FFFFFF',
			'bs_menu_sub_bg_color_dark'           => '#242438',
			'bs_menu_sub_hover_bg_color'          => '#F7F7F7',
			'bs_menu_sub_hover_bg_color_dark'     => '#2E2E44',
		);
	}

	/** @return array<string, mixed> */
	public function mobile_menu(): array {
		return array(
			'bs_mobile_menu_bg_color'          => '#FFFFFF',
			'bs_mobile_menu_bg_color_dark'     => '#1A1A2E',
			'bs_mobile_menu_border_color'      => '#EEEEEE',
			'bs_mobile_menu_border_color_dark' => '#2A2A3E',
			'bs_mobile_menu_border_width'      => 1,
		);
	}

	/** @return array<string, mixed> */
	public function breadcrumb(): array {
		return array(
			'bs_breadcrumb_font_size'         => 14,
			'bs_breadcrumb_transform'         => 'none',
			'bs_breadcrumb_color'             => '#999999',
			'bs_breadcrumb_color_dark'        => '#888888',
			'bs_breadcrumb_active_color'      => '#333333',
			'bs_breadcrumb_active_color_dark' => '#E0E0E0',
			'bs_breadcrumb_active_bold'       => true,
			'bs_breadcrumb_active_underline'  => false,
		);
	}

	/** @return array<string, mixed> */
	public function body(): array {
		return array(
			'bs_body_bg_color'      => '#FFFFFF',
			'bs_body_bg_color_dark' => '#16162A',
		);
	}

	/** @return array<string, mixed> */
	public function footer(): array {
		return array(
			'bs_footer_bg_color'              => '#333333',
			'bs_footer_bg_color_dark'         => '#0D0D1A',
			'bs_footer_text_color'            => '#999999',
			'bs_footer_text_color_dark'       => '#888888',
			'bs_footer_link_color'            => '#CCCCCC',
			'bs_footer_link_color_dark'       => '#BBBBBB',
			'bs_footer_link_hover_color'      => '#FFFFFF',
			'bs_footer_link_hover_color_dark' => '#FFFFFF',
			'bs_footer_columns'               => 3,
		);
	}

	/** @return array<string, mixed> */
	public function form(): array {
		return array(
			'bs_form_input_bg_color'          => '#FFFFFF',
			'bs_form_input_bg_color_dark'     => '#1E1E32',
			'bs_form_input_border_color'      => '#DDDDDD',
			'bs_form_input_border_color_dark' => '#3A3A4E',
			'bs_form_submit_hover_color'      => '#E55A28',
			'bs_form_submit_hover_color_dark' => '#C44A1E',
		);
	}

	/** @return array<string, mixed> */
	public function social(): array {
		return array(
			'bs_social_bg_color'      => '#888888',
			'bs_social_bg_color_dark' => '#555566',
			'bs_social_icon_width'    => 36,
			'bs_social_icon_height'   => 36,
			'bs_social_share_enabled' => true,
		);
	}

	/** @return array<string, mixed> */
	public function back_to_top(): array {
		return array(
			'bs_back_to_top_enabled'           => true,
			'bs_back_to_top_label'             => '',
			'bs_back_to_top_icon'              => 0,
			'bs_back_to_top_bg_color'          => '#FF6B35',
			'bs_back_to_top_bg_color_dark'     => '#D45A2B',
			'bs_back_to_top_border_color'      => '#E5E5E5',
			'bs_back_to_top_border_color_dark' => '#333333',
			'bs_back_to_top_border_width'      => 1,
			'bs_back_to_top_border_radius'     => 8,
			'bs_back_to_top_position'          => 'right',
		);
	}

	/** @return array<string, mixed> */
	public function pages(): array {
		$defaults = array(
			'bs_hero_title'           => '',
			'bs_hero_description'     => '',
			'bs_section2_title'       => '',
			'bs_section2_description' => '',
			'bs_contact_heading'      => 'Contact',
			'bs_contact_content'      => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Aliquam posuere ipsum nec velit mattis elementum. Cum sociis natoque penatibus et magnis dis parturient montes, nascetur ridiculus mus. Maecenas eu placerat metus, eget placerat libero.',
		);
		for ( $i = 1; $i <= 4; $i++ ) {
			$defaults[ 'bs_hero_image_' . $i ]            = 0;
			$defaults[ 'bs_hero_image_' . $i . '_alt' ]   = '';
			$defaults[ 'bs_hero_image_' . $i . '_title' ] = '';
			$defaults[ 'bs_hero_image_' . $i . '_url' ]   = '';
		}
		return $defaults;
	}

	/** @return array<string, mixed> */
	public function typography(): array {
		$defaults = array();
		$headings = array(
			'bs_h1' => array( 36, '#FF6B35', '#FF8C5A', true, false, 'uppercase' ),
			'bs_h2' => array( 30, '#FF6B35', '#FF8C5A', true, false, 'uppercase' ),
			'bs_h3' => array( 24, '#FF6B35', '#FF8C5A', true, false, 'none' ),
			'bs_h4' => array( 20, '#333333', '#D0D0D0', true, false, 'none' ),
			'bs_h5' => array( 18, '#333333', '#D0D0D0', true, false, 'none' ),
		);
		$count    = 0;
		foreach ( $headings as $prefix => $values ) {
			if ( $count >= 5 ) {
				break;
			}
			++$count;
			$defaults[ $prefix . '_font_size' ]  = $values[0];
			$defaults[ $prefix . '_color' ]      = $values[1];
			$defaults[ $prefix . '_color_dark' ] = $values[2];
			$defaults[ $prefix . '_bold' ]       = $values[3];
			$defaults[ $prefix . '_italic' ]     = $values[4];
			$defaults[ $prefix . '_transform' ]  = $values[5];
		}

		$defaults['bs_paragraph_font_size']     = 16;
		$defaults['bs_paragraph_color']         = '#666666';
		$defaults['bs_paragraph_color_dark']    = '#B0B0B0';
		$defaults['bs_paragraph_bold']          = false;
		$defaults['bs_paragraph_italic']        = false;
		$defaults['bs_paragraph_transform']     = 'none';
		$defaults['bs_paragraph_line_height']   = 1.6;
		$defaults['bs_paragraph_margin_top']    = 0;
		$defaults['bs_paragraph_margin_right']  = 0;
		$defaults['bs_paragraph_margin_bottom'] = 16;
		$defaults['bs_paragraph_margin_left']   = 0;

		$defaults['bs_special_font_size']  = 16;
		$defaults['bs_special_color']      = '#333333';
		$defaults['bs_special_color_dark'] = '#D0D0D0';
		$defaults['bs_special_bold']       = true;
		$defaults['bs_special_italic']     = false;
		$defaults['bs_special_transform']  = 'none';

		return $defaults;
	}

	/** @return array<string, mixed> */
	public function email_config(): array {
		return array(
			'bs_smtp_host'       => '',
			'bs_smtp_port'       => 587,
			'bs_smtp_username'   => '',
			'bs_smtp_password'   => '',
			'bs_smtp_encryption' => 'tls',
			'bs_smtp_from_email' => '',
			'bs_smtp_from_name'  => '',
		);
	}

	/** @return array<string, mixed> */
	public function email_template(): array {
		return array(
			'bs_email_title_font_size'   => 24,
			'bs_email_title_color'       => '#333333',
			'bs_email_title_color_dark'  => '#E0E0E0',
			'bs_email_title_bold'        => true,
			'bs_email_title_transform'   => 'none',
			'bs_email_text_font_size'    => 15,
			'bs_email_text_color'        => '#555555',
			'bs_email_text_color_dark'   => '#B0B0B0',
			'bs_email_text_line_height'  => 1.6,
			'bs_email_border_color'      => '#E5E5E5',
			'bs_email_border_color_dark' => '#333333',
			'bs_email_bg_color'          => '#FFFFFF',
			'bs_email_bg_color_dark'     => '#1A1A2E',
			'bs_email_accent_color'      => '#FF6B35',
			'bs_email_accent_color_dark' => '#FF8C5A',
		);
	}

	/** @return array<string, mixed> */
	public function jwt_auth(): array {
		return array(
			'bs_jwt_enabled'          => true,
			'bs_jwt_secret'           => '',
			'bs_jwt_expiration_hours' => 24,
		);
	}

	/** @return array<string, mixed> */
	public function site_identity(): array {
		return array(
			'bs_site_description' => '',
			'bs_footer_copyright' => '© {year} Blazing Sun',
		);
	}
}
