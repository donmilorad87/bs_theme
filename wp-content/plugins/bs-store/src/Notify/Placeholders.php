<?php
/**
 * Fills {name} placeholders of a message template, each value escaped for where the text goes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Pure function, no WordPress. One pass (strtr), so a value that contains "{x}" is never filled again.
 */
final class Placeholders {

	/** Email HTML (text and attributes). */
	public const HTML = 'html';

	/** Plain text: email text part, SMS, push. Tags are removed from values. */
	public const TEXT = 'text';

	/** Inside a JSON string literal ("{text}"). */
	public const JSON = 'json';

	/** Form or query string value. */
	public const FORM = 'form';

	/** XML text or attribute. */
	public const XML = 'xml';

	/**
	 * Fills the template.
	 *
	 * @param string                    $template Template with {name} placeholders.
	 * @param array<string,string|int|float> $values   Name => raw value.
	 * @param string                    $context  One of the constants.
	 */
	public static function fill( string $template, array $values, string $context ): string {
		$pairs = array();
		foreach ( $values as $name => $value ) {
			$pairs[ '{' . $name . '}' ] = self::escape( (string) $value, $context );
		}

		return strtr( $template, $pairs );
	}

	/**
	 * Escapes one value.
	 *
	 * @param string $value   Raw value.
	 * @param string $context One of the constants.
	 */
	public static function escape( string $value, string $context ): string {
		return match ( $context ) {
			self::HTML => nl2br( htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ), false ),
			self::JSON => substr( (string) json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ), 1, -1 ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the exact JSON escaping is the point; wp_json_encode may fall back to other flags.
			self::FORM => rawurlencode( $value ),
			self::XML  => htmlspecialchars( $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8' ),
			default    => trim( (string) preg_replace( '/<[^>]*>/', '', $value ) ),
		};
	}
}
