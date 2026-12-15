<?php
/**
 * Markup of a store image from its attachment metadata: the file to show, its width/height, srcset and WebP/AVIF
 * sources.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Images;

/**
 * Pure: works on the metadata array WordPress keeps for an attachment (`wp_get_attachment_metadata()`, plus
 * 'mime-type' of the original added by the caller). A store size entry may carry 'bs_store_source' — the same picture
 * in the modern format (WebP/AVIF) while the entry itself is the JPEG/PNG copy for older browsers; the image is then
 * printed as <picture>. The srcset only lists files of the same format and shape, so a browser never gets an AVIF it
 * cannot show through the fallback <img>.
 */
final class ImageMarkup {

	/** Most candidates a srcset lists (WordPress sizes + store sizes + the original). */
	private const MAX_CANDIDATES = 40;

	/**
	 * The file to show for a size and its box, null when the metadata has no file.
	 *
	 * @param array<string,mixed> $meta     Attachment metadata (+ 'mime-type' of the original).
	 * @param string              $base_url URL of the folder holding the files.
	 * @param string              $size     Size name.
	 * @param array{0:int,1:int}  $box      Box of the image type ([0, 0] = the file's own size).
	 * @return array{url:string,width:int,height:int,mime:string,srcset:string,sources:array<string,string>}|null
	 */
	public static function pick( array $meta, string $base_url, string $size, array $box ): ?array {
		$candidates = self::candidates( $meta );
		if ( array() === $candidates ) {
			return null;
		}
		$full   = $candidates['full'];
		$target = self::fit( $full['width'], $full['height'], $box );
		$chosen = $candidates[ $size ] ?? self::covering( $candidates, $target[0] );
		// A size not made yet (regenerate) shows a bigger file at the type's size, so the layout stays the same.
		$shown = isset( $candidates[ $size ] ) ? self::fit( $chosen['width'], $chosen['height'], $box ) : $target;
		$base  = rtrim( $base_url, '/' ) . '/';
		$same  = self::same_shape( $candidates, $chosen );

		return array(
			'url'     => $base . $chosen['file'],
			'width'   => $shown[0],
			'height'  => $shown[1],
			'mime'    => $chosen['mime'],
			'srcset'  => self::srcset( $same, $base, $chosen['mime'], 'file' ),
			'sources' => '' === $chosen['source_mime'] ? array() : array( $chosen['source_mime'] => self::srcset( $same, $base, $chosen['source_mime'], 'source' ) ),
		);
	}

	/**
	 * Size of an image of $width × $height fitted into a box (a 0 side is free), never enlarged.
	 *
	 * @param int                $width  Image width.
	 * @param int                $height Image height.
	 * @param array{0:int,1:int} $box    Box.
	 * @return array{0:int,1:int}
	 */
	public static function fit( int $width, int $height, array $box ): array {
		if ( $width <= 0 || $height <= 0 ) {
			return array( 0, 0 );
		}
		$scale = 1.0;
		if ( $box[0] > 0 ) {
			$scale = min( $scale, $box[0] / $width );
		}
		if ( $box[1] > 0 ) {
			$scale = min( $scale, $box[1] / $height );
		}

		return array( max( 1, (int) round( $width * $scale ) ), max( 1, (int) round( $height * $scale ) ) );
	}

	/**
	 * The <img> (or <picture> when there is a modern-format source).
	 *
	 * @param array{url:string,width:int,height:int,mime:string,srcset:string,sources:array<string,string>} $image Picked image.
	 * @param array<string,string>                                                                         $attr  alt, loading, fetchpriority, class, sizes.
	 */
	public static function html( array $image, array $attr ): string {
		$sizes = $attr['sizes'] ?? sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $image['width'] );
		$img   = sprintf(
			'<img src="%s" width="%d" height="%d" alt="%s"',
			esc_url( $image['url'] ),
			$image['width'],
			$image['height'],
			esc_attr( $attr['alt'] ?? '' )
		);
		if ( '' !== $image['srcset'] ) {
			$img .= sprintf( ' srcset="%s" sizes="%s"', esc_attr( $image['srcset'] ), esc_attr( $sizes ) );
		}
		$img   .= self::loading_attributes( $attr ) . '>';
		$source = '';
		foreach ( $image['sources'] as $mime => $srcset ) {
			if ( '' !== $srcset ) {
				$source .= sprintf( '<source type="%s" srcset="%s" sizes="%s">', esc_attr( $mime ), esc_attr( $srcset ), esc_attr( $sizes ) );
			}
		}

