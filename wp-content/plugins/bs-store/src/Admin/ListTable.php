<?php
/**
 * The list of a CrudScreen, built on WordPress' own list table, with thirty bees' list elements (docs/ADMIN-DESIGN.md):
 * a filter row in the header, green / red yes-no cells, coloured status labels, an Edit button with a ▾ menu,
 * bulk actions and a per-page choice.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\RowMenu;
use BlazingSun\Store\Admin\Ui\StatusIcon;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\ObjectModel;
use WP_List_Table;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/**
 * Columns, sorting, filters and row actions come from the screen description. A child list (rows of one parent, shown
 * on the parent's form) has no filters, checkboxes or bulk actions: it is not inside a form of its own.
 */
final class ListTable extends WP_List_Table {

	public const PER_PAGE_CHOICES = array( 20, 50, 100, 300 );

	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param CrudScreen $crud      Screen description.
	 * @param int        $parent_id For a child screen: id of the parent whose rows are listed.
	 */
	public function __construct(
		private readonly CrudScreen $crud,
		private readonly int $parent_id = 0
	) {
		parent::__construct(
			array(
				'singular' => $crud->slug . '-row',
				'plural'   => $crud->slug,
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns: checkbox, the screen's columns, actions.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		$columns = $this->is_child() ? array() : array( 'cb' => '<input type="checkbox">' );

		return $columns + $this->crud->columns + array( 'bs_actions' => __( 'Actions', 'bs-store' ) );
	}

	/**
	 * Every column of the screen can be sorted.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		$sortable = array();
		foreach ( array_keys( $this->crud->columns ) as $field ) {
			$sortable[ $field ] = array( $field, false );
		}

		return $sortable;
	}

	/**
	 * Loads the rows of the current page.
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), (string) array_key_first( $this->crud->columns ) );

		$per_page = $this->per_page();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- sorting, search and paging of a list; nothing is changed.
		$args = array(
			'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : (string) array_key_first( $this->crud->columns ),
			'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'asc',
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'paged'    => $this->get_pagenum(),
			'per_page' => $per_page,
			'where'    => array(),
			'like'     => array(),
		);
		// phpcs:enable
		$types = $this->crud->model::definition()['fields'];
		foreach ( $this->filters() as $field => $value ) {
			$exact = ObjectModel::TYPE_BOOL === $types[ $field ]['type'] || 'select' === ( $this->crud->fields[ $field ]['type'] ?? '' )
				|| ( in_array( $types[ $field ]['type'], array( ObjectModel::TYPE_INT, ObjectModel::TYPE_FLOAT ), true ) && is_numeric( $value ) );
			if ( $exact ) {
				$args['where'][ $field ] = $value;
			} else {
				$args['like'][ $field ] = $value;
			}
		}
		if ( $this->is_child() ) {
			$args['where'] = array( $this->crud->parent_field => $this->parent_id );
		}

		$page        = $this->crud->model::paginate( $args );
		$this->items = $page['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $page['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Number of rows found (the card heading shows it).
	 */
	public function total(): int {
		return (int) $this->get_pagination_arg( 'total_items' );
	}

	/**
	 * Whether any column filter is set.
	 */
	public function filtered(): bool {
		return array() !== $this->filters();
	}

	/**
	 * Empty list: an icon, a sentence and the button that adds the first row.
	 */
	public function no_items() {
		if ( $this->filtered() ) {
			echo EmptyState::html( __( 'Nothing matches these filters.', 'bs-store' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState.
			return;
		}
		$add = Toolbar::button( __( 'Add new', 'bs-store' ), AdminController::screen_url( $this->crud, array( 'action' => 'new' ) + $this->parent_arg() ), 'plus-alt2', true );
		echo EmptyState::html( __( 'Nothing here yet.', 'bs-store' ), $add ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState and Toolbar.
	}

	/**
	 * Checkbox of a row, for the bulk actions.
	 *
	 * @param ObjectModel $item Row.
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="bs-store-row-%1$d">%2$s</label><input type="checkbox" id="bs-store-row-%1$d" name="ids[]" value="%1$d">',
			$item->id(),
			esc_html( $this->row_name( $item ) )
		);
	}

	/**
	 * One cell: a yes/no column is a green / red icon that switches it, a select column shows the label of its value,
	 * a colour a swatch, a column with a badge colour a coloured label; the first column links to the edit form.
	 *
	 * @param ObjectModel $item        Row.
	 * @param string      $column_name Model column.
	 */
	protected function column_default( $item, $column_name ) {
		$value = $item->get( $column_name );
		$type  = $this->crud->model::definition()['fields'][ $column_name ]['type'];
		$spec  = $this->crud->fields[ $column_name ] ?? array();

		if ( ObjectModel::TYPE_BOOL === $type ) {
			return StatusIcon::html( 1 === $value, AdminController::action_url( 'toggle', $this->crud, $item->id(), array( 'field' => $column_name ) + $this->parent_arg() ) );
		}
		if ( 'color' === ( $spec['type'] ?? '' ) ) {
			return Badge::status( (string) $value, (string) $value );
		}
		$text = 'select' === ( $spec['type'] ?? '' ) ? (string) ( $this->options( $column_name )[ $value ] ?? '—' ) : (string) $value;
		$html = isset( $spec['badge'] ) ? Badge::status( $text, (string) $item->get( $spec['badge'] ) ) : esc_html( $text );
		if ( array_key_first( $this->crud->columns ) === $column_name ) {
			return '<a class="row-title" href="' . esc_url( $this->edit_url( $item ) ) . '">' . ( '' === $text ? esc_html__( '(no name)', 'bs-store' ) : $html ) . '</a>';
		}

		return $html;
	}

	/**
	 * Edit button and the ▾ menu with Delete and any action a page adds.
	 *
	 * @param ObjectModel $item Row.
	 */
	protected function column_bs_actions( $item ) {
		$actions = array(
			'delete' => sprintf(
				'<a href="%s" class="submitdelete" data-bs-store-confirm="%s">%s</a>',
				esc_url( AdminController::action_url( 'delete', $this->crud, $item->id(), $this->parent_arg() ) ),
				esc_attr__( 'Delete this item?', 'bs-store' ),
				esc_html__( 'Delete', 'bs-store' )
			),
		);
		// Lets a page add its own link to a list (the customer view adds "View" to the customers list); values are HTML, escaped by whoever adds them.
		$actions = (array) apply_filters( 'bs_store_row_actions', $actions, $item, $this->crud );

		return RowMenu::html( $this->edit_url( $item ), $actions, $this->row_name( $item ) );
	}

	/**
	 * Header row, then (in the head only) the filter row.
	 *
	 * @param bool $with_id Whether this is the head (true) or the foot of the table.
	 */
	public function print_column_headers( $with_id = true ) {
		parent::print_column_headers( $with_id );
		if ( ! $with_id || $this->is_child() ) {
			return;
		}
		echo '</tr><tr class="bs-store-filters">';
		$filters = $this->filters();
		$primary = (string) array_key_first( $this->crud->columns );
		foreach ( array_keys( $this->get_columns() ) as $column ) {
			echo '<td class="column-' . esc_attr( $column ) . ( $primary === $column ? ' column-primary' : '' ) . '">';
			if ( 'bs_actions' === $column ) {
				echo '<button type="submit" class="button button-small">' . esc_html__( 'Search', 'bs-store' ) . '</button>';
				if ( array() !== $filters ) {
					echo ' <a class="bs-store-filters__reset" href="' . esc_url( AdminController::screen_url( $this->crud ) ) . '">' . esc_html__( 'Reset', 'bs-store' ) . '</a>';
				}
			} elseif ( 'cb' !== $column ) {
				$this->filter_control( $column, $filters[ $column ] ?? '' );
			}
			echo '</td>';
		}
	}

	/**
	 * Bulk actions, below the list as in thirty bees (so Enter in a filter box searches instead of running them).
	 *
	 * @param string $which top | bottom.
	 */
	protected function bulk_actions( $which = '' ) {
		if ( 'bottom' !== $which || $this->is_child() ) {
			return;
		}
		echo '<label for="bs-store-bulk" class="screen-reader-text">' . esc_html__( 'Action for the ticked rows', 'bs-store' ) . '</label>';
		echo '<select id="bs-store-bulk" name="bs_bulk"><option value="">' . esc_html__( 'Bulk actions', 'bs-store' ) . '</option>';
		foreach ( $this->bulk_choices() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		printf(
			'<button type="submit" class="button" name="action" value="bs_store_bulk" formmethod="post" formaction="%s" data-bs-store-confirm="%s">%s</button>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Apply this action to the ticked rows?', 'bs-store' ),
			esc_html__( 'Apply', 'bs-store' )
		);
	}

	/**
	 * Bulk actions: delete, and switching each yes/no column of the list on or off.
	 *
	 * @return array<string,string> Value => label.
	 */
	public function bulk_choices(): array {
		$choices = array( 'delete' => __( 'Delete', 'bs-store' ) );
		$types   = $this->crud->model::definition()['fields'];
		foreach ( $this->crud->columns as $field => $heading ) {
			if ( ObjectModel::TYPE_BOOL === $types[ $field ]['type'] ) {
				/* translators: %s: column heading, e.g. Enabled. */
				$choices[ 'on-' . $field ] = sprintf( __( '%s: yes', 'bs-store' ), $heading );
				/* translators: %s: column heading, e.g. Enabled. */
				$choices[ 'off-' . $field ] = sprintf( __( '%s: no', 'bs-store' ), $heading );
			}
		}

		return $choices;
	}

	/**
	 * Rows per page, next to the pager.
	 *
	 * @param string $which top | bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which || $this->is_child() ) {
			return;
		}
		echo '<div class="alignleft actions bs-store-perpage"><label for="bs-store-per-page">' . esc_html__( 'Show', 'bs-store' ) . '</label> ';
		echo '<select id="bs-store-per-page" name="per_page" data-bs-store-autosubmit>';
		foreach ( self::PER_PAGE_CHOICES as $choice ) {
			echo '<option value="' . esc_attr( (string) $choice ) . '"' . selected( $choice, $this->per_page(), false ) . '>' . esc_html( (string) $choice ) . '</option>';
		}
		echo '</select> <span>' . esc_html__( 'per page', 'bs-store' ) . '</span>';
		echo '<noscript><button type="submit" class="button button-small">' . esc_html__( 'Show', 'bs-store' ) . '</button></noscript></div>';
	}

	/**
	 * Filter box of one column: yes / no and select columns get a choice, the others a text box.
	 *
	 * @param string $column Model column.
	 * @param string $value  Current filter.
	 */
	private function filter_control( string $column, string $value ): void {
		$name = 'bs_filter[' . $column . ']';
		/* translators: %s: column heading. */
		$label   = sprintf( __( 'Filter by %s', 'bs-store' ), wp_strip_all_tags( $this->crud->columns[ $column ] ) );
		$choices = null;
		if ( ObjectModel::TYPE_BOOL === $this->crud->model::definition()['fields'][ $column ]['type'] ) {
			$choices = array(
				'1' => __( 'Yes', 'bs-store' ),
				'0' => __( 'No', 'bs-store' ),
			);
		} elseif ( 'select' === ( $this->crud->fields[ $column ]['type'] ?? '' ) ) {
			$choices = $this->options( $column );
		}
		if ( null === $choices ) {
			echo '<input type="search" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $label ) . '">';
			return;
		}
		echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '" data-bs-store-autosubmit><option value="">—</option>';
		foreach ( $choices as $key => $text ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $key, $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Column filters from the address: only the list's own columns, empty ones dropped.
	 *
	 * @return array<string,string>
	 */
	private function filters(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- list filters; each value is sanitised below.
		$raw     = isset( $_GET['bs_filter'] ) && is_array( $_GET['bs_filter'] ) ? wp_unslash( $_GET['bs_filter'] ) : array();
		$filters = array();
		foreach ( $this->is_child() ? array() : array_keys( $this->crud->columns ) as $column ) {
			$value = isset( $raw[ $column ] ) && is_scalar( $raw[ $column ] ) ? trim( sanitize_text_field( (string) $raw[ $column ] ) ) : '';
			if ( '' !== $value ) {
				$filters[ $column ] = $value;
			}
		}

		return $filters;
	}

	/**
	 * Rows per page chosen in the address, one of PER_PAGE_CHOICES.
	 */
	private function per_page(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging of a list.
		$asked = isset( $_GET['per_page'] ) ? absint( wp_unslash( $_GET['per_page'] ) ) : self::PER_PAGE;

		return in_array( $asked, self::PER_PAGE_CHOICES, true ) ? $asked : self::PER_PAGE;
	}

	/**
	 * Whether this list shows the rows of one parent (on the parent's form).
	 */
	private function is_child(): bool {
		return '' !== $this->crud->parent_field;
	}

	/**
	 * Address of a row's edit form.
	 *
	 * @param ObjectModel $item Row.
	 */
	private function edit_url( ObjectModel $item ): string {
		return AdminController::screen_url(
			$this->crud,
			array(
				'action' => 'edit',
				'id'     => $item->id(),
			) + $this->parent_arg()
		);
	}

	/**
	 * Text naming a row for screen readers: its first column, or its id.
	 *
	 * @param ObjectModel $item Row.
	 */
	private function row_name( ObjectModel $item ): string {
		$first = (string) array_key_first( $this->crud->columns );
		$value = $item->get( $first );
		$text  = 'select' === ( $this->crud->fields[ $first ]['type'] ?? '' ) ? (string) ( $this->options( $first )[ $value ] ?? '' ) : (string) $value;

		return '' !== $text ? $text : '#' . $item->id();
	}

	/**
	 * Query argument that keeps a child row tied to its parent.
	 *
	 * @return array<string,int>
	 */
	private function parent_arg(): array {
		return $this->parent_id > 0 ? array( 'parent' => $this->parent_id ) : array();
	}

	/**
	 * Choices of a select column, loaded once per list.
	 *
	 * @param string $field Model column.
	 * @return array<int|string,string>
	 */
	private function options( string $field ): array {
		static $cache = array();
		$key          = $this->crud->slug . ':' . $field;
		if ( ! isset( $cache[ $key ] ) ) {
			$cache[ $key ] = Screens::options( $this->crud->fields[ $field ] );
		}

		return $cache[ $key ];
	}
}
