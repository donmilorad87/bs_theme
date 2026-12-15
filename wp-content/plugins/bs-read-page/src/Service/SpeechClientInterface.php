<?php
/**
 * Text-to-speech provider contract.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Service;

use RuntimeException;

/**
 * Anything that can turn a piece of text into MP3 bytes.
 */
interface SpeechClientInterface {

	/**
	 * Whether the provider has what it needs (API key) to be called.
	 */
	public function is_configured(): bool;

	/**
	 * Converts text to speech.
	 *
	 * @param string $text         Text of one chunk.
	 * @param string $instructions How to read it (tone, pace, character); empty uses the provider's default.
	 * @return string MP3 bytes.
	 * @throws RuntimeException When the provider fails.
	 */
	public function synthesize( string $text, string $instructions = '' ): string;
}
