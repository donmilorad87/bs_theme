<?php
/**
 * Length of an SMS: GSM-7 (160 characters, 153 per part) or, as soon as one character is outside GSM-7 (Serbian
 * č ć š ž đ, Cyrillic, emoji), UCS-2 (70 characters, 67 per part).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Pure function, no WordPress. Same counting as GSM 03.38 / 3GPP TS 23.038.
 */
final class SmsText {

	/** GSM 03.38 basic character set. */
	private const BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

	/** Extension table: each takes two units (escape + character). */
	private const EXTENDED = "^{}\\[~]|€\f";

	/**
	 * Encoding, length in units and number of parts.
	 *
	 * @param string $text UTF-8 text.
	 * @return array{encoding:string,units:int,segments:int,per_segment:int}
	 */
	public static function analyse( string $text ): array {
		$units = self::gsm_units( $text );
		if ( null === $units ) {
			$units  = intdiv( strlen( (string) mb_convert_encoding( $text, 'UTF-16BE', 'UTF-8' ) ), 2 );
			$single = 70;
			$multi  = 67;
			$name   = 'UCS-2';
		} else {
			$single = 160;
			$multi  = 153;
			$name   = 'GSM-7';
		}
		$per = $units > $single ? $multi : $single;

		return array(
			'encoding'    => $name,
			'units'       => $units,
			'segments'    => 0 === $units ? 0 : (int) ceil( $units / $per ),
			'per_segment' => $per,
		);
	}

	/**
	 * Units in GSM-7, null when a character is not in GSM-7.
	 *
	 * @param string $text Text.
	 */
	private static function gsm_units( string $text ): ?int {
		$units = 0;
		foreach ( mb_str_split( $text ) as $char ) {
			if ( str_contains( self::BASIC, $char ) ) {
				++$units;
			} elseif ( str_contains( self::EXTENDED, $char ) ) {
				$units += 2;
			} else {
				return null;
			}
		}

		return $units;
	}
}
