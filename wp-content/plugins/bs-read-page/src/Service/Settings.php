<?php
/**
 * Plugin settings (Settings → BS Read Page).
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Service;

/**
 * Reads and cleans the `bs_read_page_settings` option: which engine reads
 * the page (OpenAI MP3 or the visitor's browser voice) and how.
 */
final class Settings {

	public const OPTION         = 'bs_read_page_settings';
	public const ENGINE_OPENAI  = 'openai';
	public const ENGINE_BROWSER = 'browser';

	/**
	 * Post meta: reading instructions of one page; replaces the site-wide ones for that page.
	 */
	public const META_INSTRUCTIONS = '_bs_read_page_instructions';

	/**
	 * Built-in voices of POST /v1/audio/speech (OpenAI API reference).
	 */
	public const OPENAI_VOICES = array( 'alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'onyx', 'nova', 'sage', 'shimmer', 'verse', 'marin', 'cedar' );

	private const DEFAULTS = array(
		'engine'              => self::ENGINE_OPENAI,
		'api_key'             => '',
		'openai_voice'        => 'echo',
		'openai_instructions' => '',
		'browser_voice'       => '',
		'browser_rate'        => 1.0,
		'browser_pitch'       => 1.0,
	);

	private const MAX_INSTRUCTIONS = 4096;

	/**
	 * Current settings with defaults filled in.
	 *
	 * @return array{engine:string,api_key:string,openai_voice:string,openai_instructions:string,browser_voice:string,browser_rate:float,browser_pitch:float}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );

		return self::clean( is_array( $stored ) ? $stored : array(), '' );
	}

	/**
	 * Sanitize callback of the settings form. An empty key field keeps the
	 * stored key (the form never prints it back); "remove_api_key" clears it.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string,string|float>
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get()['api_key'];

		return self::clean( $input, empty( $input['remove_api_key'] ) ? $current : '' );
	}

	/**
	 * The OpenAI key: wp-config.php constant, then environment, then the settings page.
	 */
	public static function api_key(): string {
		if ( defined( 'BS_OPENAI_API_KEY' ) && is_string( BS_OPENAI_API_KEY ) && '' !== trim( BS_OPENAI_API_KEY ) ) {
			return trim( BS_OPENAI_API_KEY );
		}
		$from_env = getenv( 'OPENAI_API_KEY' );
		if ( is_string( $from_env ) && '' !== trim( $from_env ) ) {
			return trim( $from_env );
		}

		return self::get()['api_key'];
	}

	/**
	 * Whether the key comes from wp-config.php or the environment (then the settings field is not used).
	 */
	public static function api_key_is_external(): bool {
		return '' !== self::api_key() && self::api_key() !== self::get()['api_key'];
	}

	/**
	 * Whitelists and clamps every field.
	 *
	 * @param array<string,mixed> $values       Raw values.
	 * @param string              $fallback_key Key to keep when none is submitted.
	 * @return array{engine:string,api_key:string,openai_voice:string,openai_instructions:string,browser_voice:string,browser_rate:float,browser_pitch:float}
	 */
	private static function clean( array $values, string $fallback_key ): array {
		$values += self::DEFAULTS;
		// Keys are printable ASCII without spaces; anything else is a paste accident.
		$key = (string) preg_replace( '/[^\x21-\x7E]/', '', is_string( $values['api_key'] ) ? $values['api_key'] : '' );

		return array(
			'engine'              => self::ENGINE_BROWSER === $values['engine'] ? self::ENGINE_BROWSER : self::ENGINE_OPENAI,
			'api_key'             => '' !== $key ? $key : $fallback_key,
			'openai_voice'        => in_array( $values['openai_voice'], self::OPENAI_VOICES, true ) ? (string) $values['openai_voice'] : self::DEFAULTS['openai_voice'],
			'openai_instructions' => self::clean_instructions( $values['openai_instructions'] ),
			'browser_voice'       => mb_substr( sanitize_text_field( is_string( $values['browser_voice'] ) ? $values['browser_voice'] : '' ), 0, 200 ),
			'browser_rate'        => self::clamp( $values['browser_rate'], 0.5, 2.0 ),
			'browser_pitch'       => self::clamp( $values['browser_pitch'], 0.0, 2.0 ),
		);
	}

	/**
	 * Reading instructions as plain text within the length the API accepts.
	 *
	 * @param mixed $instructions Raw value.
	 */
	public static function clean_instructions( $instructions ): string {
		return mb_substr( sanitize_textarea_field( is_string( $instructions ) ? $instructions : '' ), 0, self::MAX_INSTRUCTIONS );
	}

	/**
	 * A number inside [min, max]; 1.0 when it is not a number.
	 *
	 * @param mixed $value Raw value.
	 * @param float $min   Lower bound.
	 * @param float $max   Upper bound.
	 */
	private static function clamp( $value, float $min, float $max ): float {
		return is_numeric( $value ) ? min( $max, max( $min, (float) $value ) ) : 1.0;
	}
}
