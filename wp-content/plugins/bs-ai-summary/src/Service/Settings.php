<?php
/**
 * Plugin settings (Blazing Sun Theme → Add-ons → BS AI Summary).
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

namespace BlazingSun\AiSummary\Service;

/**
 * Reads and cleans the `bs_ai_summary_settings` option: which AI assistants
 * get a button, the question they are asked and where the buttons show.
 */
final class Settings {

	public const OPTION = 'bs_ai_summary_settings';

	/**
	 * Post meta: "1" hides the buttons on that post.
	 */
	public const META_HIDDEN = '_bs_ai_summary_hidden';

	/**
	 * Post meta: the assistants and the question of one page (array with `services` and `prompt`); replaces the site-wide ones there.
	 */
	public const META_PAGE = '_bs_ai_summary_page';

	public const URL_PLACEHOLDER = '{url}';

	/**
	 * AI assistants that accept a question in their address. The encoded prompt is appended to `url`.
	 */
	public const SERVICES = array(
		'chatgpt'    => array(
			'label' => 'ChatGPT',
			'url'   => 'https://chatgpt.com/?q=',
		),
		'claude'     => array(
			'label' => 'Claude',
			'url'   => 'https://claude.ai/new?q=',
		),
		'gemini'     => array(
			'label' => 'Gemini',
			'url'   => 'https://gemini.google.com/app?q=',
		),
		'perplexity' => array(
			'label' => 'Perplexity',
			'url'   => 'https://www.perplexity.ai/search/new?q=',
		),
		'grok'       => array(
			'label' => 'Grok',
			'url'   => 'https://x.com/i/grok?text=',
		),
		'google_ai'  => array(
			'label' => 'Google AI',
			'url'   => 'https://www.google.com/search?udm=50&aep=11&q=',
		),
	);

	private const DEFAULT_PROMPT     = 'Summarize this page and keep its key points: {url}';
	private const DEFAULT_POST_TYPES = array( 'post' );
	private const MAX_PROMPT         = 500;
	private const MAX_HEADING        = 100;

	/**
	 * Current settings with defaults filled in.
	 *
	 * @return array{services:list<string>,prompt:string,heading:string,post_types:list<string>}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Sanitize callback of the settings form: whitelists and trims every field.
	 * A missing field gets its default; an empty list stays empty (the form
	 * always submits both lists, so "nothing ticked" is a real choice).
	 *
	 * @param mixed $input Submitted or stored values.
	 * @return array{services:list<string>,prompt:string,heading:string,post_types:list<string>}
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$services = isset( $input['services'] ) && is_array( $input['services'] ) ? $input['services'] : array_keys( self::SERVICES );
		$types    = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : self::DEFAULT_POST_TYPES;
		$heading  = isset( $input['heading'] ) && is_string( $input['heading'] ) ? $input['heading'] : '';

		return array(
			// Keeps the order of SERVICES, whatever order was submitted.
			'services'   => array_values( array_intersect( array_keys( self::SERVICES ), array_filter( $services, 'is_string' ) ) ),
			'prompt'     => self::clean_prompt( $input['prompt'] ?? '' ),
			'heading'    => mb_substr( sanitize_text_field( $heading ), 0, self::MAX_HEADING ),
			'post_types' => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) ) ) ),
		);
	}

	/**
	 * Cleans the assistants and the question an editor chose for one page.
	 *
	 * @param mixed $input Submitted values.
	 * @return array{services:list<string>,prompt:string}
	 */
	public static function sanitize_page( $input ): array {
		$clean = self::sanitize( $input );

		return array(
			'services' => $clean['services'],
			'prompt'   => $clean['prompt'],
		);
	}

	/**
	 * The settings that apply to one page: its own assistants and question when it has them, the site-wide ones otherwise.
	 *
	 * @param array{services:list<string>,prompt:string,heading:string,post_types:list<string>} $settings  Site-wide settings.
	 * @param mixed                                                                             $page_meta Stored META_PAGE value.
	 * @return array{services:list<string>,prompt:string,heading:string,post_types:list<string>}
	 */
	public static function for_page( array $settings, $page_meta ): array {
		if ( ! is_array( $page_meta ) || array() === $page_meta ) {
			return $settings;
		}

		return self::sanitize_page( $page_meta ) + $settings;
	}

	/**
	 * Plain text, limited in length, and always with the page-address placeholder
	 * (without it the assistant would not know which page is meant).
	 *
	 * @param mixed $prompt Raw value.
	 */
	private static function clean_prompt( $prompt ): string {
		$prompt = is_string( $prompt ) ? sanitize_textarea_field( $prompt ) : '';
		if ( '' === $prompt ) {
			return self::DEFAULT_PROMPT;
		}
		if ( ! str_contains( $prompt, self::URL_PLACEHOLDER ) ) {
			$prompt .= ' ' . self::URL_PLACEHOLDER;
		}
		if ( mb_strlen( $prompt ) <= self::MAX_PROMPT ) {
			return $prompt;
		}
		// Too long: shorten the text around the placeholder, never the placeholder itself.
		$text = trim( str_replace( self::URL_PLACEHOLDER, '', $prompt ) );

		return mb_substr( $text, 0, self::MAX_PROMPT - mb_strlen( self::URL_PLACEHOLDER ) - 1 ) . ' ' . self::URL_PLACEHOLDER;
	}
}
