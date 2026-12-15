<?php
/**
 * Schema.org data of the author and the fact checker.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Service;

use BlazingSun\Authors\Model\Author;

/**
 * Ties a page to its people in JSON-LD: the article (or, without one, the web
 * page) gets `author`, the web page gets `reviewedBy` — schema.org's property
 * for whoever checked a page for accuracy — and each person is a Person node.
 */
final class SchemaService {

	/**
	 * Person node; only the fields that are filled in.
	 *
	 * @param Author $author Author or fact checker.
	 * @return array<string,mixed>
	 */
	public function person( Author $author ): array {
		$person = array(
			'@type' => 'Person',
			'@id'   => $this->id( $author ),
			'name'  => $author->get_name(),
			'url'   => $author->get_url(),
		);

		$optional = array(
			'jobTitle'    => $author->get_job_title(),
			'description' => $author->get_description(),
			'image'       => $author->get_image(),
			'sameAs'      => array_values( $author->get_socials() ),
			'knowsAbout'  => $author->get_expertise(),
		);

		return $person + array_filter( $optional, static fn( $value ): bool => '' !== $value && array() !== $value );
	}

	/**
	 * Adds the people to an existing JSON-LD graph (the theme's).
	 *
	 * @param array<int,mixed> $graph        Graph nodes.
	 * @param Author|null      $author       Author of the page.
	 * @param Author|null      $fact_checker Fact checker of the page.
	 * @return array<int,mixed>
	 */
	public function apply( array $graph, ?Author $author, ?Author $fact_checker ): array {
		if ( null === $author && null === $fact_checker ) {
			return $graph;
		}

		$has_article = false;
		foreach ( $graph as $node ) {
			$has_article = $has_article || ( is_array( $node ) && $this->is_article( $node ) );
		}

		foreach ( $graph as $index => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$is_page = $this->is_web_page( $node );
			if ( null !== $author && ( $this->is_article( $node ) || ( $is_page && ! $has_article ) ) ) {
				$graph[ $index ]['author'] = array( '@id' => $this->id( $author ) );
			}
			if ( null !== $fact_checker && $is_page ) {
				$graph[ $index ]['reviewedBy'] = array( '@id' => $this->id( $fact_checker ) );
			}
		}

		return array_merge( $graph, $this->people( $author, $fact_checker ) );
	}

	/**
	 * A complete small graph for sites whose theme prints no JSON-LD of its own.
	 *
	 * @param string      $url          Address of the page.
	 * @param string      $title        Title of the page.
	 * @param Author|null $author       Author of the page.
	 * @param Author|null $fact_checker Fact checker of the page.
	 * @return array<int,mixed>
	 */
	public function standalone( string $url, string $title, ?Author $author, ?Author $fact_checker ): array {
		return $this->apply(
			array(
				array(
					'@type' => 'WebPage',
					'@id'   => $url . '#webpage',
					'url'   => $url,
					'name'  => $title,
				),
			),
			$author,
			$fact_checker
		);
	}

	/**
	 * Person nodes, one per person.
	 *
	 * @param Author|null $author       Author.
	 * @param Author|null $fact_checker Fact checker.
	 * @return list<array<string,mixed>>
	 */
	private function people( ?Author $author, ?Author $fact_checker ): array {
		$people = array();
		foreach ( array( $author, $fact_checker ) as $person ) {
			if ( null !== $person ) {
				$people[ $person->get_id() ] = $this->person( $person );
			}
		}

		return array_values( $people );
	}

	/**
	 * The @id other nodes point to.
	 *
	 * @param Author $author Person.
	 */
	private function id( Author $author ): string {
		return $author->get_url() . '#person';
	}

	/**
	 * Article, BlogPosting, NewsArticle, …
	 *
	 * @param array<mixed> $node Graph node.
	 */
	private function is_article( array $node ): bool {
		foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
			if ( is_string( $type ) && ( str_ends_with( $type, 'Article' ) || str_ends_with( $type, 'Posting' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * WebPage, AboutPage, CollectionPage, …
	 *
	 * @param array<mixed> $node Graph node.
	 */
	private function is_web_page( array $node ): bool {
		foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
			if ( is_string( $type ) && str_ends_with( $type, 'Page' ) ) {
				return true;
			}
		}

		return false;
	}
}
