<?php
/**
 * Elasticsearch requests built by the backend and responses it reads.
 * No network: only the pure request/response parts are exercised.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Search;

use BlazingSun\Search\Engine\ElasticsearchBackend;
use BlazingSun\Search\EngineSettings;
use PHPUnit\Framework\TestCase;

final class ElasticsearchBackendTest extends TestCase {

	private function backend( array $languages = array( 'sr', 'en' ) ): ElasticsearchBackend {
		$settings = new EngineSettings(
			array(
				'engine'     => EngineSettings::ELASTICSEARCH,
				'url'        => 'http://elasticsearch:9200',
				'index_name' => 'bs-test',
			)
		);
		return new ElasticsearchBackend( $settings, $languages );
	}

	public function test_index_definition_has_one_sub_field_per_site_language(): void {
		$definition = $this->backend()->index_definition();
		$title      = $definition['mappings']['properties']['title'];

		$this->assertSame( 'bs_folded', $title['analyzer'] );
		$this->assertSame( 'serbian', $title['fields']['sr']['analyzer'] );
		$this->assertSame( 'english', $title['fields']['en']['analyzer'] );
		$this->assertSame( array( 'lowercase', 'asciifolding' ), $definition['settings']['analysis']['analyzer']['bs_folded']['filter'] );
		$this->assertSame( 'keyword', $definition['mappings']['properties']['language']['type'] );
		$this->assertSame( 0, $definition['settings']['number_of_replicas'] );
	}

	public function test_language_without_a_built_in_analyzer_only_uses_the_folded_field(): void {
		$title = $this->backend( array( 'xx', 'en' ) )->index_definition()['mappings']['properties']['title'];

		$this->assertArrayNotHasKey( 'xx', $title['fields'] );
		$this->assertArrayHasKey( 'en', $title['fields'] );
	}

	public function test_search_body_boosts_title_is_fuzzy_and_applies_filters(): void {
		$body = $this->backend()->search_body(
			'kafa',
			array(
				'limit'       => 10,
				'offset'      => 20,
				'language'    => 'sr',
				'post_types'  => array( 'page' ),
				'exclude_ids' => array( 4, 9 ),
			)
		);

		$match = $body['query']['bool']['must']['multi_match'];
		$this->assertSame( 'kafa', $match['query'] );
		$this->assertSame( 'AUTO', $match['fuzziness'] );
		$this->assertContains( 'title^3', $match['fields'] );
		$this->assertContains( 'title.sr^3', $match['fields'] );
		$this->assertContains( 'content.en', $match['fields'] );
		$this->assertSame( 10, $body['size'] );
		$this->assertSame( 20, $body['from'] );
		$this->assertSame( array( 'term' => array( 'language' => 'sr' ) ), $body['query']['bool']['filter'][0] );
		$this->assertSame( array( 'terms' => array( 'post_type' => array( 'page' ) ) ), $body['query']['bool']['filter'][1] );
		$this->assertSame( array( 'ids' => array( 'values' => array( '4', '9' ) ) ), $body['query']['bool']['must_not'][0] );
	}

	public function test_search_body_without_filters_has_none(): void {
		$body = $this->backend()->search_body( 'title 6', array( 'limit' => 5 ) );

		$this->assertSame( array(), $body['query']['bool']['filter'] );
		$this->assertSame( array(), $body['query']['bool']['must_not'] );
		$this->assertSame( 0, $body['from'] );
	}

	public function test_bulk_payload_is_ndjson_with_one_action_per_document(): void {
		$payload = $this->backend()->bulk_payload(
			array(
				array(
					'post_id'      => 21,
					'title'        => 'Title 6',
					'excerpt'      => 'e',
					'content_text' => 'Šta je kafa',
					'post_type'    => 'page',
					'language'     => 'en',
					'url'          => 'https://example.com/',
				),
			)
		);
		$lines   = explode( "\n", $payload );

		$this->assertSame( '{"index":{"_index":"bs-test","_id":"21"}}', $lines[0] );
		$this->assertSame( 'Šta je kafa', json_decode( $lines[1], true )['content'] );
		$this->assertSame( '', $lines[2], 'NDJSON ends with a newline' );
	}

	public function test_parse_hits_returns_ids_with_scores_relative_to_the_best(): void {
		$response = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/es-search-response.json' ), true );

		$this->assertSame(
			array(
				1432 => 1.0,
				21   => 0.5,
			),
			$this->backend()->parse_hits( $response )
		);
	}

	public function test_parse_hits_rejects_an_error_response(): void {
		$this->assertNull( $this->backend()->parse_hits( array( 'error' => array( 'type' => 'index_not_found_exception' ) ) ) );
		$this->assertSame(
			array(),
			$this->backend()->parse_hits(
				array(
					'hits' => array(
						'max_score' => null,
						'hits'      => array(),
					),
				)
			)
		);
	}
}
