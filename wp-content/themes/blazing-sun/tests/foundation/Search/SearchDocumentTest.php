<?php
/**
 * What the search index stores for a post: bs_translate() expressions are
 * resolved in the post's own language before the text is indexed.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Search;

use BlazingSun\Multilang\Translator;
use BlazingSun\Search\SearchIndexer;
use PHPUnit\Framework\TestCase;

final class SearchDocumentTest extends TestCase {

	private string $log_file = '';

	protected function setUp(): void {
		Translator::clear_cache();
		$GLOBALS['bs_test_posts']     = array();
		$GLOBALS['bs_test_post_meta'] = array();
		$this->log_file               = (string) tempnam( sys_get_temp_dir(), 'bs-search-log' );
		ini_set( 'error_log', $this->log_file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- capture error_log() output in the test.
	}

	protected function tearDown(): void {
		ini_restore( 'error_log' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_ini_restore -- undo the capture from setUp().
		if ( is_file( $this->log_file ) ) {
			unlink( $this->log_file );
		}
	}

	private function log(): string {
		return (string) file_get_contents( $this->log_file );
	}

	public function test_expression_with_params_and_named_plural_form_is_resolved(): void {
		$text = SearchIndexer::resolve_translations( "Hi bs_translate('EMAIL', {\"name\":\"miler\"},'zero') there", new Translator( 'en' ), 21 );

		$this->assertSame( 'Hi miler email zero en there', $text );
	}

	public function test_numeric_count_picks_the_plural_form_of_the_language(): void {
		$text = SearchIndexer::resolve_translations( "bs_translate('EMAIL', {\"name\":\"Ana\"}, 1)", new Translator( 'en' ), 21 );

		$this->assertSame( 'Ana email one en', $text );
	}

	public function test_each_language_gets_its_own_translation(): void {
		$source = "bs_translate('FILTER_POST')";

		$this->assertSame( 'Filter Posts', SearchIndexer::resolve_translations( $source, new Translator( 'en' ), 1 ) );
		$this->assertSame( 'Filtriraj postove', SearchIndexer::resolve_translations( $source, new Translator( 'sr' ), 2 ) );
	}

	public function test_malformed_expression_is_logged_and_left_out_while_the_rest_is_indexed(): void {
		$text = SearchIndexer::resolve_translations( "Coffee bs_translate('EMAIL', {\"name\": and bs_translate('FILTER_POST') more", new Translator( 'en' ), 77 );

		$this->assertStringNotContainsString( 'bs_translate(', $text );
		$this->assertStringContainsString( 'Coffee', $text );
		$this->assertStringContainsString( 'more', $text );
		$this->assertStringContainsString( 'post 77', $this->log() );
	}

	public function test_text_without_expressions_is_unchanged(): void {
		$text = SearchIndexer::resolve_translations( 'Plain kafa text', new Translator( 'en' ), 3 );

		$this->assertSame( 'Plain kafa text', $text );
		$this->assertSame( '', $this->log() );
	}

	public function test_document_uses_the_language_of_the_post_not_of_the_request(): void {
		$GLOBALS['bs_test_posts'][1432]     = $this->post( 1432, "<!-- wp:paragraph --><p>bs_translate('FILTER_POST')</p><!-- /wp:paragraph -->" );
		$GLOBALS['bs_test_post_meta'][1432] = array( 'bs_language' => 'sr' );

		$doc = SearchIndexer::build_document( 1432 );

		$this->assertIsArray( $doc );
		$this->assertSame( 'sr', $doc['language'] );
		$this->assertSame( 'Filtriraj postove', $doc['content_text'] );
		$this->assertSame( 'Title 6', $doc['title'] );
		$this->assertSame( 'Filtriraj postove', $doc['excerpt'] );
	}

	public function test_document_resolves_title_and_manual_excerpt_too(): void {
		$GLOBALS['bs_test_posts'][21]               = $this->post( 21, 'Body' );
		$GLOBALS['bs_test_posts'][21]->post_title   = "bs_translate('FILTER_POST') 6";
		$GLOBALS['bs_test_posts'][21]->post_excerpt = "<b>bs_translate('EMAIL', {\"name\":\"miler\"},'zero')</b>";
		$GLOBALS['bs_test_post_meta'][21]           = array( 'bs_language' => 'en' );

		$doc = SearchIndexer::build_document( 21 );

		$this->assertSame( 'Filter Posts 6', $doc['title'] );
		$this->assertSame( 'miler email zero en', $doc['excerpt'] );
	}

	public function test_unpublished_or_foreign_types_give_no_document(): void {
		$GLOBALS['bs_test_posts'][5]              = $this->post( 5, 'x' );
		$GLOBALS['bs_test_posts'][5]->post_status = 'draft';
		$GLOBALS['bs_test_posts'][6]              = $this->post( 6, 'x' );
		$GLOBALS['bs_test_posts'][6]->post_type   = 'attachment';

		$this->assertNull( SearchIndexer::build_document( 5 ) );
		$this->assertNull( SearchIndexer::build_document( 6 ) );
		$this->assertNull( SearchIndexer::build_document( 999 ) );
	}

	private function post( int $id, string $content ): object {
		return (object) array(
			'ID'           => $id,
			'post_title'   => 'Title 6',
			'post_content' => $content,
			'post_excerpt' => '',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_name'    => 'title-6',
		);
	}
}
