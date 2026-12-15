<?php
/**
 * Schema.org data of the author and the fact checker.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

use BlazingSun\Authors\Model\Author;
use BlazingSun\Authors\Service\SchemaService;
use PHPUnit\Framework\TestCase;

/**
 * Covers SchemaService.
 */
final class SchemaServiceTest extends TestCase {

	private SchemaService $schema;
	private Author $author;
	private Author $checker;

	protected function setUp(): void {
		$GLOBALS['bs_authors_test_posts'] = array();
		bs_authors_test_add_author(
			1,
			'Jack Campion',
			array(
				'job_title'   => 'Casino Editor',
				'description' => 'Tests casinos.',
				'socials'     => array( 'linkedin' => 'https://linkedin.com/in/jack' ),
				'expertise'   => array( 'Slots' ),
			)
		);
		bs_authors_test_add_author( 2, 'Lucy Wynne', array( 'roles' => array( 'fact_checker' ) ) );
		$this->schema  = new SchemaService();
		$this->author  = Author::find( 1 );
		$this->checker = Author::find( 2 );
	}

	public function test_person_has_only_the_fields_that_are_filled_in(): void {
		$this->assertSame(
			array(
				'@type'       => 'Person',
				'@id'         => 'https://example.com/authors/1/#person',
				'name'        => 'Jack Campion',
				'url'         => 'https://example.com/authors/1/',
				'jobTitle'    => 'Casino Editor',
				'description' => 'Tests casinos.',
				'sameAs'      => array( 'https://linkedin.com/in/jack' ),
				'knowsAbout'  => array( 'Slots' ),
			),
			$this->schema->person( $this->author )
		);
		$this->assertSame( array( '@type', '@id', 'name', 'url' ), array_keys( $this->schema->person( $this->checker ) ) );
	}

	public function test_article_gets_the_author_and_the_web_page_the_fact_checker(): void {
		$graph = $this->schema->apply(
			array(
				array( '@type' => 'Organization' ),
				array( '@type' => 'WebPage' ),
				array(
					'@type'  => 'BlogPosting',
					'author' => array( '@id' => 'https://example.com/#organization' ),
				),
			),
			$this->author,
			$this->checker
		);

		$this->assertArrayNotHasKey( 'author', $graph[0] );
		$this->assertArrayNotHasKey( 'author', $graph[1] );
		$this->assertSame( array( '@id' => 'https://example.com/authors/2/#person' ), $graph[1]['reviewedBy'] );
		$this->assertSame( array( '@id' => 'https://example.com/authors/1/#person' ), $graph[2]['author'] );
		$this->assertSame( array( 'Jack Campion', 'Lucy Wynne' ), array( $graph[3]['name'], $graph[4]['name'] ) );
	}

	public function test_a_page_without_an_article_carries_the_author_itself(): void {
		$graph = $this->schema->apply( array( array( '@type' => 'AboutPage' ) ), $this->author, null );

		$this->assertSame( array( '@id' => 'https://example.com/authors/1/#person' ), $graph[0]['author'] );
		$this->assertArrayNotHasKey( 'reviewedBy', $graph[0] );
		$this->assertCount( 2, $graph );
	}

	public function test_one_person_in_both_roles_is_described_once(): void {
		$graph = $this->schema->apply( array( array( '@type' => 'WebPage' ) ), $this->author, $this->author );

		$this->assertCount( 2, $graph );
		$this->assertSame( $graph[0]['author'], $graph[0]['reviewedBy'] );
	}

	public function test_without_people_the_graph_is_unchanged(): void {
		$graph = array( array( '@type' => 'WebPage' ) );

		$this->assertSame( $graph, $this->schema->apply( $graph, null, null ) );
	}

	public function test_standalone_graph_describes_the_page(): void {
		$graph = $this->schema->standalone( 'https://example.com/a/', 'A page', $this->author, $this->checker );

		$this->assertSame( 'WebPage', $graph[0]['@type'] );
		$this->assertSame( 'A page', $graph[0]['name'] );
		$this->assertArrayHasKey( 'author', $graph[0] );
		$this->assertArrayHasKey( 'reviewedBy', $graph[0] );
		$this->assertCount( 3, $graph );
	}
}
