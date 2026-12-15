<?php
/**
 * Product editor, Combinations tab: the product's combinations (size, colour, …), one combination's form and the generator.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\StockManagementPage;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\AttributeGroup;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\CombinationGenerator;
use BlazingSun\Store\Service\CombinationService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;

/**
 * Combinations are saved on their own, not with the product's Save: the tab's fields belong (form="…") to two small forms
 * printed after the page, which post to the admin_post_bs_store_combination_* handlers below and come back to this tab.
 */
final class CombinationsTab implements TabInterface {

	/** Nonce action of every combination handler. */
	private const NONCE = 'bs_store_combination';

	/** Form of one combination. */
	private const FORM = 'bs-store-combination';

	/** Form of the generator. */
	private const GENERATOR_FORM = 'bs-store-combination-generator';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Tab id.
	 */
	public function slug(): string {
		return 'combinations';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Combinations', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 60;
	}

	/**
	 * The handlers of the combination forms and links; called by ProductPage::register().
	 */
	public function register(): void {
		foreach ( array( 'save', 'generate', 'delete', 'default' ) as $action ) {
			add_action( 'admin_post_bs_store_combination_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	/**
	 * Nothing: combinations are saved by their own forms.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		return array();
	}

	/**
	 * Nothing: combinations are saved by their own forms.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		return array();
	}

	/**
	 * Columns of a combination from its posted fields, or the reasons they are refused.
	 *
	 * @param array<string,mixed> $posted combi[…] fields, unslashed.
	 * @return array{row:array<string,int|float|string>,quantity:int|null,errors:array<string,string>}
	 */
	public static function read( array $posted ): array {
		$text   = static fn( string $field ): string => is_scalar( $posted[ $field ] ?? null ) ? trim( sanitize_text_field( (string) $posted[ $field ] ) ) : '';
		$errors = array();
		$row    = array(
			'reference'      => $text( 'reference' ),
			'ean13'          => $text( 'ean13' ),
			'upc'            => $text( 'upc' ),
			'available_date' => $text( 'available_date' ),
		);
		if ( 1 !== preg_match( '/^[0-9]{0,13}$/', $row['ean13'] ) ) {
			$errors['ean13'] = __( 'The EAN-13 barcode is up to 13 digits.', 'bs-store' );
		}
		if ( 1 !== preg_match( '/^[0-9]{0,12}$/', $row['upc'] ) ) {
			$errors['upc'] = __( 'The UPC barcode is up to 12 digits.', 'bs-store' );
		}
		foreach ( array( 'wholesale_price', 'ecotax' ) as $field ) {
			$row[ $field ] = (float) ProductFields::decimal( $posted[ $field ] ?? '' );
			if ( null === ProductFields::decimal( $posted[ $field ] ?? '' ) ) {
				$errors[ $field ] = __( 'Cost price and eco-tax must be numbers of 0 or more.', 'bs-store' );
			}
		}
		$amount       = ProductFields::decimal( $posted['price'] ?? '' );
		$row['price'] = CombinationService::price_impact( (string) ( $posted['price_type'] ?? 'none' ), (float) $amount );
		if ( null === $amount ) {
			$errors['price'] = __( 'The price impact must be a number of 0 or more; choose increase or reduction for its direction.', 'bs-store' );
		}
		foreach ( array( 'weight', 'unit_price_impact' ) as $field ) {
			$row[ $field ] = (float) self::signed( $posted[ $field ] ?? '' );
			if ( null === self::signed( $posted[ $field ] ?? '' ) ) {
				$errors[ $field ] = __( 'Weight and unit price impacts must be numbers; use a minus sign for less.', 'bs-store' );
			}
		}
		$row['minimal_quantity'] = '' === $text( 'minimal_quantity' ) ? 1 : (int) $text( 'minimal_quantity' );
		if ( 1 !== preg_match( '/^[0-9]*$/', $text( 'minimal_quantity' ) ) || $row['minimal_quantity'] < 1 ) {
			$errors['minimal_quantity'] = __( 'The minimum quantity must be a whole number of 1 or more.', 'bs-store' );
		}
		if ( '' !== $row['available_date'] && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['available_date'] ) ) {
			$errors['available_date'] = __( 'Enter the date as shown by the date picker.', 'bs-store' );
		}
		$quantity = $text( 'quantity' );
		if ( '' !== $quantity && 1 !== preg_match( '/^-?[0-9]{1,9}$/', $quantity ) ) {
			$errors['quantity'] = __( 'The quantity must be a whole number.', 'bs-store' );
		}

		return array(
			'row'      => $row,
			'quantity' => '' === $quantity || isset( $errors['quantity'] ) ? null : (int) $quantity,
			'errors'   => $errors,
		);
	}

	/**
	 * Prints the list, the combination form and the generator.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$notice = $this->take_notice( $product->id() );
		if ( null !== $notice ) {
			printf( '<div class="bs-admin-notice bs-admin-notice--%1$s" role="status">%2$s</div>', esc_attr( $notice['type'] ), esc_html( $notice['text'] ) );
		}
		$attributes = self::attributes();
		$this->render_list( $product, $attributes );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which combination the form shows.
		$editing = Combination::find( isset( $_GET['combination'] ) ? absint( wp_unslash( $_GET['combination'] ) ) : 0 );
		$editing = null !== $editing && (int) $editing->get( 'id_product' ) === $product->id() ? $editing : null;
		$this->render_form( $product, $editing, $attributes, null === $notice ? array() : $notice['input'] );
		$this->render_generator( $attributes );
		$id = $product->id();
		add_action(
			'admin_footer',
			static function () use ( $id ): void {
				foreach ( array( self::FORM, self::GENERATOR_FORM ) as $form ) {
					printf( '<form id="%1$s" method="post" action="%2$s" hidden><input type="hidden" name="id_product" value="%3$d">', esc_attr( $form ), esc_url( admin_url( 'admin-post.php' ) ), (int) $id );
					wp_nonce_field( self::NONCE );
					echo '</form>';
				}
			}
		);
	}

	/**
	 * Saves one combination from its form.
	 */
	public function handle_save(): void {
		$product = $this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(); read() sanitises every field.
		$posted      = isset( $_POST['combi'] ) && is_array( $_POST['combi'] ) ? (array) wp_unslash( $_POST['combi'] ) : array();
		$id          = absint( $posted['id'] ?? 0 );
		$combination = $id > 0 ? Combination::find( $id ) : new Combination();
		if ( null === $combination || ( $id > 0 && (int) $combination->get( 'id_product' ) !== $product->id() ) ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$read = self::read( $posted );
		foreach ( $read['row'] as $column => $value ) {
			$combination->set( $column, $value );
		}
		$errors = $read['errors'];
		if ( isset( $combination->validate()['reference'] ) ) {
			$errors['reference'] = __( 'The reference may hold up to 32 characters.', 'bs-store' );
		}
		$code = array() === $errors ? $this->service()->save(
			$combination,
			$product->id(),
			array_map( 'absint', (array) ( $posted['attributes'] ?? array() ) ),
			array_map( 'absint', (array) ( $posted['images'] ?? array() ) ),
			$read['quantity'],
			! empty( $posted['default'] )
		) : 'invalid';
		if ( '' === $code ) {
			$this->back( $product->id(), 'saved' );
		}
		$this->remember( $product->id(), 'error', array() === $errors ? self::message( $code ) : implode( ' ', $errors ), $posted );
		$this->back( $product->id(), '', $id );
	}

	/**
	 * Runs the generator.
	 */
	public function handle_generate(): void {
		$product = $this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(); every value is cast below.
		$posted  = isset( $_POST['gen'] ) && is_array( $_POST['gen'] ) ? (array) wp_unslash( $_POST['gen'] ) : array();
		$values  = self::attributes()['values'];
		$groups  = array();
		$impacts = array();
		foreach ( array_keys( (array) ( $posted['values'] ?? array() ) ) as $id ) {
			$id = absint( $id );
			if ( isset( $values[ $id ] ) ) {
				$groups[ $values[ $id ]['group'] ][] = $id;
				$impacts[ $id ]                      = array(
					'price'  => (float) self::signed( ( (array) ( $posted['price'] ?? array() ) )[ $id ] ?? '' ),
					'weight' => (float) self::signed( ( (array) ( $posted['weight'] ?? array() ) )[ $id ] ?? '' ),
				);
			}
		}
		$reference = is_scalar( $posted['reference'] ?? null ) ? trim( sanitize_text_field( (string) $posted['reference'] ) ) : '';
		if ( array() === $groups || mb_strlen( $reference ) > 28 ) {
			$this->remember( $product->id(), 'error', array() === $groups ? __( 'Tick at least one value to generate combinations.', 'bs-store' ) : __( 'The reference may hold up to 28 characters (a number is added to it).', 'bs-store' ), array() );
			$this->back( $product->id(), '' );
		}
		$result = $this->service()->generate( $product->id(), $groups, $impacts, (int) ( $posted['quantity'] ?? 0 ), $reference );
		/* translators: %d: number of combinations created. */
		$text = sprintf( _n( '%d combination created.', '%d combinations created.', $result['created'], 'bs-store' ), $result['created'] );
		if ( 0 === $result['created'] + $result['failed'] ) {
			$text = __( 'Every combination of these values exists already.', 'bs-store' );
		}
		if ( $result['truncated'] ) {
			/* translators: %d: most combinations created in one go. */
			$text .= ' ' . sprintf( __( 'The generator makes at most %d combinations at a time. Run it again with the same values to create the rest.', 'bs-store' ), CombinationGenerator::MAX_PER_RUN );
		}
		if ( $result['failed'] > 0 ) {
			/* translators: %d: number of combinations not created. */
			$text .= ' ' . sprintf( _n( '%d combination could not be created.', '%d combinations could not be created.', $result['failed'], 'bs-store' ), $result['failed'] );
		}
		$this->remember( $product->id(), $result['failed'] > 0 ? 'error' : ( $result['truncated'] ? 'warning' : 'success' ), $text, array() );
		$this->back( $product->id(), '' );
	}

	/**
	 * Deletes a combination (link in the list).
	 */
	public function handle_delete(): void {
		$product = $this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		$done = $this->service()->delete( $product->id(), isset( $_GET['combination'] ) ? absint( wp_unslash( $_GET['combination'] ) ) : 0 );
		if ( ! $done ) {
			$this->remember( $product->id(), 'error', self::message( 'failed' ), array() );
		}
		$this->back( $product->id(), $done ? 'deleted' : '' );
	}

	/**
	 * Makes a combination the default (link in the list).
	 */
	public function handle_default(): void {
		$product = $this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		$done = $this->service()->sync_default( $product->id(), isset( $_GET['combination'] ) ? absint( wp_unslash( $_GET['combination'] ) ) : 0 );
		$this->back( $product->id(), $done ? 'saved' : '' );
	}

	/**
	 * A posted number that may be negative (decimal comma accepted, empty = 0), or null when it is not one.
	 *
	 * @param mixed $raw Posted value.
	 */
	private static function signed( $raw ): ?float {
		$number = is_scalar( $raw ) ? str_replace( ',', '.', trim( (string) $raw ) ) : 'x';

		return '' === $number ? 0.0 : ( is_numeric( $number ) ? (float) $number : null );
	}

	/**
	 * Message for a CombinationService::save() code.
	 *
	 * @param string $code Code.
	 */
	private static function message( string $code ): string {
		return match ( $code ) {
			'no_attributes'     => __( 'Choose at least one attribute value.', 'bs-store' ),
			'unknown_attribute' => __( 'One of the chosen values no longer exists. Reload the page and try again.', 'bs-store' ),
			'one_per_group'     => __( 'Choose only one value per attribute group.', 'bs-store' ),
			'exists'            => __( 'This product already has a combination with exactly these values.', 'bs-store' ),
			default             => __( 'The combination could not be saved. Try again.', 'bs-store' ),
		};
	}

	/**
	 * Attribute groups (by position) and their values.
	 *
	 * @return array{groups:array<int,string>,values:array<int,array{group:int,name:string}>}
	 */
	private static function attributes(): array {
		$groups = array();
		foreach ( AttributeGroup::paginate(
			array(
				'orderby'  => 'position',
				'per_page' => 500,
			)
		)['rows'] as $group ) {
			$groups[ $group->id() ] = (string) $group->get( 'name' );
		}
		$values = array();
		// shortcut: every attribute value in one query (up to 5 000); fine for a shop's sizes and colours.
		foreach ( Attribute::paginate(
			array(
				'orderby'  => 'position',
				'per_page' => 5000,
			)
		)['rows'] as $value ) {
			$values[ $value->id() ] = array(
				'group' => (int) $value->get( 'id_attribute_group' ),
				'name'  => (string) $value->get( 'name' ),
			);
		}

		return array(
			'groups' => $groups,
			'values' => $values,
		);
	}

	/**
	 * "Size: M, Colour: Red" for a set of values, in group order.
	 *
	 * @param int[]                                                                                   $ids        Value ids.
	 * @param array{groups:array<int,string>,values:array<int,array{group:int,name:string}>} $attributes Groups and values.
	 */
	private static function label( array $ids, array $attributes ): string {
		$parts = array();
		foreach ( array_keys( $attributes['groups'] ) as $position => $group ) {
			foreach ( $ids as $id ) {
				if ( ( $attributes['values'][ $id ]['group'] ?? 0 ) === $group ) {
					$parts[ $position ] = $attributes['groups'][ $group ] . ': ' . $attributes['values'][ $id ]['name'];
				}
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Prints the table of the product's combinations.
	 *
	 * @param Product                                                                             $product    Product.
	 * @param array{groups:array<int,string>,values:array<int,array{group:int,name:string}>} $attributes Groups and values.
	 */
	private function render_list( Product $product, array $attributes ): void {
		$rows  = ( new ProductRepository( $GLOBALS['wpdb'] ) )->combinations( $product->id() );
		$stock = StockManagementPage::services( $this->config )[1];
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Attributes', 'bs-store' ), __( 'Price impact', 'bs-store' ), __( 'Weight impact', 'bs-store' ), __( 'Reference', 'bs-store' ), __( 'EAN-13', 'bs-store' ), __( 'Quantity', 'bs-store' ), __( 'Default', 'bs-store' ), __( 'Actions', 'bs-store' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( array() === $rows ) {
			echo '<tr><td colspan="8">' . esc_html__( 'None yet. Add one below or use the generator.', 'bs-store' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$id    = (int) $row['id_product_attribute'];
			$label = self::label( $row['attributes'], $attributes );
			echo '<tr><td>' . esc_html( $label ) . '</td>';
			echo '<td>' . esc_html( (string) (float) $row['price'] ) . '</td><td>' . esc_html( (string) (float) $row['weight'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['reference'] ) . '</td><td>' . esc_html( (string) $row['ean13'] ) . '</td>';
			echo '<td>' . esc_html( (string) $stock->quantity( $product->id(), $id ) ) . '</td>';
			echo '<td>' . ( 1 === (int) $row['default_on'] ? '<span class="dashicons dashicons-yes" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Default combination', 'bs-store' ) . '</span>' : '' ) . '</td><td>';
			printf(
				'<a href="%1$s">%2$s</a>',
				esc_url(
					ProductPage::url(
						array(
							'action'      => 'edit',
							'id'          => $product->id(),
							'combination' => $id,
						)
					) . '#combinations'
				),
				esc_html__( 'Edit', 'bs-store' )
			);
			if ( 1 !== (int) $row['default_on'] ) {
				printf( ' | <a href="%1$s">%2$s</a>', esc_url( self::action_url( 'default', $product->id(), $id ) ), esc_html__( 'Make default', 'bs-store' ) );
			}
			/* translators: %s: combination, e.g. "Size: M, Colour: Red". */
			printf( ' | <a class="button-link-delete" href="%1$s" aria-label="%2$s">%3$s</a></td></tr>', esc_url( self::action_url( 'delete', $product->id(), $id ) ), esc_attr( sprintf( __( 'Delete %s', 'bs-store' ), $label ) ), esc_html__( 'Delete', 'bs-store' ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * Prints the form of a new combination or of the one being edited.
	 *
	 * @param Product                                                                             $product    Product.
	 * @param Combination|null                                                                    $editing    Combination being edited.
	 * @param array{groups:array<int,string>,values:array<int,array{group:int,name:string}>} $attributes Groups and values.
	 * @param array<string,mixed>                                                                 $refused    Refused input shown again.
	 */
	private function render_form( Product $product, ?Combination $editing, array $attributes, array $refused ): void {
		$id      = null === $editing ? (int) ( $refused['id'] ?? 0 ) : $editing->id();
		$editing = $editing ?? ( $id > 0 ? Combination::find( $id ) : null );
		$saved   = static fn( string $column ): string => null === $editing ? '' : (string) $editing->get( $column );
		$value   = static fn( string $field, string $fallback ): string => is_scalar( $refused[ $field ] ?? null ) ? (string) $refused[ $field ] : $fallback;
		$price   = (float) $saved( 'price' );
		$chosen  = isset( $refused['attributes'] ) ? array_map( 'absint', (array) $refused['attributes'] ) : ( null === $editing ? array() : Association::ids( 'product_attribute_combination', 'id_product_attribute', $editing->id(), 'id_attribute' ) );
		$stock   = null === $editing ? '0' : (string) StockManagementPage::services( $this->config )[1]->quantity( $product->id(), $editing->id() );
		$date    = $saved( 'available_date' );

		echo '<h3>' . esc_html( null === $editing ? __( 'Add a combination', 'bs-store' ) : __( 'Edit combination', 'bs-store' ) ) . '</h3><table class="form-table" role="presentation">';
		printf( '<input type="hidden" name="combi[id]" value="%1$d" form="%2$s">', (int) ( $editing?->id() ?? 0 ), esc_attr( self::FORM ) );
		foreach ( $attributes['groups'] as $group => $name ) {
			$options = array( 0 => __( '— None —', 'bs-store' ) );
			foreach ( $attributes['values'] as $value_id => $attribute ) {
				if ( $attribute['group'] === $group ) {
					$options[ $value_id ] = $attribute['name'];
				}
			}
			$found   = array_values( array_intersect( $chosen, array_keys( $options ) ) );
			$current = (string) ( $found[0] ?? 0 );
			self::select( $name, 'combi[attributes][' . $group . ']', $options, $current );
		}
		self::input( __( 'Reference', 'bs-store' ), 'combi[reference]', $value( 'reference', $saved( 'reference' ) ) );
		self::input( __( 'EAN-13 barcode', 'bs-store' ), 'combi[ean13]', $value( 'ean13', $saved( 'ean13' ) ) );
		self::input( __( 'UPC barcode', 'bs-store' ), 'combi[upc]', $value( 'upc', $saved( 'upc' ) ) );
		self::input( __( 'Cost price (without tax)', 'bs-store' ), 'combi[wholesale_price]', $value( 'wholesale_price', $saved( 'wholesale_price' ) ), 'small-text' );
		self::select(
			__( 'Impact on price', 'bs-store' ),
			'combi[price_type]',
			array(
				'none'      => __( 'None', 'bs-store' ),
				'increase'  => __( 'Increase', 'bs-store' ),
				'reduction' => __( 'Reduction', 'bs-store' ),
			),
			$value( 'price_type', $price > 0 ? 'increase' : ( $price < 0 ? 'reduction' : 'none' ) )
		);
		self::input( __( 'Price impact amount (without tax)', 'bs-store' ), 'combi[price]', $value( 'price', (string) abs( $price ) ), 'small-text' );
		self::input( __( 'Impact on weight', 'bs-store' ), 'combi[weight]', $value( 'weight', $saved( 'weight' ) ), 'small-text', __( 'Added to the product weight; use a minus sign for lighter.', 'bs-store' ) );
		self::input( __( 'Impact on unit price', 'bs-store' ), 'combi[unit_price_impact]', $value( 'unit_price_impact', $saved( 'unit_price_impact' ) ), 'small-text' );
		self::input( __( 'Eco-tax without tax', 'bs-store' ), 'combi[ecotax]', $value( 'ecotax', $saved( 'ecotax' ) ), 'small-text' );
		self::input( __( 'Minimum quantity', 'bs-store' ), 'combi[minimal_quantity]', $value( 'minimal_quantity', null === $editing ? '1' : $saved( 'minimal_quantity' ) ), 'small-text', __( 'The smallest number a customer can order.', 'bs-store' ) );
		self::input( __( 'Quantity in stock', 'bs-store' ), 'combi[quantity]', $value( 'quantity', $stock ), 'small-text' );
		self::input( __( 'Available from', 'bs-store' ), 'combi[available_date]', $value( 'available_date', str_starts_with( $date, '0000' ) ? '' : $date ), 'regular-text', __( 'For a combination that is not in stock yet.', 'bs-store' ), 'date' );
		$this->render_images( $product, $editing, $refused );
		self::checkbox( __( 'Make this the default combination', 'bs-store' ), 'combi[default]', $value( 'default', 1 === (int) ( $editing?->get( 'default_on' ) ?? 0 ) ? '1' : '' ), __( 'Shown first on the product page.', 'bs-store' ) );
		echo '</table><p>';
		printf( '<button type="submit" class="button button-primary" form="%1$s" name="action" value="bs_store_combination_save">%2$s</button>', esc_attr( self::FORM ), esc_html( null === $editing ? __( 'Add combination', 'bs-store' ) : __( 'Save combination', 'bs-store' ) ) );
		if ( null !== $editing ) {
			printf(
				' <a class="button" href="%1$s">%2$s</a>',
				esc_url(
					ProductPage::url(
						array(
							'action' => 'edit',
							'id'     => $product->id(),
						)
					) . '#combinations'
				),
				esc_html__( 'Cancel', 'bs-store' )
			);
		}
		echo '</p>';
	}

	/**
	 * Prints the image checkboxes of the combination form.
	 *
	 * @param Product             $product Product.
	 * @param Combination|null    $editing Combination being edited.
	 * @param array<string,mixed> $refused Refused input.
	 */
	private function render_images( Product $product, ?Combination $editing, array $refused ): void {
		$images = ( new ProductRepository( $GLOBALS['wpdb'] ) )->images( $product->id() );
		$chosen = isset( $refused['images'] ) ? array_map( 'absint', (array) $refused['images'] ) : ( null === $editing ? array() : Association::ids( 'product_attribute_image', 'id_product_attribute', $editing->id(), 'id_image' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Images', 'bs-store' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Images that show this combination', 'bs-store' ) . '</legend>';
		if ( array() === $images ) {
			echo '<p class="description">' . esc_html__( 'Add images in the Images tab first.', 'bs-store' ) . '</p>';
		}
		foreach ( $images as $image ) {
			printf(
				'<label class="bs-store-product__combination-image"><input type="checkbox" name="combi[images][]" value="%1$d" form="%2$s"%3$s> %4$s<span class="screen-reader-text">%5$s</span></label> ',
				(int) $image['id_image'],
				esc_attr( self::FORM ),
				checked( in_array( $image['id_image'], $chosen, true ), true, false ),
				wp_kses_post( StoreImages::current()->html( $image['id_attachment'], 'cart', '' ) ),
				/* translators: %d: image id. */
				esc_html( '' !== $image['legend'] ? $image['legend'] : sprintf( __( 'Image %d', 'bs-store' ), $image['id_image'] ) )
			);
		}
		echo '</fieldset></td></tr>';
	}

	/**
	 * Prints the generator: values of every group with optional impacts, quantity and reference.
	 *
	 * @param array{groups:array<int,string>,values:array<int,array{group:int,name:string}>} $attributes Groups and values.
	 */
	private function render_generator( array $attributes ): void {
		echo '<h3>' . esc_html__( 'Combinations generator', 'bs-store' ) . '</h3><p class="description">';
		/* translators: %d: most combinations created in one go. */
		echo esc_html( sprintf( __( 'Tick values in one or more groups: every mix of one value per group becomes a combination. Combinations that exist are kept. At most %d are made at a time.', 'bs-store' ), CombinationGenerator::MAX_PER_RUN ) ) . '</p>';
		if ( array() === $attributes['values'] ) {
			echo '<p>' . esc_html__( 'Add attribute groups and values first (Catalog → Attributes).', 'bs-store' ) . '</p>';
			return;
		}
		foreach ( $attributes['groups'] as $group => $name ) {
			echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html( $name ) . '</caption><thead><tr><th scope="col">' . esc_html( $name ) . '</th><th scope="col">' . esc_html__( 'Price impact (without tax)', 'bs-store' ) . '</th><th scope="col">' . esc_html__( 'Weight impact', 'bs-store' ) . '</th></tr></thead><tbody>';
			foreach ( $attributes['values'] as $id => $value ) {
				if ( $value['group'] !== $group ) {
					continue;
				}
				printf( '<tr><td><label><input type="checkbox" name="gen[values][%1$d]" value="1" form="%2$s"> %3$s</label></td>', (int) $id, esc_attr( self::GENERATOR_FORM ), esc_html( $value['name'] ) );
				foreach ( array( 'price', 'weight' ) as $impact ) {
					/* translators: %s: attribute value, e.g. Red. */
					printf( '<td><input type="text" inputmode="decimal" class="small-text" name="gen[%1$s][%2$d]" value="" form="%3$s" aria-label="%4$s"></td>', esc_attr( $impact ), (int) $id, esc_attr( self::GENERATOR_FORM ), esc_attr( sprintf( 'price' === $impact ? __( 'Price impact of %s', 'bs-store' ) : __( 'Weight impact of %s', 'bs-store' ), $value['name'] ) ) );
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<table class="form-table" role="presentation">';
		self::input( __( 'Quantity of each', 'bs-store' ), 'gen[quantity]', '0', 'small-text', '', 'number', self::GENERATOR_FORM );
		self::input( __( 'Reference', 'bs-store' ), 'gen[reference]', '', 'regular-text', __( 'Each combination gets this reference with a number added (TS_1, TS_2, …). Leave empty for none.', 'bs-store' ), 'text', self::GENERATOR_FORM );
		echo '</table>';
		printf( '<p><button type="submit" class="button" form="%1$s" name="action" value="bs_store_combination_generate">%2$s</button></p>', esc_attr( self::GENERATOR_FORM ), esc_html__( 'Generate combinations', 'bs-store' ) );
	}

	/**
	 * A text row of the combination form.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param string $value Value.
	 * @param string $size  CSS class.
	 * @param string $help  Help text.
	 * @param string $type  Input type.
	 * @param string $form  Form the field belongs to.
	 */
	private static function input( string $label, string $name, string $value, string $size = 'regular-text', string $help = '', string $type = 'text', string $form = self::FORM ): void {
		$id = ProductFields::id( $name );
		printf( '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td>', esc_attr( $id ), esc_html( $label ) );
		printf( '<input type="%1$s" class="%2$s" id="%3$s" name="%4$s" value="%5$s" form="%6$s"%7$s%8$s>', esc_attr( $type ), esc_attr( $size ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( $form ), 'small-text' === $size && 'text' === $type ? ' inputmode="decimal"' : '', '' === $help ? '' : ' aria-describedby="' . esc_attr( $id ) . '-help"' );
		echo '' === $help ? '' : '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * A drop-down row of the combination form.
	 *
	 * @param string                   $label   Label.
	 * @param string                   $name    Field name.
	 * @param array<int|string,string> $options Value => label.
	 * @param string                   $value   Chosen value.
	 */
	private static function select( string $label, string $name, array $options, string $value ): void {
		$id = ProductFields::id( $name );
		printf( '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><select id="%1$s" name="%3$s" form="%4$s">', esc_attr( $id ), esc_html( $label ), esc_attr( $name ), esc_attr( self::FORM ) );
		foreach ( $options as $option => $text ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $option ), selected( (string) $option, $value, false ), esc_html( $text ) );
		}
		echo '</select></td></tr>';
	}

	/**
	 * A checkbox row of the combination form.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param string $value '1' when ticked.
	 * @param string $help  Help text.
	 */
	private static function checkbox( string $label, string $name, string $value, string $help ): void {
		$id = ProductFields::id( $name );
		printf( '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="checkbox" id="%1$s" name="%3$s" value="1" form="%4$s" aria-describedby="%1$s-help"%5$s>', esc_attr( $id ), esc_html( $label ), esc_attr( $name ), esc_attr( self::FORM ), checked( '1', $value, false ) );
		printf( '<p class="description" id="%1$s-help">%2$s</p></td></tr>', esc_attr( $id ), esc_html( $help ) );
	}

	/**
	 * Address of a combination link (delete, default), with its nonce.
	 *
	 * @param string $action     delete | default.
	 * @param int    $product    Product.
	 * @param int    $combination Combination.
	 */
	private static function action_url( string $action, int $product, int $combination ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'bs_store_combination_' . $action,
					'id_product'  => $product,
					'combination' => $combination,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE
		);
	}

	/**
	 * Stops the request unless the user may manage the store and sent a valid nonce; returns the product.
	 */
	private function guard(): Product {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );
		$product = Product::find( isset( $_REQUEST['id_product'] ) ? absint( wp_unslash( $_REQUEST['id_product'] ) ) : 0 );
		if ( null === $product ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return $product;
	}

	/**
	 * The combination service for this request.
	 */
	private function service(): CombinationService {
		return new CombinationService( $GLOBALS['wpdb'], StockManagementPage::services( $this->config )[1] );
	}

	/**
	 * Keeps a message (and refused input) for the tab until it is shown. An option: transients do not survive the redirect here.
	 *
	 * @param int                 $id_product Product.
	 * @param string              $type       success | warning | error.
	 * @param string              $text       Message.
	 * @param array<string,mixed> $input      Refused combination fields.
	 */
	private function remember( int $id_product, string $type, string $text, array $input ): void {
		update_option(
			'bs_store_combination_notice_' . get_current_user_id(),
			array(
				'id_product' => $id_product,
				'type'       => $type,
				'text'       => $text,
				'input'      => $input,
			),
			false
		);
	}

	/**
	 * The kept message for this product, once.
	 *
	 * @param int $id_product Product shown.
	 * @return array{type:string,text:string,input:array<string,mixed>}|null
	 */
	private function take_notice( int $id_product ): ?array {
		$option = 'bs_store_combination_notice_' . get_current_user_id();
		$notice = get_option( $option );
		if ( ! is_array( $notice ) ) {
			return null;
		}
		delete_option( $option );

		return (int) ( $notice['id_product'] ?? 0 ) === $id_product ? array(
			'type'  => (string) $notice['type'],
			'text'  => (string) $notice['text'],
			'input' => (array) $notice['input'],
		) : null;
	}

	/**
	 * Back to the Combinations tab and end the request.
	 *
	 * @param int    $id_product  Product.
	 * @param string $notice      Page notice code (saved | deleted) or '' when the tab shows its own message.
	 * @param int    $combination Combination whose form to show again, 0 for none.
	 */
	private function back( int $id_product, string $notice, int $combination = 0 ): never {
		$args = array(
			'action' => 'edit',
			'id'     => $id_product,
		) + ( $combination > 0 ? array( 'combination' => $combination ) : array() ) + ( '' !== $notice ? array( 'bs_store_notice' => $notice ) : array() );
		wp_safe_redirect( ProductPage::url( $args ) . '#combinations' );
		exit;
	}
}
