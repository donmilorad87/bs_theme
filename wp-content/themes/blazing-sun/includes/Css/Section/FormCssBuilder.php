<?php
/**
 * FormCssBuilder — static input / textarea / submit styling.
 *
 * All colors come from the CSS variable layer; this builder emits no
 * theme-mod values of its own.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;

final class FormCssBuilder implements CssFragmentBuilder {

	public function render(): string {
		return "\n.bs-ct-sec .bs-sec-t::after {\n    background:linear-gradient(to right, var(--bs-topbar-bg-color) 30%, #ccc 30%);\n}\n.bs-cf input[type='text'],\n.bs-cf input[type='email'],\n.bs-cf input[type='tel'],\n.bs-cf textarea {\n    border:1px solid var(--bs-form-input-border-color);\n    background:var(--bs-form-input-bg-color);\n    color:var(--bs-paragraph-color);\n    font-size:14px;\n    transition:border-color 0.2s;\n}\n.bs-cf input:focus,\n.bs-cf textarea:focus {\n    border-color:var(--bs-topbar-bg-color);\n}\n.bs-cf-sub {\n    background:var(--bs-topbar-bg-color);\n    color:#fff;\n    font-size:14px;\n    font-weight:700;\n    text-transform:uppercase;\n    transition:background 0.2s;\n}\n.bs-cf-sub:hover {\n    background:var(--bs-form-submit-hover-color);\n}\n";
	}
}
