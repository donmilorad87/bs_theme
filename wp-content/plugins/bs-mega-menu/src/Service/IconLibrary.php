<?php
/**
 * The icons a category can use.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Service;

/**
 * Icon names, their labels for the builder and their SVG markup (assets/icons/<name>.svg).
 */
final class IconLibrary {

	/**
	 * SVG markup already read from disk in this request.
	 *
	 * @var array<string,string>
	 */
	private array $loaded = array();

	/**
	 * Constructor.
	 *
	 * @param string $icon_dir Absolute path of the icons folder.
	 */
	public function __construct( private readonly string $icon_dir ) {}

	/**
	 * Icon name => label shown in the builder.
	 *
	 * @return array<string,string>
	 */
	public function options(): array {
		return array(
			'gift'  => __( 'Gift', 'bs-mega-menu' ),
			'chip'  => __( 'Casino chip', 'bs-mega-menu' ),
			'spins' => __( 'Spins', 'bs-mega-menu' ),
			'dice'  => __( 'Dice', 'bs-mega-menu' ),
			'crown' => __( 'Crown', 'bs-mega-menu' ),
			'chart' => __( 'Chart', 'bs-mega-menu' ),
			'news'  => __( 'News', 'bs-mega-menu' ),
		);
	}

	/**
	 * Whether the name is one of the shipped icons.
	 *
	 * @param string $icon_key Icon name.
	 */
	public function is_valid( string $icon_key ): bool {
		return array_key_exists( $icon_key, $this->options() );
	}

	/**
	 * SVG markup of an icon, '' for an unknown name or a missing file.
	 *
	 * @param string $icon_key Icon name.
	 */
	public function svg( string $icon_key ): string {
		if ( ! $this->is_valid( $icon_key ) ) {
			return '';
		}
		if ( ! isset( $this->loaded[ $icon_key ] ) ) {
			$file = $this->icon_dir . '/' . $icon_key . '.svg';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- local file shipped with the plugin; the name is whitelisted above.
			$this->loaded[ $icon_key ] = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		}

		return $this->loaded[ $icon_key ];
	}

	/**
	 * Tags and attributes the icons use, for wp_kses() when printing them.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public function allowed_html(): array {
		return array(
			'svg'  => array(
				'xmlns'       => true,
				'viewbox'     => true,
				'fill'        => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'path' => array(
				'd'               => true,
				'fill'            => true,
				'fill-rule'       => true,
				'clip-rule'       => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
		);
	}
}
