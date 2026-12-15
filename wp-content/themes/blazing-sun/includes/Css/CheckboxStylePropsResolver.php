<?php
/**
 * CheckboxStylePropsResolver — formats three font-style checkboxes
 * (bold / italic / uppercase) into a compact CSS property string.
 *
 * Used by several section builders that surface the same
 * "font variant" trio in the Customizer.
 *
 * @package BlazingSun\Css
 */

declare(strict_types=1);

namespace BlazingSun\Css;

final class CheckboxStylePropsResolver {

	public function resolve( bool $bold, bool $italic, bool $uppercase ): string {
		$weight    = $bold ? 'font-weight:700;' : 'font-weight:400;';
		$style     = $italic ? 'font-style:italic;' : 'font-style:normal;';
		$transform = $uppercase ? 'text-transform:uppercase;' : 'text-transform:none;';
		return $weight . $style . $transform;
	}
}
