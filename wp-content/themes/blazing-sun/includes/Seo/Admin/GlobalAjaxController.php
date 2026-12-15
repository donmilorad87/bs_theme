<?php
/**
 * GlobalAjaxController — save + load for the "Global" SEO admin tab.
 *
 * The load handler also returns values used by the Social/Breadcrumbs/
 * Sitemap/LLMs tabs (one RTT for the full admin bundle).
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\LlmsTxt;

final class GlobalAjaxController {

	private const SAVE_FIELD_MAP = array(
		'title_template'          => 'title_template',
		'separator'               => 'title_separator',
		'default_description'     => 'default_description',
		'default_keywords'        => 'default_keywords',
		'kg_type'                 => 'knowledge_graph_type',
		'kg_name'                 => 'org_name',
		'kg_logo'                 => 'org_logo',
		'kg_url'                  => 'org_url',
		'org_legal_name'          => 'org_legal_name',
		'org_founding_date'       => 'org_founding_date',
		'org_slogan'              => 'org_slogan',
		'org_tax_id'              => 'org_tax_id',
		'org_area_served'         => 'org_area_served',
		'org_number_of_employees' => 'org_number_of_employees',
		'person_job_title'        => 'person_job_title',
		'person_works_for'        => 'person_works_for',
		'person_birth_date'       => 'person_birth_date',
		'person_gender'           => 'person_gender',
		'person_nationality'      => 'person_nationality',
		'person_knows_about'      => 'person_knows_about',
		'person_alumni_of'        => 'person_alumni_of',
	);

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$count = 0;
		foreach ( self::SAVE_FIELD_MAP as $js_key => $option_suffix ) {
			if ( $count >= 30 ) {
				break;
			}
			++$count;
			update_option( 'bs_seo_global_' . $option_suffix, $this->parser->string( $input, $js_key ) );
		}

		wp_send_json_success( array( 'message' => __( 'SEO settings saved.', 'blazing-sun' ) ) );
	}

	public function load(): void {
		$this->parser->verify();
		wp_send_json_success( $this->build_payload() );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function build_payload(): array {
		return array(
			/* Global */
			'title_template'          => get_option( 'bs_seo_global_title_template', '' ),
			'separator'               => get_option( 'bs_seo_global_title_separator', '' ),
			'default_description'     => get_option( 'bs_seo_global_default_description', '' ),
			'default_keywords'        => get_option( 'bs_seo_global_default_keywords', '' ),
			'kg_type'                 => get_option( 'bs_seo_global_knowledge_graph_type', '' ),
			'kg_name'                 => get_option( 'bs_seo_global_org_name', '' ),
			'kg_logo'                 => get_option( 'bs_seo_global_org_logo', '' ),
			'kg_url'                  => get_option( 'bs_seo_global_org_url', '' ),
			'org_legal_name'          => get_option( 'bs_seo_global_org_legal_name', '' ),
			'org_founding_date'       => get_option( 'bs_seo_global_org_founding_date', '' ),
			'org_slogan'              => get_option( 'bs_seo_global_org_slogan', '' ),
			'org_tax_id'              => get_option( 'bs_seo_global_org_tax_id', '' ),
			'org_area_served'         => get_option( 'bs_seo_global_org_area_served', '' ),
			'org_number_of_employees' => get_option( 'bs_seo_global_org_number_of_employees', '' ),
			'person_job_title'        => get_option( 'bs_seo_global_person_job_title', '' ),
			'person_works_for'        => get_option( 'bs_seo_global_person_works_for', '' ),
			'person_birth_date'       => get_option( 'bs_seo_global_person_birth_date', '' ),
			'person_gender'           => get_option( 'bs_seo_global_person_gender', '' ),
			'person_nationality'      => get_option( 'bs_seo_global_person_nationality', '' ),
			'person_knows_about'      => get_option( 'bs_seo_global_person_knows_about', '' ),
			'person_alumni_of'        => get_option( 'bs_seo_global_person_alumni_of', '' ),
			/* Social */
			'og_image'                => get_option( 'bs_seo_global_default_og_image', '' ),
			'og_sitename'             => get_option( 'bs_seo_global_og_site_name', '' ),
			'facebook_app_id'         => get_option( 'bs_seo_global_facebook_app_id', '' ),
			'facebook_admins'         => get_option( 'bs_seo_global_facebook_admins', '' ),
			'facebook_page'           => get_option( 'bs_seo_global_facebook_page', '' ),
			'twitter_username'        => get_option( 'bs_seo_global_twitter_username', '' ),
			'twitter_card_type'       => get_option( 'bs_seo_global_default_twitter_card', '' ),
			'pinterest_verify'        => get_option( 'bs_seo_global_pinterest_verify', '' ),
			'social_profiles'         => get_option( 'bs_seo_global_social_profiles', '' ),
			/* Breadcrumbs */
			'breadcrumbs_enabled'     => get_option( 'bs_seo_global_breadcrumb_enabled', '' ),
			'breadcrumbs_separator'   => get_option( 'bs_seo_global_breadcrumb_separator', '' ),
			'breadcrumbs_home_label'  => get_option( 'bs_seo_global_breadcrumb_home_label', '' ),
			'breadcrumbs_pages'       => get_option( 'bs_seo_global_breadcrumb_show_on_pages', '' ),
			'breadcrumbs_posts'       => get_option( 'bs_seo_global_breadcrumb_show_on_posts', '' ),
			/* Sitemap */
			'sitemap_enabled'         => get_option( 'bs_seo_sitemap_enabled', 'on' ),
			'sitemap_excluded'        => get_option( 'bs_seo_sitemap_excluded', '' ),
			'sitemap_post_types'      => get_option( 'bs_seo_sitemap_post_types', '' ),
			/* LLMs */
			'llms_enabled'            => get_option( 'bs_seo_llms_enabled', 'on' ),
			'llms_content'            => get_option( LlmsTxt::CONTENT_OPTION, '' ),
		);
	}
}
