<?php
/**
 * Description of a list-and-form admin screen for one model.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

use BlazingSun\Store\Model\ObjectModel;

/**
 * Field spec: label, type (text | number | switch | select | textarea | color | …), help, and for a select: options (array, or [model class, label column]) and empty (label of the "none" choice, value 0).
 * Display keys (docs/ADMIN-DESIGN.md): prefix / suffix (unit joined to the input), required (bool, adds the mark), section (heading of a new card starting at this field), badge (column holding a colour: the list draws this cell as a label in it).
 */
final class CrudScreen {

	/**
	 * Constructor.
	 *
	 * @param string                            $slug         Page slug, bs-store-….
	 * @param string                            $title        Menu and page title.
	 * @param class-string<ObjectModel>         $model        Model class.
	 * @param array<string,string>              $columns      List columns: model column => heading.
	 * @param array<string,array<string,mixed>> $fields       Form fields: model column => field spec.
	 * @param string                            $parent_field Set on a screen that only lists the rows of one parent (tax rules of a group): the column holding the parent id.
	 * @param string                            $parent_slug  Slug of the parent's screen; this screen's list is shown on the parent's edit form.
	 * @param \Closure|null                     $kpis         Key figures above the list: returns tiles for Ui\Kpi::row(); called only when the list is shown.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $title,
		public readonly string $model,
		public readonly array $columns,
		public readonly array $fields,
		public readonly string $parent_field = '',
		public readonly string $parent_slug = '',
		public readonly ?\Closure $kpis = null
	) {}
}
