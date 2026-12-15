<?php
/**
 * Robots.txt Manager
 *
 * Allows editing robots.txt content via the SEO admin panel.
 * Hooks into WordPress's robots_txt filter to serve custom content.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Seo;

class RobotsTxt {

	/** @var string Option key for stored robots.txt content. */
	const CONTENT_OPTION = 'bs_seo_robots_txt_content';

	/**
	 * Boot the robots.txt filter.
	 *
	 * @return void
	 */
	public static function boot() {
		assert( function_exists( 'add_filter' ), 'add_filter must exist' );

		add_filter( 'robots_txt', array( self::class, 'filter_robots_txt' ), 999 );
	}

	/**
	 * Filter the robots.txt output.
	 *
	 * If custom content is stored, replace WordPress default entirely.
	 *
	 * The filter signature is ($output, $is_public) — we declare only $output
	 * because PHP tolerates extra args from the caller. This keeps the unused
	 * second argument out of the function body without a phpcs:ignore.
	 *
	 * @param string $output Default robots.txt output.
	 * @return string
	 */
	public static function filter_robots_txt( $output ) {
		$custom = get_option( self::CONTENT_OPTION, '' );

		if ( '' !== $custom ) {
			return $custom;
		}

		return $output;
	}

	/**
	 * Get the default robots.txt content for a new site.
	 *
	 * @return string
	 */
	public static function get_default() {
		$sitemap_url = home_url( '/sitemap_index.xml' );

		$lines   = array();
		$lines[] = 'User-agent: *';
		$lines[] = 'Allow: /';
		$lines[] = '';
		$lines[] = 'Disallow: /wp-admin/';
		$lines[] = 'Allow: /wp-admin/admin-ajax.php';
		$lines[] = '';
		$lines[] = 'Sitemap: ' . $sitemap_url;

		return implode( "\n", $lines );
	}
}
