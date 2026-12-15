<?php
/**
 * Render helpers shared by the block library (includes/Blocks/library/).
 *
 * @package BlazingSun
 */

declare(strict_types=1);

if ( ! function_exists( 'bs_block_string' ) ) {
	/**
	 * A string attribute, '' when missing or not scalar.
	 *
	 * @param array<string, mixed> $attributes Block attributes or a repeater row.
	 * @param string               $key        Attribute name.
	 */
	function bs_block_string( array $attributes, string $key ): string {
		return isset( $attributes[ $key ] ) && is_scalar( $attributes[ $key ] ) ? trim( (string) $attributes[ $key ] ) : '';
	}
}

if ( ! function_exists( 'bs_block_items' ) ) {
	/**
	 * The rows of a repeater attribute: arrays only, at most 100.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $key        Attribute name.
	 * @return array<int, array<string, mixed>>
	 */
	function bs_block_items( array $attributes, string $key ): array {
		$rows = isset( $attributes[ $key ] ) && is_array( $attributes[ $key ] ) ? $attributes[ $key ] : array();
		return array_slice( array_values( array_filter( $rows, 'is_array' ) ), 0, 100 );
	}
}

if ( ! function_exists( 'bs_block_inline' ) ) {
	/**
	 * Text that may carry inline formatting only (links, bold, italic, line breaks).
	 *
	 * @param string $html Untrusted text.
	 */
	function bs_block_inline( string $html ): string {
		return wp_kses(
			$html,
			array(
				'a'      => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
				'br'     => array(),
				'mark'   => array(),
				'code'   => array(),
			)
		);
	}
}

if ( ! function_exists( 'bs_block_image' ) ) {
	/**
	 * An <img>: the attachment when there is an id, else the plain URL. '' when neither.
	 *
	 * @param array<string, mixed> $attributes Block attributes or a repeater row.
	 * @param string               $key        Image field name (reads <key>Id and <key>Url).
	 * @param string               $css_class  Class for the image.
	 */
	function bs_block_image( array $attributes, string $key, string $css_class = '' ): string {
		$id  = isset( $attributes[ $key . 'Id' ] ) ? absint( $attributes[ $key . 'Id' ] ) : 0;
		$url = bs_block_string( $attributes, $key . 'Url' );

		if ( $id > 0 ) {
			$image = wp_get_attachment_image( $id, 'large', false, array( 'class' => $css_class ) );
			if ( '' !== $image ) {
				return $image;
			}
		}
		if ( '' === $url ) {
			return '';
		}
		return '<img src="' . esc_url( $url ) . '" alt="" loading="lazy" decoding="async" class="' . esc_attr( $css_class ) . '">';
	}
}

if ( ! function_exists( 'bs_block_tag' ) ) {
	/**
	 * A tag name from a whitelist, else the fallback.
	 *
	 * @param string        $tag      Wanted tag.
	 * @param array<string> $allowed  Allowed tags.
	 * @param string        $fallback Tag used when the wanted one is not allowed.
	 */
	function bs_block_tag( string $tag, array $allowed, string $fallback ): string {
		return in_array( $tag, $allowed, true ) ? $tag : $fallback;
	}
}

if ( ! function_exists( 'bs_block_video' ) ) {
	/**
	 * The player address and preview image for a YouTube or Vimeo link.
	 *
	 * @param string $url Video page address.
	 * @return array{src:string,thumb:string} Empty strings when the link is not recognised.
	 */
	function bs_block_video( string $url ): array {
		if ( 1 === preg_match( '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/))([A-Za-z0-9_-]{11})~', $url, $match ) ) {
			return array(
				'src'   => 'https://www.youtube-nocookie.com/embed/' . $match[1] . '?autoplay=1',
				'thumb' => 'https://i.ytimg.com/vi/' . $match[1] . '/hqdefault.jpg',
			);
		}
		if ( 1 === preg_match( '~vimeo\.com/(?:video/)?(\d{1,12})~', $url, $match ) ) {
			return array(
				'src'   => 'https://player.vimeo.com/video/' . $match[1] . '?autoplay=1',
				'thumb' => '',
			);
		}
		return array(
			'src'   => '',
			'thumb' => '',
		);
	}
}

if ( ! function_exists( 'bs_block_heading' ) ) {
	/**
	 * The small label, title and intro text that open a section block.
	 *
	 * @param array  $attributes Block attributes (reads eyebrow, title, text).
	 * @param string $base       Class prefix, for example "bs-loy".
	 * @return string Escaped markup; empty when all three are empty.
	 */
	function bs_block_heading( array $attributes, string $base ): string {
		$eyebrow = bs_block_string( $attributes, 'eyebrow' );
		$title   = bs_block_string( $attributes, 'title' );
		$text    = bs_block_string( $attributes, 'text' );
		if ( '' === $eyebrow . $title . $text ) {
			return '';
		}
		$html = '<div class="' . esc_attr( $base ) . '__head">';
		if ( '' !== $eyebrow ) {
			$html .= '<p class="' . esc_attr( $base ) . '__eyebrow">' . esc_html( $eyebrow ) . '</p>';
		}
		if ( '' !== $title ) {
			$html .= '<h2 class="' . esc_attr( $base ) . '__title">' . bs_block_inline( $title ) . '</h2>';
		}
		if ( '' !== $text ) {
			$html .= '<div class="' . esc_attr( $base ) . '__desc">' . wp_kses_post( wpautop( $text ) ) . '</div>';
		}
		return $html . '</div>';
	}
}

if ( ! function_exists( 'bs_block_info_card' ) ) {
	/**
	 * The card shell several blocks share: icon, small label, title and subtitle
	 * on top, the block's own content in the middle, an optional note below.
	 *
	 * @param array  $attributes Block attributes (reads icon, eyebrow, title, subtitle, note).
	 * @param string $css_class  The block's own class, added to the shell.
	 * @param string $body_html  The block's content, already escaped by the caller.
	 * @return string Empty when there is neither a title nor a body.
	 */
	function bs_block_info_card( array $attributes, string $css_class, string $body_html ): string {
		$title = bs_block_string( $attributes, 'title' );
		if ( '' === $title && '' === $body_html ) {
			return '';
		}
		$eyebrow  = bs_block_string( $attributes, 'eyebrow' );
		$subtitle = bs_block_string( $attributes, 'subtitle' );
		$note     = bs_block_string( $attributes, 'note' );
		$html     = '<section ' . get_block_wrapper_attributes( array( 'class' => 'bs-icard ' . $css_class ) ) . '><header class="bs-icard__head">';
		$html    .= bs_block_image( $attributes, 'icon', 'bs-icard__icon' ) . '<div>';
		$html    .= '' !== $eyebrow ? '<p class="bs-icard__eyebrow">' . esc_html( $eyebrow ) . '</p>' : '';
		$html    .= '' !== $title ? '<h2 class="bs-icard__title">' . bs_block_inline( $title ) . '</h2>' : '';
		$html    .= '' !== $subtitle ? '<p class="bs-icard__subtitle">' . bs_block_inline( $subtitle ) . '</p>' : '';
		$html    .= '</div></header>';
		$html    .= '' !== $body_html ? '<div class="bs-icard__body">' . $body_html . '</div>' : '';
		$html    .= '' !== $note ? '<p class="bs-icard__note">' . bs_block_inline( $note ) . '</p>' : '';
		return $html . '</section>';
	}
}
