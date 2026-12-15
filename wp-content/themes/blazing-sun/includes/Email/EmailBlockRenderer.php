<?php
/**
 * EmailBlockRenderer — HTML of the email blocks (includes/Blocks/email-*).
 *
 * Email clients ignore stylesheets and most layout CSS, so every block is
 * a presentation table with inline styles. Placeholders such as {code} or
 * {sender_name} in the block's text are replaced with the values of the
 * email being sent, escaped.
 *
 * @package BlazingSun\Email
 */

declare(strict_types=1);

namespace BlazingSun\Email;

use BlazingSun\Services\EmailTemplate;

final class EmailBlockRenderer {

	/** Width of the content column of the base email (600px minus its padding). */
	private const MAX_IMAGE_WIDTH = 536;
	private const ALIGNMENTS      = array( 'left', 'center', 'right' );
	private const TEXT_TAGS       = array(
		'a'      => array( 'href' => true ),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'u'      => array(),
		'br'     => array(),
	);

	/**
	 * Placeholder name => value for the email being rendered.
	 *
	 * @var array<string,string>
	 */
	private static array $values = array();

	/**
	 * Set before the blocks of an email are rendered; pass array() afterwards.
	 *
	 * @param array<string,scalar> $values Placeholder name => value.
	 */
	public static function set_values( array $values ): void {
		self::$values = array_map( 'strval', $values );
	}

	/**
	 * @param string              $block      Block slug without the "email-" prefix.
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public static function render( string $block, array $attributes ): string {
		$align = in_array( $attributes['align'] ?? '', self::ALIGNMENTS, true ) ? (string) $attributes['align'] : 'left';
		$text  = self::fill( wp_kses( (string) ( $attributes['content'] ?? '' ), self::TEXT_TAGS ) );
		$color = ( new EmailTemplate() )->get_template_config();

		switch ( $block ) {
			case 'heading':
				$level = min( 3, max( 1, (int) ( $attributes['level'] ?? 2 ) ) );
				$size  = max( 14, (int) $color['title_font_size'] - ( $level - 1 ) * 4 );
				return self::row( '<h' . $level . ' style="margin:0;font-size:' . $size . 'px;line-height:1.3;color:' . esc_attr( $color['title_color'] ) . ';">' . $text . '</h' . $level . '>', $align );
			case 'text':
				$text = str_replace( '<a ', '<a style="color:' . esc_attr( $color['accent_color'] ) . ';" ', $text );
				return self::row( '<p style="margin:0;">' . $text . '</p>', $align );
			case 'button':
				return self::row( self::button( $attributes, (string) $color['accent_color'] ), in_array( $attributes['align'] ?? '', self::ALIGNMENTS, true ) ? $align : 'center' );
			case 'image':
				return self::image( $attributes, in_array( $attributes['align'] ?? '', self::ALIGNMENTS, true ) ? $align : 'center' );
			case 'box':
				$variant = (string) ( $attributes['variant'] ?? 'code' );
				return self::box( $text, 'quote' === $variant, (string) $color['accent_color'] );
			case 'divider':
				return self::row( '<div style="border-top:1px solid ' . esc_attr( $color['border_color'] ) . ';font-size:0;line-height:0;">&nbsp;</div>', 'left' );
			case 'spacer':
				$height = min( 100, max( 4, (int) ( $attributes['height'] ?? 24 ) ) );
				return self::row( '<div style="height:' . $height . 'px;font-size:0;line-height:' . $height . 'px;">&nbsp;</div>', 'left', '0' );
		}

		return '';
	}

	/** Replaces {placeholders} in text that is already HTML with escaped values. */
	public static function fill( string $html ): string {
		$map = array();
		foreach ( self::$values as $name => $value ) {
			$map[ '{' . $name . '}' ] = esc_html( $value );
		}

		return strtr( $html, $map );
	}

	/** Replaces {placeholders} in plain text (a subject line) and keeps it on one line. */
	public static function fill_plain( string $text ): string {
		$map = array();
		foreach ( self::$values as $name => $value ) {
			$map[ '{' . $name . '}' ] = $value;
		}

		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( strtr( $text, $map ) ) ) );
	}

	/** One full-width table row: the unit every email client lays out the same way. */
	private static function row( string $inner, string $align, string $padding = '0 0 16px' ): string {
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="' . esc_attr( $align ) . '" style="padding:' . esc_attr( $padding ) . ';text-align:' . esc_attr( $align ) . ';">' . $inner . '</td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	private static function button( array $attributes, string $accent ): string {
		$url = esc_url( self::fill_plain( (string) ( $attributes['url'] ?? '' ) ), array( 'http', 'https', 'mailto', 'tel' ) );
		// The colour sits on the table cell: Outlook ignores padding and background on a link.
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table;"><tr><td bgcolor="' . esc_attr( $accent ) . '" style="border-radius:6px;background:' . esc_attr( $accent ) . ';">'
			. '<a href="' . $url . '" style="display:inline-block;padding:12px 28px;color:#ffffff;font-weight:bold;text-decoration:none;">' . self::fill( esc_html( (string) ( $attributes['text'] ?? '' ) ) ) . '</a></td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	private static function image( array $attributes, string $align ): string {
		$src = esc_url( (string) ( $attributes['url'] ?? '' ), array( 'http', 'https' ) );
		if ( '' === $src ) {
			return '';
		}
		$width = min( self::MAX_IMAGE_WIDTH, max( 16, (int) ( $attributes['width'] ?? self::MAX_IMAGE_WIDTH ) ) );
		// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- an email cannot use attachment markup; it needs a plain img with a fixed width.
		$img  = '<img src="' . $src . '" width="' . $width . '" alt="' . esc_attr( (string) ( $attributes['alt'] ?? '' ) ) . '" style="display:inline-block;max-width:100%;height:auto;border:0;">';
		$href = esc_url( self::fill_plain( (string) ( $attributes['href'] ?? '' ) ), array( 'http', 'https', 'mailto' ) );

		return self::row( '' === $href ? $img : '<a href="' . $href . '">' . $img . '</a>', $align );
	}

	/** A highlighted value (a code) or a quoted message. */
	private static function box( string $text, bool $is_quote, string $accent ): string {
		if ( $is_quote ) {
			return self::row( '<div style="background:#f8f8f8;border-left:4px solid ' . esc_attr( $accent ) . ';padding:16px;border-radius:4px;white-space:pre-wrap;">' . $text . '</div>', 'left' );
		}

		return self::row( '<span style="display:inline-block;font-size:32px;font-weight:bold;letter-spacing:8px;color:' . esc_attr( $accent ) . ';background:#f8f8f8;padding:16px 32px;border-radius:8px;font-family:monospace;">' . $text . '</span>', 'center', '8px 0 24px' );
	}
}
