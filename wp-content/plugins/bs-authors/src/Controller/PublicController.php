<?php
/**
 * Public site: the author and the fact checker in the page's schema.org data.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Controller;

use BlazingSun\Authors\Service\AuthorshipService;
use BlazingSun\Authors\Service\SchemaService;

/**
 * With the Blazing Sun theme the people are added to the theme's JSON-LD graph
 * (filter `bs_schema_graph`); with another theme the plugin prints a small graph of its own.
 */
final class PublicController {

	/**
	 * True once the theme's graph has passed through add_to_graph().
	 *
	 * @var bool
	 */
	private bool $in_theme_graph = false;

	/**
	 * Constructor.
	 *
	 * @param AuthorshipService $authorship Who wrote and who checked a page.
	 * @param SchemaService     $schema     Builds the schema.org data.
	 */
	public function __construct(
		private readonly AuthorshipService $authorship,
		private readonly SchemaService $schema
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'bs_schema_graph', array( $this, 'add_to_graph' ) );
		// After the theme's graph (wp_head, priority 5).
		add_action( 'wp_head', array( $this, 'print_own_graph' ), 20 );
	}

	/**
	 * Adds the people of the current page to the theme's graph.
	 *
	 * @param mixed $graph Graph nodes.
	 * @return mixed
	 */
	public function add_to_graph( $graph ) {
		$this->in_theme_graph = true;
		if ( ! is_array( $graph ) || ! is_singular() ) {
			return $graph;
		}
		$post_id = (int) get_queried_object_id();

		return $this->schema->apply( $graph, $this->authorship->author( $post_id ), $this->authorship->fact_checker( $post_id ) );
	}

	/**
	 * Prints the plugin's own graph when the theme has none.
	 */
	public function print_own_graph(): void {
		if ( $this->in_theme_graph || ! is_singular() ) {
			return;
		}
		$post_id      = (int) get_queried_object_id();
		$author       = $this->authorship->author( $post_id );
		$fact_checker = $this->authorship->fact_checker( $post_id );
		if ( null === $author && null === $fact_checker ) {
			return;
		}

		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $this->schema->standalone( (string) get_permalink( $post_id ), get_the_title( $post_id ), $author, $fact_checker ),
			),
			JSON_HEX_TAG | JSON_UNESCAPED_UNICODE
		);
		if ( false === $json ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- missing structured data must leave a trace.
			error_log( 'BS Authors: schema.org data of post ' . $post_id . ' could not be encoded: ' . json_last_error_msg() );

			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG, so it cannot close the script element.
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
	}
}
