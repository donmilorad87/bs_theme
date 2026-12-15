<?php
/**
 * Business logic: which pages show the buttons and where each button leads.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

namespace BlazingSun\AiSummary\Service;

/**
 * Builds the "summarize with AI" links. No hooks, no superglobals.
 */
final class AiSummaryService {

	/**
	 * One link per chosen assistant, opening it with the prompt about this page.
	 *
	 * @param string                                                                            $page_url Public address of the page.
	 * @param array{services:list<string>,prompt:string,heading:string,post_types:list<string>} $settings Settings::get().
	 * @return list<array{key:string,label:string,url:string}>
	 */
	public function links( string $page_url, array $settings ): array {
		if ( '' === $page_url ) {
			return array();
		}
		// The prompt goes into the address as one encoded value, so nothing in it can add parameters.
		$query = rawurlencode( str_replace( Settings::URL_PLACEHOLDER, $page_url, $settings['prompt'] ) );
		$links = array();
		foreach ( $settings['services'] as $key ) {
			if ( ! isset( Settings::SERVICES[ $key ] ) ) {
				continue;
			}
			$links[] = array(
				'key'   => $key,
				'label' => Settings::SERVICES[ $key ]['label'],
				'url'   => Settings::SERVICES[ $key ]['url'] . $query,
			);
		}

		return $links;
	}

	/**
	 * Whether a post of this type shows the buttons.
	 *
	 * @param string                                                                            $post_type Post type of the page.
	 * @param bool                                                                              $hidden    The editor switched the buttons off for this page.
	 * @param array{services:list<string>,prompt:string,heading:string,post_types:list<string>} $settings  Settings::get().
	 */
	public function should_show( string $post_type, bool $hidden, array $settings ): bool {
		return ! $hidden && array() !== $settings['services'] && in_array( $post_type, $settings['post_types'], true );
	}
}
