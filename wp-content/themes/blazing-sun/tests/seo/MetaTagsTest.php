<?php
/**
 * Tests for MetaTags trait output.
 *
 * @package BlazingSun\Tests\Seo
 */

namespace BlazingSun\Tests\Seo;

use BlazingSun\Seo\SeoService;

class MetaTagsTest extends SeoTestCase {

	/** @var SeoService */
	private $service;

	protected function setUp(): void {
		parent::setUp();

		/* Reset singleton for clean test */
		$ref  = new \ReflectionClass( SeoService::class );
		$prop = $ref->getProperty( 'instance' );
		$prop->setValue( null, null );

		$this->service = SeoService::instance();

		/* Simulate singular context */
		$GLOBALS['bs_test_options']['_is_singular']     = true;
		$GLOBALS['bs_test_options']['_current_post_id'] = 1;
	}

	protected function tearDown(): void {
		$GLOBALS['bs_test_filters'] = array();
		parent::tearDown();
	}

	/**
	 * A page that is not a post (a BS Store page) answers the bs_seo_meta_<field> filters.
	 *
	 * @param array<string,string> $values Field => value.
	 */
	private function filterSeoMeta( array $values ): void {
		$GLOBALS['bs_test_options']['_is_singular'] = false;
		foreach ( $values as $field => $value ) {
			$GLOBALS['bs_test_filters'][ 'bs_seo_meta_' . $field ] = array( static fn( $current ) => $value );
		}
	}

