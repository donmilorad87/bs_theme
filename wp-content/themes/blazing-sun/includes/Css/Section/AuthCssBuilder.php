<?php
/**
 * AuthCssBuilder — topbar-matching typography for auth links/labels.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CheckboxStylePropsResolver;
use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class AuthCssBuilder implements CssFragmentBuilder {

	public function __construct(
		private readonly ThemeModReader $reader,
		private readonly CheckboxStylePropsResolver $resolver,
	) {}

	public function render(): string {
		$size  = $this->reader->int( 'bs_topbar_links_size', 14 );
		$props = $this->resolver->resolve(
			$this->reader->bool( 'bs_topbar_links_bold', true ),
			$this->reader->bool( 'bs_topbar_links_italic', false ),
			$this->reader->bool( 'bs_topbar_links_uppercase', true ),
		);

		return "\n.bs-al-lk,\n.bs-al-gr,\n.bs-al-sep {\n    font-size:{$size}px;\n    {$props}\n}\n";
	}
}
