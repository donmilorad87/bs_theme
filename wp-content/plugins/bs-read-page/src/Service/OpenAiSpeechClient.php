<?php
/**
 * OpenAI text-to-speech client.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Service;

use RuntimeException;

/**
 * Calls POST /v1/audio/speech. Key, voice and reading instructions come from
 * Settings (the key from wp-config.php or the environment when set there).
 */
final class OpenAiSpeechClient implements SpeechClientInterface {

	private const ENDPOINT        = 'https://api.openai.com/v1/audio/speech';
	private const MODEL           = 'gpt-4o-mini-tts';
	private const TIMEOUT_SECONDS = 120;

	/**
	 * Whether an API key is available.
	 */
	public function is_configured(): bool {
		return '' !== $this->api_key();
	}

	/**
	 * Converts one chunk of text to MP3.
	 *
	 * @param string $text         Text of one chunk.
	 * @param string $instructions Reading instructions of this page; empty uses the ones from the settings page.
	 * @return string MP3 bytes.
	 * @throws RuntimeException When the key is missing or the API call fails.
	 */
	public function synthesize( string $text, string $instructions = '' ): string {
		if ( ! $this->is_configured() ) {
			throw new RuntimeException( 'OpenAI API key is not configured.' );
		}

		$settings     = Settings::get();
		$request      = array(
			'model'           => self::MODEL,
			'voice'           => $settings['openai_voice'],
			'input'           => $text,
			'response_format' => 'mp3',
		);
		$instructions = '' !== $instructions ? $instructions : $settings['openai_instructions'];
		if ( '' !== $instructions ) {
			// How to read: tone, pace, accent, character. Supported by gpt-4o-mini-tts.
			$request['instructions'] = $instructions;
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				// Speech for ~1900 characters takes far longer than a page request may; this only runs in a background job.
				'timeout' => self::TIMEOUT_SECONDS, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key(),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $request ),
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new RuntimeException( 'OpenAI request failed: ' . esc_html( $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code ) {
			$error = json_decode( $body, true );
			$why   = is_array( $error ) && isset( $error['error']['message'] ) ? (string) $error['error']['message'] : 'no details';
			throw new RuntimeException( esc_html( sprintf( 'OpenAI returned HTTP %d: %s', $code, $why ) ) );
		}
		if ( '' === $body ) {
			throw new RuntimeException( 'OpenAI returned an empty audio response.' );
		}

		return $body;
	}

	/**
	 * The API key, or '' when none is set.
	 */
	private function api_key(): string {
		return Settings::api_key();
	}
}
