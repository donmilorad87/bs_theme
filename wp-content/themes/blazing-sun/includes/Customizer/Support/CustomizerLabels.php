<?php
/**
 * CustomizerLabels — static map of English Customizer labels to their
 * translated versions.
 *
 * Section classes pass bare English strings like "Border Color" into
 * ControlFactory. Because the same label is reused across sections we can't
 * wrap each call site — so ControlFactory looks the label up here. Each
 * entry is a literal `__()` call so xgettext and PHPCS both see the msgid,
 * and so the .po file can be built with hand-kept translations.
 *
 * Add a new entry here whenever a new raw label appears in any
 * `ControlFactory::*()` call site.
 *
 * @package BlazingSun\Customizer\Support
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Support;

final class CustomizerLabels {

	/** @var array<string, string>|null */
	private static ?array $cache = null;

	/**
	 * @return array<string, string>
	 */
	public static function map(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		self::$cache = array(
			/* Color / background */
			'Background Color'                  => __( 'Background Color', 'blazing-sun' ),
			'Accent Color'                      => __( 'Accent Color', 'blazing-sun' ),
			'Active Color'                      => __( 'Active Color', 'blazing-sun' ),
			'Active Underline Color'            => __( 'Active Underline Color', 'blazing-sun' ),
			'Border Color'                      => __( 'Border Color', 'blazing-sun' ),
			'Color'                             => __( 'Color', 'blazing-sun' ),
			'Focus Ring'                        => __( 'Focus Ring', 'blazing-sun' ),
			'Icon Background'                   => __( 'Icon Background', 'blazing-sun' ),
			'Icon Fill'                         => __( 'Icon Fill', 'blazing-sun' ),
			'Link Color'                        => __( 'Link Color', 'blazing-sun' ),
			'Link Hover Color'                  => __( 'Link Hover Color', 'blazing-sun' ),
			'Site Title Color'                  => __( 'Site Title Color', 'blazing-sun' ),
			'Submit Hover Color'                => __( 'Submit Hover Color', 'blazing-sun' ),
			'Text Color'                        => __( 'Text Color', 'blazing-sun' ),
			'Title Color'                       => __( 'Title Color', 'blazing-sun' ),

			/* Sizing */
			'Border Radius'                     => __( 'Border Radius', 'blazing-sun' ),
			'Border Width'                      => __( 'Border Width', 'blazing-sun' ),
			'Container Max Width'               => __( 'Container Max Width', 'blazing-sun' ),
			'Font Size'                         => __( 'Font Size', 'blazing-sun' ),
			'Icon Height'                       => __( 'Icon Height', 'blazing-sun' ),
			'Icon Width'                        => __( 'Icon Width', 'blazing-sun' ),
			'Logo Height'                       => __( 'Logo Height', 'blazing-sun' ),
			'Text Font Size'                    => __( 'Text Font Size', 'blazing-sun' ),
			'Title Font Size'                   => __( 'Title Font Size', 'blazing-sun' ),

			/* Margins */
			'Margin Bottom'                     => __( 'Margin Bottom', 'blazing-sun' ),
			'Margin Left'                       => __( 'Margin Left', 'blazing-sun' ),
			'Margin Right'                      => __( 'Margin Right', 'blazing-sun' ),
			'Margin Top'                        => __( 'Margin Top', 'blazing-sun' ),
			'Logo Margin Bottom'                => __( 'Logo Margin Bottom', 'blazing-sun' ),
			'Logo Margin Left'                  => __( 'Logo Margin Left', 'blazing-sun' ),
			'Logo Margin Right'                 => __( 'Logo Margin Right', 'blazing-sun' ),
			'Logo Margin Top'                   => __( 'Logo Margin Top', 'blazing-sun' ),

			/* Top bar */
			'Call Label'                        => __( 'Call Label', 'blazing-sun' ),
			'Call Label Color'                  => __( 'Call Label Color', 'blazing-sun' ),
			'Call Label Margin Left'            => __( 'Call Label Margin Left', 'blazing-sun' ),
			'Call Label Margin Right'           => __( 'Call Label Margin Right', 'blazing-sun' ),
			'Call Label Margin Top'             => __( 'Call Label Margin Top', 'blazing-sun' ),
			'Call Label Size'                   => __( 'Call Label Size', 'blazing-sun' ),
			'Phone Number'                      => __( 'Phone Number', 'blazing-sun' ),
			'Phone Number Color'                => __( 'Phone Number Color', 'blazing-sun' ),
			'Phone Number Margin Left'          => __( 'Phone Number Margin Left', 'blazing-sun' ),
			'Phone Number Margin Right'         => __( 'Phone Number Margin Right', 'blazing-sun' ),
			'Phone Number Margin Top'           => __( 'Phone Number Margin Top', 'blazing-sun' ),
			'Phone Number Size'                 => __( 'Phone Number Size', 'blazing-sun' ),
			'Top Bar Menu'                      => __( 'Top Bar Menu', 'blazing-sun' ),
			'Top Bar Menu Color'                => __( 'Top Bar Menu Color', 'blazing-sun' ),
			'Top Bar Menu Font Size'            => __( 'Top Bar Menu Font Size', 'blazing-sun' ),
			'Top Bar Menu Hover Color'          => __( 'Top Bar Menu Hover Color', 'blazing-sun' ),
			'Top Bar Menu Margin Left'          => __( 'Top Bar Menu Margin Left', 'blazing-sun' ),
			'Top Bar Menu Margin Right'         => __( 'Top Bar Menu Margin Right', 'blazing-sun' ),
			'Top Bar Menu Margin Top'           => __( 'Top Bar Menu Margin Top', 'blazing-sun' ),

			/* Menus */
			'Menu'                              => __( 'Menu', 'blazing-sun' ),
			'Submenu'                           => __( 'Submenu', 'blazing-sun' ),
			'Submenu Background'                => __( 'Submenu Background', 'blazing-sun' ),
			'Submenu Hover Background'          => __( 'Submenu Hover Background', 'blazing-sun' ),

			/* Search */
			'Input Background'                  => __( 'Input Background', 'blazing-sun' ),
			'Input Border'                      => __( 'Input Border', 'blazing-sun' ),
			'Input Border Color'                => __( 'Input Border Color', 'blazing-sun' ),
			'Input Text'                        => __( 'Input Text', 'blazing-sun' ),
			'Dropdown Background'               => __( 'Dropdown Background', 'blazing-sun' ),
			'Dropdown Border'                   => __( 'Dropdown Border', 'blazing-sun' ),
			'Dropdown Title'                    => __( 'Dropdown Title', 'blazing-sun' ),
			'Dropdown Excerpt'                  => __( 'Dropdown Excerpt', 'blazing-sun' ),
			'Item Hover Background'             => __( 'Item Hover Background', 'blazing-sun' ),
			'Matched-word Highlight Background' => __( 'Matched-word Highlight Background', 'blazing-sun' ),
			'Matched-word Highlight Text'       => __( 'Matched-word Highlight Text', 'blazing-sun' ),
			'Placeholder'                       => __( 'Placeholder', 'blazing-sun' ),

			/* Scrollbar */
			'Scrollbar Thumb'                   => __( 'Scrollbar Thumb', 'blazing-sun' ),
			'Scrollbar Thumb (Hover)'           => __( 'Scrollbar Thumb (Hover)', 'blazing-sun' ),
			'Scrollbar Thumb Radius (px)'       => __( 'Scrollbar Thumb Radius (px)', 'blazing-sun' ),
			'Scrollbar Track'                   => __( 'Scrollbar Track', 'blazing-sun' ),
			'Scrollbar Width (px)'              => __( 'Scrollbar Width (px)', 'blazing-sun' ),
		);

		return self::$cache;
	}
}
