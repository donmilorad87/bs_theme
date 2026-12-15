<?php
/**
 * VariablesCssBuilder — emits `:root,[data-theme="light"]` + `[data-theme="dark"]`
 * custom-property blocks from the ColorVariableMap.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\ColorVariableMap;
use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class VariablesCssBuilder implements CssFragmentBuilder {

	private const MAX_VARIABLES = 100;

	public function __construct(
		private readonly ColorVariableMap $map,
		private readonly ThemeModReader $reader,
	) {}

	public function render(): string {
		$entries = $this->map->entries();
		assert( count( $entries ) > 0, 'Color variable map must not be empty' );

		$light = '';
		$dark  = '';
		$count = 0;

		foreach ( $entries as $var_name => $config ) {
			if ( $count >= self::MAX_VARIABLES ) {
				break;
			}
			++$count;

			$light_val = $this->reader->string( $config[0], $config[1] );
			$dark_val  = $this->reader->string( $config[2], $config[3] );

			$light .= "    {$var_name}:{$light_val};\n";
			$dark  .= "    {$var_name}:{$dark_val};\n";
		}

		return "\n:root,\n[data-theme=\"light\"] {\n    color-scheme:light;\n{$light}}\n[data-theme=\"dark\"] {\n    color-scheme:dark;\n{$dark}}\n";
	}
}
