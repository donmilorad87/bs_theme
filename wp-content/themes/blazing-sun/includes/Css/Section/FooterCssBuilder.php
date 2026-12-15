<?php
/**
 * FooterCssBuilder — static footer styling driven by CSS variables.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;

final class FooterCssBuilder implements CssFragmentBuilder {

	public function render(): string {
		return "\n.site-footer {\n    background:var(--bs-footer-bg-color);\n    color:var(--bs-footer-text-color);\n    font-size:14px;\n}\n.site-footer a {\n    color:var(--bs-footer-link-color);\n}\n.site-footer a:hover {\n    color:var(--bs-footer-link-hover-color);\n}\n.bs-fw-t {\n    color:var(--bs-footer-link-hover-color);\n    font-weight:700;\n    text-transform:uppercase;\n}\n.bs-wcp-lb,\n.bs-wci-lb {\n    color:var(--bs-footer-link-color);\n}\n.bs-ft-copy {\n    border-top-color:var(--bs-footer-link-color);\n    border-top-color:rgba(255,255,255,0.1);\n}\n";
	}
}
