<?php
/**
 * Store image types (thirty bees image_type rows) as WordPress image sizes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Images;

/**
 * Pure: no WordPress calls. A type "home" 250 × 250 becomes the size "bs-store-home"; images are fitted into the box,
 * never cropped (thirty bees fits too). An alias type (id_image_type_parent set) has no size of its own: it uses its
 * parent's. With high resolution on, every size gets a "-2x" twin of double dimensions, which srcset offers to
 * high-density screens.
 */
final class ImageSizes {

	public const PREFIX = 'bs-store-';

	/** BS_IMAGE_GENERATION_METHOD: fit both sides / follow the width / follow the height. */
	public const METHOD_AUTO   = 0;
	public const METHOD_WIDTH  = 1;
	public const METHOD_HEIGHT = 2;

	/** Entities a type can be used for (the image_type columns). */
	public const ENTITIES = array( 'products', 'categories', 'manufacturers', 'suppliers', 'stores' );

	/** Output formats the Images screen offers: setting value => MIME type. */
	public const FORMATS = array(
		'jpg'  => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	);

	/**
	 * Types by name.
	 *
	 * @var array<string,array<string,int|string>>
	 */
	private array $types = array();

	/**
	 * Types by id (to find an alias's parent).
	 *
	 * @var array<int,array<string,int|string>>
	 */
	private array $by_id = array();

	/**
	 * Constructor.
	 *
	 * @param array<int,array<string,mixed>> $rows   Rows of bs_store_image_type.
	 * @param int                            $method METHOD_*.
	 * @param bool                           $hidpi  Make double-size twins.
	 */
	public function __construct( array $rows, private readonly int $method, private readonly bool $hidpi ) {
		foreach ( $rows as $row ) {
			$type = array(
				'id'     => (int) ( $row['id_image_type'] ?? 0 ),
				'name'   => (string) ( $row['name'] ?? '' ),
				'width'  => max( 0, (int) ( $row['width'] ?? 0 ) ),
				'height' => max( 0, (int) ( $row['height'] ?? 0 ) ),
				'parent' => (int) ( $row['id_image_type_parent'] ?? 0 ),
			);
			foreach ( self::ENTITIES as $entity ) {
				$type[ $entity ] = (int) ! empty( $row[ $entity ] );
			}
			if ( '' !== $type['name'] ) {
				$this->types[ $type['name'] ] = $type;
				$this->by_id[ $type['id'] ]   = $type;
			}
		}
	}

	/**
	 * WordPress size name of a type name: prefixed, lower case, only letters, digits, - and _.
	 *
	 * @param string $name Type name.
	 */
	public static function size_name( string $name ): string {
		return self::PREFIX . trim( (string) preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( $name ) ), '-' );
	}

	/**
	 * MIME type of an output format setting, '' when unknown.
	 *
	 * @param string $format jpg | png | webp | avif.
	 */
	public static function mime( string $format ): string {
		return self::FORMATS[ $format ] ?? '';
	}

	/**
	 * Format of the copy kept for browsers without the chosen format: PNG stays PNG (transparency), anything else JPEG.
	 *
	 * @param string $source_mime MIME type of the uploaded file.
	 */
	public static function fallback_mime( string $source_mime ): string {
		return 'image/png' === $source_mime ? 'image/png' : 'image/jpeg';
	}

	/**
	 * Sizes to register: name => [width, height, crop]. A 0 side follows the other one.
	 *
	 * @return array<string,array{0:int,1:int,2:bool}>
	 */
	public function wp_sizes(): array {
		$sizes = array();
		foreach ( $this->own_types() as $type ) {
			$box  = $this->sides( $type['width'], $type['height'] );
			$name = self::size_name( $type['name'] );

			$sizes[ $name ] = array( $box[0], $box[1], false );
			if ( $this->hidpi ) {
				$sizes[ $name . '-2x' ] = array( $box[0] * 2, $box[1] * 2, false );
			}
		}

		return $sizes;
	}

	/**
	 * Size name of a type (an alias gives its parent's), null for an unknown type.
	 *
	 * @param string $name Type name.
	 */
	public function size( string $name ): ?string {
		$type = $this->resolve( $name );

		return null === $type ? null : self::size_name( (string) $type['name'] );
	}

	/**
	 * Box of a type [width, height] (an alias gives its parent's), null for an unknown type.
	 *
	 * @param string $name Type name.
	 * @return array{0:int,1:int}|null
	 */
	public function box( string $name ): ?array {
		$type = $this->resolve( $name );

		return null === $type ? null : array( (int) $type['width'], (int) $type['height'] );
	}

	/**
	 * Size names an entity's images need, optionally of one type only.
	 *
	 * @param string $entity  One of ENTITIES.
	 * @param int    $type_id Only this type, 0 for all.
	 * @return array<int,string>
	 */
	public function for_entity( string $entity, int $type_id = 0 ): array {
		if ( ! in_array( $entity, self::ENTITIES, true ) ) {
			return array();
		}
		$names = array();
		foreach ( $this->own_types() as $type ) {
			if ( 1 === $type[ $entity ] && ( 0 === $type_id || $type_id === $type['id'] ) ) {
				array_push( $names, ...$this->twins( (string) $type['name'] ) );
			}
		}

		return $names;
	}

	/**
	 * Every type name, aliases included.
	 *
	 * @return array<int,string>
	 */
	public function names(): array {
		return array_keys( $this->types );
	}

	/**
	 * Every store size name.
	 *
	 * @return array<int,string>
	 */
	public function all(): array {
		return array_keys( $this->wp_sizes() );
	}

	/**
	 * Types that are not aliases.
	 *
	 * @return array<int,array<string,int|string>>
	 */
	private function own_types(): array {
		return array_values( array_filter( $this->types, static fn( array $type ): bool => 0 === $type['parent'] ) );
	}

	/**
	 * The type itself, or the parent of an alias (one level, like thirty bees).
	 *
	 * @param string $name Type name.
	 * @return array<string,int|string>|null
	 */
	private function resolve( string $name ): ?array {
		$type = $this->types[ $name ] ?? null;
		if ( null !== $type && $type['parent'] > 0 ) {
			$type = $this->by_id[ $type['parent'] ] ?? null;
		}

		return null === $type || $type['parent'] > 0 ? null : $type;
	}

	/**
	 * The size name of a type and its -2x twin when high resolution is on.
	 *
	 * @param string $name Type name.
	 * @return array<int,string>
	 */
	private function twins( string $name ): array {
		$size = self::size_name( $name );

		return $this->hidpi ? array( $size, $size . '-2x' ) : array( $size );
	}

	/**
	 * Width and height to register for a box under the generation method.
	 *
	 * @param int $width  Box width.
	 * @param int $height Box height.
	 * @return array{0:int,1:int}
	 */
	private function sides( int $width, int $height ): array {
		return match ( $this->method ) {
			self::METHOD_WIDTH  => array( $width, 0 ),
			self::METHOD_HEIGHT => array( 0, $height ),
			default             => array( $width, $height ),
		};
	}
}