	public function test_non_post_page_gives_its_description(): void {
		$this->filterSeoMeta( array( 'description' => 'Red boots for rain.' ) );

		ob_start();
		$this->service->output_meta_tags();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'content="Red boots for rain."', $output );
	}

	public function test_non_post_page_gives_its_canonical(): void {
		$this->filterSeoMeta( array( 'canonical' => 'https://example.com/shop/boots/' ) );

		ob_start();
		$this->service->output_canonical();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<link rel="canonical" href="https://example.com/shop/boots/">', $output );
	}

	public function test_non_post_page_without_canonical_prints_none(): void {
		$GLOBALS['bs_test_options']['_is_singular'] = false;

		ob_start();
		$this->service->output_canonical();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	public function test_non_post_page_gives_its_open_graph(): void {
		$this->filterSeoMeta(
			array(
				'canonical' => 'https://example.com/shop/red-boot/',
				'og_title'  => 'Red boot',
				'og_type'   => 'product',
			)
		);

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<meta property="og:url" content="https://example.com/shop/red-boot/">', $output );
		$this->assertStringContainsString( '<meta property="og:title" content="Red boot">', $output );
		$this->assertStringContainsString( '<meta property="og:type" content="product">', $output );
	}

	public function test_website_schema_keeps_the_site_description(): void {
		update_option( 'bs_seo_global_description', 'Site description' );
		$this->filterSeoMeta( array( 'description' => 'Red boots for rain.' ) );

		$schema = $this->service->build_website_schema();

		$this->assertSame( 'Site description', $schema['description'] );
	}

	public function test_filter_title_parts_with_custom_title(): void {
		$this->createPost( 1, 'Original Title' );
		$this->setPostMeta( 1, 'bs_seo_title', 'Custom SEO Title' );

		$parts  = array(
			'title' => 'Original Title',
			'site'  => 'My Site',
		);
		$result = $this->service->filter_title_parts( $parts );

		$this->assertSame( 'Custom SEO Title', $result['title'] );
		$this->assertArrayNotHasKey( 'site', $result );
	}

	public function test_filter_title_parts_with_template_placeholders(): void {
		$this->createPost( 1, 'About Us' );
		$this->setPostMeta( 1, 'bs_seo_title', '%%title%% %%sep%% %%sitename%%' );
		$GLOBALS['bs_test_options']['blogname'] = 'My Site';

		$parts  = array(
			'title' => 'About Us',
			'site'  => 'My Site',
		);
		$result = $this->service->filter_title_parts( $parts );

		$this->assertSame( 'About Us - My Site', $result['title'] );
	}

	public function test_filter_title_parts_no_change_when_no_meta(): void {
		$this->createPost( 1, 'Original Title' );

		$parts  = array(
			'title' => 'Original Title',
			'site'  => 'My Site',
		);
		$result = $this->service->filter_title_parts( $parts );

		$this->assertSame( 'Original Title', $result['title'] );
		$this->assertSame( 'My Site', $result['site'] );
	}

	public function test_filter_title_separator_with_custom(): void {
		update_option( 'bs_seo_global_title_separator', '|' );

		$result = $this->service->filter_title_separator( '-' );
		$this->assertSame( '|', $result );
	}

	public function test_filter_title_separator_defaults(): void {
		$result = $this->service->filter_title_separator( '-' );
		$this->assertSame( '-', $result );
	}

	public function test_output_meta_tags_with_description(): void {
		$this->createPost( 1, 'Test Page' );
		$this->setPostMeta( 1, 'bs_seo_description', 'A custom meta description for testing.' );

		ob_start();
		$this->service->output_meta_tags();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'name="description"', $output );
		$this->assertStringContainsString( 'A custom meta description for testing.', $output );
	}

	public function test_output_meta_tags_with_keywords(): void {
		$this->createPost( 1, 'Test Page' );
		$this->setPostMeta( 1, 'bs_seo_keywords', 'seo, testing, WordPress' );

		ob_start();
		$this->service->output_meta_tags();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'name="keywords"', $output );
		$this->assertStringContainsString( 'seo, testing, WordPress', $output );
	}

	public function test_output_robots_meta_noindex(): void {
		$this->createPost( 1, 'Test Page' );
		$this->setPostMeta( 1, 'bs_seo_robots_index', 'noindex' );

		ob_start();
		$this->service->output_robots_meta();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'name="robots"', $output );
		$this->assertStringContainsString( 'noindex', $output );
	}

	public function test_output_robots_meta_noindex_nofollow(): void {
		$this->createPost( 1, 'Test Page' );
		$this->setPostMeta( 1, 'bs_seo_robots_index', 'noindex' );
		$this->setPostMeta( 1, 'bs_seo_robots_follow', 'nofollow' );

		ob_start();
		$this->service->output_robots_meta();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'noindex, nofollow', $output );
	}

	public function test_output_robots_meta_no_output_when_empty(): void {
		$this->createPost( 1, 'Test Page' );

		ob_start();
		$this->service->output_robots_meta();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	public function test_output_open_graph_tags(): void {
		$this->createPost( 1, 'OG Test Page' );
		$this->setPostMeta( 1, 'bs_seo_og_title', 'Custom OG Title' );
		$this->setPostMeta( 1, 'bs_seo_og_description', 'Custom OG Description' );
		$GLOBALS['bs_test_options']['blogname'] = 'Test Site';

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'og:locale', $output );
		$this->assertStringContainsString( 'og:type', $output );
		$this->assertStringContainsString( 'og:title', $output );
		$this->assertStringContainsString( 'Custom OG Title', $output );
		$this->assertStringContainsString( 'og:description', $output );
		$this->assertStringContainsString( 'Custom OG Description', $output );
		$this->assertStringContainsString( 'og:site_name', $output );
	}

	public function test_open_graph_uses_default_image_when_missing(): void {
		$this->createPost( 1, 'OG Default Image' );
		update_option( 'bs_seo_global_default_og_image', 'https://example.com/default-og.jpg' );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'og:image', $output );
		$this->assertStringContainsString( 'https://example.com/default-og.jpg', $output );
	}

	public function test_open_graph_uses_site_logo_when_no_default(): void {
		$this->createPost( 1, 'OG Logo Image' );
		$GLOBALS['bs_test_options']['theme_mod_custom_logo'] = 42;
		$GLOBALS['bs_test_options']['_attachment_urls'][42]  = 'https://example.com/logo.png';

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'og:image', $output );
		$this->assertStringContainsString( 'https://example.com/logo.png', $output );
	}

	public function test_output_open_graph_facebook_meta(): void {
		$this->createPost( 1, 'FB Test Page' );
		update_option( 'bs_seo_global_facebook_app_id', '123456789' );
		update_option( 'bs_seo_global_facebook_admins', '111, 222 333' );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'fb:app_id', $output );
		$this->assertStringContainsString( '123456789', $output );
		$this->assertStringContainsString( 'fb:admins', $output );
		$this->assertStringContainsString( '111', $output );
		$this->assertStringContainsString( '222', $output );
		$this->assertStringContainsString( '333', $output );
	}

	public function test_output_twitter_cards(): void {
		$this->createPost( 1, 'Twitter Test' );
		$this->setPostMeta( 1, 'bs_seo_twitter_title', 'Twitter Title' );
		$this->setPostMeta( 1, 'bs_seo_twitter_description', 'Twitter Desc' );
		update_option( 'bs_seo_global_twitter_username', 'testuser' );

		ob_start();
		$this->service->output_twitter_cards();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'twitter:card', $output );
		$this->assertStringContainsString( 'twitter:site', $output );
		$this->assertStringContainsString( '@testuser', $output );
		$this->assertStringContainsString( 'Twitter Title', $output );
		$this->assertStringContainsString( 'Twitter Desc', $output );
	}

	public function test_twitter_uses_default_image_when_missing(): void {
		$this->createPost( 1, 'Twitter Default Image' );
		update_option( 'bs_seo_global_default_og_image', 'https://example.com/default-og.jpg' );

		ob_start();
		$this->service->output_twitter_cards();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'twitter:image', $output );
		$this->assertStringContainsString( 'https://example.com/default-og.jpg', $output );
	}

	public function test_output_pinterest_with_verification(): void {
		update_option( 'bs_seo_global_pinterest_verify', 'abc123def' );

		ob_start();
		$this->service->output_pinterest();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'p:domain_verify', $output );
		$this->assertStringContainsString( 'abc123def', $output );
	}

	public function test_output_pinterest_empty_when_not_set(): void {
		ob_start();
		$this->service->output_pinterest();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	/* ── OG type auto-detection ──────────────────────────── */

	public function test_og_type_auto_detects_article_for_posts(): void {
		$this->createPost( 1, 'Blog Post', 'Content here.', 'post' );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'og:type', $output );
		$this->assertStringContainsString( 'content="article"', $output );
	}

	public function test_og_type_auto_detects_website_for_pages(): void {
		$this->createPost( 1, 'About Page', 'Content here.', 'page' );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'og:type', $output );
		$this->assertStringContainsString( 'content="website"', $output );
	}

	/* ── article:author, article:section, article:tag ──── */

	public function test_og_outputs_article_author_for_posts(): void {
		$this->createPost( 1, 'Author Post', 'Content here.', 'post' );
		$GLOBALS['bs_test_options']['_author_name'] = 'Jane Smith';

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'article:author', $output );
		$this->assertStringContainsString( 'Jane Smith', $output );
	}

	public function test_og_outputs_article_publisher_for_posts(): void {
		$this->createPost( 1, 'Publisher Post', 'Content here.', 'post' );
		update_option( 'bs_seo_global_facebook_page', 'https://facebook.com/testpage' );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'article:publisher', $output );
		$this->assertStringContainsString( 'https://facebook.com/testpage', $output );
	}

	public function test_og_outputs_article_section_for_posts(): void {
		$this->createPost( 1, 'Categorized Post', 'Content here.', 'post' );

		$cat       = new \stdClass();
		$cat->name = 'Technology';
		$GLOBALS['bs_test_options']['_post_categories'][1] = array( $cat );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'article:section', $output );
		$this->assertStringContainsString( 'Technology', $output );
	}

	public function test_og_outputs_article_tags_for_posts(): void {
		$this->createPost( 1, 'Tagged Post', 'Content here.', 'post' );

		$tag1                                        = new \stdClass();
		$tag1->name                                  = 'PHP';
		$tag2                                        = new \stdClass();
		$tag2->name                                  = 'WordPress';
		$GLOBALS['bs_test_options']['_post_tags'][1] = array( $tag1, $tag2 );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'article:tag', $output );
		$this->assertStringContainsString( 'PHP', $output );
		$this->assertStringContainsString( 'WordPress', $output );
	}

	public function test_og_no_article_meta_for_pages(): void {
		$this->createPost( 1, 'Regular Page', 'Content here.', 'page' );

		ob_start();
		$this->service->output_open_graph();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'article:published_time', $output );
		$this->assertStringNotContainsString( 'article:author', $output );
	}

	/* ── Schema auto-detection ───────────────────────────── */

	public function test_schema_auto_detects_article_for_posts(): void {
		$this->createPost( 1, 'Blog Post', 'Word count content for testing.', 'post' );

		ob_start();
		$this->service->output_schema_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( '"@type":"Article"', str_replace( ' ', '', $output ) );
	}

	public function test_schema_auto_detects_webpage_for_pages(): void {
		$this->createPost( 1, 'About Us', '', 'page' );

		ob_start();
		$this->service->output_schema_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( '"@type":"WebPage"', str_replace( ' ', '', $output ) );
	}

	public function test_schema_article_includes_headline(): void {
		$this->createPost( 1, 'My Headline', 'Some content.', 'post' );

		ob_start();
		$this->service->output_schema_graph();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'headline', $output );
		$this->assertStringContainsString( 'My Headline', $output );
	}

	public function test_schema_respects_manual_override(): void {
		$this->createPost( 1, 'FAQ Page', 'Content.', 'page' );
		$this->setPostMeta( 1, 'bs_seo_schema_type', 'FAQPage' );

		ob_start();
		$this->service->output_schema_graph();
		$output = ob_get_clean();

		/* Manual override adds the chosen type as a sibling node in the
			graph alongside the baseline Organization/WebSite/WebPage.
			Schema.org accepts multiple page-type nodes per document so we
			just verify the user-chosen type is present. */
		$this->assertStringContainsString( '"FAQPage"', $output );
	}
}
