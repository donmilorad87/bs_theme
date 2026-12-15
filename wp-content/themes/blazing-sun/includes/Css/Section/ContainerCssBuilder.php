<?php
/**
 * ContainerCssBuilder — max-width rule for topbar/header/breadcrumb/footer containers.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class ContainerCssBuilder implements CssFragmentBuilder {

	private const MIN_WIDTH = 800;
	private const MAX_WIDTH = 1920;

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$max_width = max( self::MIN_WIDTH, min( self::MAX_WIDTH, $this->reader->int( 'bs_container_max_width', 1200 ) ) );

		return "\n.bs-tb-c,\n.bs-hd-c,\n.bs-bc,\n.bs-ft-w .bs-c,\n.bs-ft-copy .bs-c {\n    max-width:{$max_width}px;\n}\n";
	}
}
