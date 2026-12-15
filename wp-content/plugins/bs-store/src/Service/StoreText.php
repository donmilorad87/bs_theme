<?php
/**
 * Stored shop texts (product, category, brand names and descriptions) in the visitor's language.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Multilang\TranslationService;

/**
 * The store keeps each text once; the theme translates it at output. A text written as bs_translate('KEY') in the
 * back office is replaced by the theme's translation of KEY for the current language (Blazing Sun Theme → Languages);
 * any other text is shown as stored. Without the theme the text is shown as stored.
 */
final class StoreText {

	/**
	 * Text in the current language, not escaped (escape it for its context).
	 *
	 * @param string $text Stored text.
	 */
	public static function get( string $text ): string {
		return class_exists( TranslationService::class ) ? TranslationService::resolve_raw( $text ) : $text;
	}
}
