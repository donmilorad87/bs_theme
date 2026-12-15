<?php

namespace BlazingSun\Contracts;

interface AjaxHandler {

	/**
	 * Return the AJAX actions this handler responds to.
	 *
	 * Each key is the wp_ajax_ action suffix.
	 * Each value is the method name on this class.
	 *
	 * @return array<string, string>
	 */
	public function actions(): array;
}
