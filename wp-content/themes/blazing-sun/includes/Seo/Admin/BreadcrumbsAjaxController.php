<?php
/**
 * BreadcrumbsAjaxController — save handler for the Breadcrumbs admin tab.
 *
 * Load is covered by GlobalAjaxController::load (unified bundle).
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

final class BreadcrumbsAjaxController {

	private const FIELD_MAP = array(
		'breadcrumbs_enabled'    => 'breadcrumb_enabled',
		'breadcrumbs_separator'  => 'breadcrumb_separator',
		'breadcrumbs_home_label' => 'breadcrumb_home_label',
		'breadcrumbs_pages'      => 'breadcrumb_show_on_pages',
		'breadcrumbs_posts'      => 'breadcrumb_show_on_posts',
	);

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$count = 0;
		foreach ( self::FIELD_MAP as $js_key => $option_suffix ) {
			if ( $count >= 10 ) {
				break;
			}
			++$count;
			update_option( 'bs_seo_global_' . $option_suffix, $this->parser->string( $input, $js_key ) );
		}

		wp_send_json_success( array( 'message' => __( 'Breadcrumb settings saved.', 'blazing-sun' ) ) );
	}
}
