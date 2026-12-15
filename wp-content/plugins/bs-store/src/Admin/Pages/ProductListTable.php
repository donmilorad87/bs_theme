<?php
/**
 * The product list: cover, name, reference, category, prices, quantity, status; search, category filter, bulk actions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Admin\Ui\RowMenu;
use BlazingSun\Store\Admin\Ui\StatusIcon;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Money;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\TaxCalculator;
use WP_List_Table;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/**
 * Rows are arrays from ProductRepository::admin_page().
 */
final class ProductListTable extends WP_List_Table {

	/** List name; the bulk nonce is "bulk-products". */
	public const PLURAL = 'products';

	private const PER_PAGE = 50;

	/**
	 * Tax rate of each tax rules group for the shop's country.
	 *
	 * @var array<int,float>
	 */
	private array $rates = array();

	/**
	 * Display settings of the default currency (format, sign, blank, decimals, decimal_places).
	 *
	 * @var array<string,mixed>
	 */
	private array $currency = array(
		'format'         => 2,
		'sign'           => '',
		'blank'          => 1,
		'decimals'       => 1,
		'decimal_places' => 2,
	);

	/**
	 * Constructor.
	 *
	 * @param ProductRepository $products Product reads.
	 * @param Configuration     $config   Store settings.
	 */
	public function __construct(
		private readonly ProductRepository $products,
		private readonly Configuration $config
	) {
		parent::__construct(
			array(
				'singular' => 'product',
				'plural'   => self::PLURAL,
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'          => '<input type="checkbox">',
			'id_product'  => __( 'ID', 'bs-store' ),
			'cover'       => __( 'Image', 'bs-store' ),
			'name'        => __( 'Name', 'bs-store' ),
			'reference'   => __( 'Reference', 'bs-store' ),
			'category'    => __( 'Category', 'bs-store' ),
			'price'       => __( 'Base price', 'bs-store' ),
			'price_final' => __( 'Final price', 'bs-store' ),
			'quantity'    => __( 'Quantity', 'bs-store' ),
			'active'      => __( 'Status', 'bs-store' ),
			'bs_actions'  => __( 'Actions', 'bs-store' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		$sortable = array();
		foreach ( array( 'id_product', 'name', 'reference', 'category', 'price', 'quantity', 'active' ) as $column ) {
			$sortable[ $column ] = array( $column, 'id_product' === $column );
		}

		return $sortable;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'enable'  => __( 'Enable', 'bs-store' ),
			'disable' => __( 'Disable', 'bs-store' ),
			'delete'  => __( 'Delete', 'bs-store' ),
		);
	}

	/**
	 * Loads the rows of the current page.
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- sorting, filtering and paging a list; nothing is changed.
		$page = $this->products->admin_page(
			array(
				'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'category' => isset( $_GET['category'] ) ? absint( wp_unslash( $_GET['category'] ) ) : 0,
				'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id_product',
				'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc',
				'paged'    => $this->get_pagenum(),
				'per_page' => self::PER_PAGE,
			)
		);
		// phpcs:enable
		$this->items = $page['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $page['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
		$currency = Currency::find( (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '0' ) );
		foreach ( null === $currency ? array() : array_keys( $this->currency ) as $column ) {
			$this->currency[ $column ] = $currency->get( $column );
		}
		// shortcut: final price = base price + the tax of the shop's country, no specific prices; the price engine replaces this.
		$country    = (int) $this->config->get( 'BS_COUNTRY_DEFAULT', '0' );
		$calculator = new TaxCalculator();
		foreach ( $this->products->tax_rules( array_column( $this->items, 'id_tax_rules_group' ) ) as $group => $rules ) {
			$this->rates[ $group ] = $calculator->rate( $rules, $country, 0, '' );
		}
	}

	/**
	 * Text shown for an empty list.
	 */
	public function no_items() {
		esc_html_e( 'No products found.', 'bs-store' );
	}

	/**
	 * Category filter above the list.
	 *
	 * @param string $which top | bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the filter's current value.
		$current = isset( $_GET['category'] ) ? absint( wp_unslash( $_GET['category'] ) ) : 0;
		?>
		<div class="alignleft actions">
			<label class="screen-reader-text" for="bs-store-product-category"><?php esc_html_e( 'Filter by category', 'bs-store' ); ?></label>
			<select id="bs-store-product-category" name="category">
				<option value="0"><?php esc_html_e( 'All categories', 'bs-store' ); ?></option>
				<?php foreach ( Category::options() as $id => $label ) : ?>
					<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $id, $current ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'bs-store' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Checkbox cell.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="product[]" value="%1$d" aria-label="%2$s">',
			(int) $item['id_product'],
			/* translators: %s: product name. */
			esc_attr( sprintf( __( 'Select %s', 'bs-store' ), $item['name'] ) )
		);
	}

	/**
	 * Cover thumbnail.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_cover( $item ) {
		return $item['cover'] > 0 ? StoreImages::current()->html( (int) $item['cover'], 'small', '', array( 'class' => 'bs-store-thumb' ) ) : '—';
	}

	/**
	 * Status switch.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_active( $item ) {
		return StatusIcon::html( 1 === $item['active'], ProductPage::action_url( 'toggle', (int) $item['id_product'] ) );
	}

	/**
	 * Other cells.
	 *
	 * @param array<string,mixed> $item        Row.
	 * @param string              $column_name Column.
	 */
	protected function column_default( $item, $column_name ) {
		return match ( $column_name ) {
			'name'        => sprintf( '<strong><a href="%s">%s</a></strong>', esc_url( $this->edit_url( $item ) ), esc_html( $item['name'] ) ),
			'price'       => esc_html( Money::format( (float) $item['price'], $this->currency ) ),
			'price_final' => esc_html( Money::format( ( new TaxCalculator() )->add( (float) $item['price'], $this->rates[ $item['id_tax_rules_group'] ] ?? 0.0 ), $this->currency ) ),
			default       => esc_html( (string) ( $item[ $column_name ] ?? '' ) ),
		};
	}

	/**
	 * Edit button with Duplicate and Delete in its ▾ menu, at the end of the row.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_bs_actions( $item ) {
		$id = (int) $item['id_product'];

		return RowMenu::html(
			$this->edit_url( $item ),
			array(
				'duplicate' => sprintf( '<a href="%s">%s</a>', esc_url( ProductPage::action_url( 'duplicate', $id ) ), esc_html__( 'Duplicate', 'bs-store' ) ),
				'delete'    => sprintf(
					'<a href="%s" class="submitdelete" data-bs-store-confirm="%s">%s</a>',
					esc_url( ProductPage::action_url( 'delete', $id ) ),
					esc_attr__( 'Delete this product with its images, combinations and prices?', 'bs-store' ),
					esc_html__( 'Delete', 'bs-store' )
				),
			),
			(string) $item['name']
		);
	}

	/**
	 * Editor address of a row.
	 *
	 * @param array<string,mixed> $item Row.
	 */
	private function edit_url( array $item ): string {
		return ProductPage::url(
			array(
				'action' => 'edit',
				'id'     => (int) $item['id_product'],
			)
		);
	}
}