		return '' === $source ? $img : '<picture>' . $source . $img . '</picture>';
	}

	/**
	 * Neutral picture of the type's size, for an image that is not set or whose file is gone.
	 *
	 * @param string             $url Placeholder file.
	 * @param array{0:int,1:int} $box Box of the image type.
	 * @param string             $alt Alternative text.
	 */
	public static function placeholder( string $url, array $box, string $alt ): string {
		$width  = $box[0] > 0 ? $box[0] : $box[1];
		$height = $box[1] > 0 ? $box[1] : $box[0];

		return sprintf(
			'<img src="%s" width="%d" height="%d" alt="%s" class="bs-store-image-placeholder" loading="lazy" decoding="async">',
			esc_url( $url ),
			$width,
			$height,
			esc_attr( $alt )
		);
	}

	/**
	 * Loading, decoding, priority and class attributes.
	 *
	 * @param array<string,string> $attr Attributes.
	 */
	private static function loading_attributes( array $attr ): string {
		$out = '';
		if ( isset( $attr['loading'] ) && in_array( $attr['loading'], array( 'lazy', 'eager' ), true ) ) {
			$out .= ' loading="' . $attr['loading'] . '"';
		}
		$out .= ' decoding="async"';
		if ( isset( $attr['fetchpriority'] ) && in_array( $attr['fetchpriority'], array( 'high', 'low', 'auto' ), true ) ) {
			$out .= ' fetchpriority="' . $attr['fetchpriority'] . '"';
		}
		if ( isset( $attr['class'] ) && '' !== $attr['class'] ) {
			$out .= ' class="' . esc_attr( $attr['class'] ) . '"';
		}

		return $out;
	}

	/**
	 * Every file of the attachment: 'full' (the original) and each size, with dimensions and formats.
	 *
	 * @param array<string,mixed> $meta Metadata.
	 * @return array<string,array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}>
	 */
	private static function candidates( array $meta ): array {
		if ( empty( $meta['file'] ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return array();
		}
		$out = array( 'full' => self::entry( array( 'file' => basename( (string) $meta['file'] ) ) + $meta ) );
		foreach ( array_slice( is_array( $meta['sizes'] ?? null ) ? $meta['sizes'] : array(), 0, self::MAX_CANDIDATES, true ) as $name => $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) && ! empty( $size['width'] ) && ! empty( $size['height'] ) ) {
				$out[ (string) $name ] = self::entry( $size );
			}
		}

		return $out;
	}

	/**
	 * One file in a common shape.
	 *
	 * @param array<string,mixed> $size Metadata entry.
	 * @return array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}
	 */
	private static function entry( array $size ): array {
		$source = is_array( $size['bs_store_source'] ?? null ) ? $size['bs_store_source'] : array();

		return array(
			'file'        => (string) $size['file'],
			'width'       => (int) $size['width'],
			'height'      => (int) $size['height'],
			'mime'        => (string) ( $size['mime-type'] ?? '' ),
			'source'      => (string) ( $source['file'] ?? '' ),
			'source_mime' => (string) ( $source['mime-type'] ?? '' ),
		);
	}

	/**
	 * Smallest file at least $width wide; the original when none is.
	 *
	 * @param array<string,array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}> $candidates Files.
	 * @param int                                                                                                  $width      Width needed.
	 * @return array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}
	 */
	private static function covering( array $candidates, int $width ): array {
		$best = $candidates['full'];
		foreach ( $candidates as $candidate ) {
			if ( $candidate['width'] >= $width && $candidate['width'] < $best['width'] ) {
				$best = $candidate;
			}
		}

		return $best;
	}

	/**
	 * Files with the chosen one's shape (aspect ratio within 2 %), sorted by width.
	 *
	 * @param array<string,array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}> $candidates Files.
	 * @param array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}               $chosen     Chosen file.
	 * @return array<int,array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}>
	 */
	private static function same_shape( array $candidates, array $chosen ): array {
		$ratio = $chosen['width'] / $chosen['height'];
		$same  = array_values( array_filter( $candidates, static fn( array $c ): bool => abs( $c['width'] / $c['height'] - $ratio ) <= 0.02 * $ratio ) );
		usort( $same, static fn( array $a, array $b ): int => $a['width'] <=> $b['width'] );

		return $same;
	}

	/**
	 * Srcset of the files in one format ("file" = the entries themselves, "source" = their modern-format copies).
	 *
	 * @param array<int,array{file:string,width:int,height:int,mime:string,source:string,source_mime:string}> $files Same-shape files.
	 * @param string                                                                                          $base  Folder URL with a trailing slash.
	 * @param string                                                                                          $mime  Format.
	 * @param string                                                                                          $which file | source.
	 */
	private static function srcset( array $files, string $base, string $mime, string $which ): string {
		$parts = array();
		foreach ( $files as $file ) {
			$name = 'file' === $which ? $file['file'] : $file['source'];
			$type = 'file' === $which ? $file['mime'] : $file['source_mime'];
			if ( '' !== $name && $type === $mime && ! isset( $parts[ $file['width'] ] ) ) {
				$parts[ $file['width'] ] = $base . $name . ' ' . $file['width'] . 'w';
			}
		}

		return count( $parts ) > 1 ? implode( ', ', $parts ) : '';
	}
}
