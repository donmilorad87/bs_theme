<?php
/**
 * Description of an admin screen with its own page class (product editor, order page, …).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

/**
 * The page class implements CustomScreenInterface; AdminController builds it with ( Configuration, plugin file ).
 */
final class CustomScreen {

	/**
	 * Constructor.
	 *
	 * @param string                              $slug    Page slug, bs-store-….
	 * @param string                              $title   Menu and page title.
	 * @param class-string<CustomScreenInterface> $handler Page class.
	 * @param bool                                $hidden  True for a page without a menu entry.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $title,
		public readonly string $handler,
		public readonly bool $hidden = false
	) {}
}
