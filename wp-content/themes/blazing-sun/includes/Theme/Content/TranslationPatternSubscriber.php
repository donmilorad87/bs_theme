<?php
/**
 * TranslationPatternSubscriber — resolves `bs_translate()` patterns in
 * post content, widget text, and a whitelist of text-based theme_mods.
 *
 * Replaces the `the_content@9`, `widget_text@8`, `widget_text_content@8`,
 * and `theme_mod_{key}` filter bindings previously attached by
 * BlazingSun_Theme's constructor.
 *
 * @package BlazingSun\Theme\Content
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Content;

use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Multilang\TranslationService;

final class TranslationPatternSubscriber implements HookSubscriberInterface {

	private const TEXT_THEME_MODS = array(
		'bs_hero_title',
		'bs_hero_description',
		'bs_section2_title',
		'bs_section2_description',
		'bs_topbar_text1_content',
		'bs_topbar_text2_content',
		'bs_site_description',
		'bs_contact_heading',
		'bs_reach_us_title',
		'bs_contact_us_title',
	);

	public function get_subscribed_hooks(): array {
		$hooks = array(
			'the_content'         => array( 'resolve_block_content_patterns', 9, 1 ),
			'widget_text'         => array( 'resolve_translation_patterns', 8, 1 ),
			'widget_text_content' => array( 'resolve_translation_patterns', 8, 1 ),
		);

		foreach ( self::TEXT_THEME_MODS as $mod ) {
			$hooks[ 'theme_mod_' . $mod ] = array( 'resolve_theme_mod_translation', 10, 1 );
		}

		return $hooks;
	}

	public function resolve_translation_patterns( mixed $content ): mixed {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		return TranslationService::resolve( $content );
	}

	public function resolve_block_content_patterns( mixed $content ): mixed {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		return TranslationService::resolve_block_content( $content );
	}

	public function resolve_theme_mod_translation( mixed $value ): mixed {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		return TranslationService::resolve( $value );
	}
}
