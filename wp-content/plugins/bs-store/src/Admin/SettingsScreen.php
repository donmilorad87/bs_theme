<?php
/**
 * Description of an admin screen that edits settings (rows of the configuration table).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

/**
 * Fields are keyed by setting name (BS_…); the field spec is the one CrudScreen uses.
 */
final class SettingsScreen {

	/**
	 * Constructor.
	 *
	 * @param string                            $slug   Page slug, bs-store-….
	 * @param string                            $title  Menu and page title.
	 * @param array<string,array<string,mixed>> $fields Setting name => field spec.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $title,
		public readonly array $fields
	) {}
}
