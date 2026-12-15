<?php
/**
 * Form rows shared by the product editor's tabs, so every tab looks the same.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\SwitchField;

/**
 * Each method prints one <tr> of a form-table (or one control); field ids are bs-store-product-<name>.
 * Values are printed as given: pass ProductPage::old( name, saved value ) to show refused input again.
 */
final class ProductFields {

	/**
	 * Id of a field.
	 *
	 * @param string $name Field name.
	 */
	public static function id( string $name ): string {
		return 'bs-store-product-' . trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
	}

	/**
	 * A posted number of 0 or more (decimal comma accepted, empty = 0), or null when it is not one.
	 *
	 * @param mixed $raw Posted value.
	 */
	public static function decimal( $raw ): ?float {
		$number = is_scalar( $raw ) ? str_replace( ',', '.', trim( (string) $raw ) ) : 'x';
		$number = '' === $number ? '0' : $number;

		return is_numeric( $number ) && (float) $number >= 0 ? (float) $number : null;
	}

	/**
	 * Text (or number) input.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param mixed  $value Value.
	 * @param string $help  Help text under the field.
	 * @param string $size  small-text for numbers, regular-text or large-text for text.
	 */
	public static function text( string $label, string $name, $value, string $help = '', string $size = 'regular-text' ): void {
		self::open( $label, $name );
		printf(
			'<input type="text" class="%1$s" id="%2$s" name="%3$s" value="%4$s"%5$s%6$s>',
			esc_attr( $size ),
			esc_attr( self::id( $name ) ),
			esc_attr( $name ),
			esc_attr( (string) $value ),
			'small-text' === $size ? ' inputmode="decimal"' : '',
			'' === $help ? '' : ' aria-describedby="' . esc_attr( self::id( $name ) ) . '-help"'
		);
		self::close( $name, $help );
	}

	/**
	 * Drop-down list.
	 *
	 * @param string                   $label   Label.
	 * @param string                   $name    Field name.
	 * @param array<int|string,string> $options Value => label.
	 * @param mixed                    $value   Chosen value.
	 * @param string                   $help    Help text.
	 */
	public static function select( string $label, string $name, array $options, $value, string $help = '' ): void {
		self::open( $label, $name );
		printf( '<select id="%1$s" name="%2$s"%3$s>', esc_attr( self::id( $name ) ), esc_attr( $name ), '' === $help ? '' : ' aria-describedby="' . esc_attr( self::id( $name ) ) . '-help"' );
		foreach ( $options as $option => $text ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $option ), selected( (string) $option, (string) $value, false ), esc_html( $text ) );
		}
		echo '</select>';
		self::close( $name, $help );
	}

	/**
	 * Yes / no checkbox (posts "1" when ticked, nothing when not).
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param mixed  $value Saved value; ticked when it is 1.
	 * @param string $help  Help text.
	 */
	public static function checkbox( string $label, string $name, $value, string $help = '' ): void {
		self::open( $label, $name );
		echo SwitchField::html( self::id( $name ), $name, '1' === (string) $value, '' === $help ? '' : self::id( $name ) . '-help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField.
		self::close( $name, $help );
	}

	/**
	 * Rich-text editor.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param mixed  $value HTML.
	 * @param string $help  Help text.
	 */
	public static function editor( string $label, string $name, $value, string $help = '' ): void {
		$id = str_replace( '-', '_', self::id( $name ) );
		self::open( $label, $name, $id );
		wp_editor(
			(string) $value,
			$id,
			array(
				'textarea_name' => $name,
				'textarea_rows' => 8,
				'media_buttons' => true,
			)
		);
		self::close( $name, $help );
	}

	/**
	 * Product picker: a search box (the bs_store_product_search AJAX action) and the chosen products, each posted as <name>[].
	 * With $quantity each chosen product also posts <quantity>[] (same order).
	 *
	 * @param string                                                     $label    Label.
	 * @param string                                                     $name     Field name of the ids.
	 * @param array<int,array{id:int,name:string,reference:string,quantity?:int}> $chosen   Chosen products (ProductRepository::labels()).
	 * @param array{single?:bool,exclude?:int,quantity?:string,help?:string}      $options  single: one product only; exclude: product never offered; quantity: field name of a quantity per product.
	 */
	public static function picker( string $label, string $name, array $chosen, array $options = array() ): void {
		$quantity = $options['quantity'] ?? '';
		$help     = $options['help'] ?? '';
		$id       = self::id( $name );
		self::open( $label, $name );
		printf(
			'<div %1$s data-bs-store-picker-single="%2$s" data-bs-store-picker-exclude="%3$d">',
			ProductPage::picker_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside picker_attributes().
			empty( $options['single'] ) ? '0' : '1',
			(int) ( $options['exclude'] ?? 0 )
		);
		printf(
			'<input type="search" class="regular-text" id="%1$s" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="%1$s-results" placeholder="%2$s" data-bs-store-picker-search%3$s>',
			esc_attr( $id ),
			esc_attr__( 'Type a name or reference', 'bs-store' ),
			'' === $help ? '' : ' aria-describedby="' . esc_attr( $id ) . '-help"'
		);
		printf( '<ul class="bs-store-picker__results" id="%s-results" role="listbox" data-bs-store-picker-results hidden></ul>', esc_attr( $id ) );
		echo '<ul class="bs-store-picker__chosen" data-bs-store-picker-chosen>';
		foreach ( $chosen as $product ) {
			self::picker_item( $name, $quantity, $product );
		}
		echo '</ul><template data-bs-store-picker-template>';
		self::picker_item(
			$name,
			$quantity,
			array(
				'id'        => 0,
				'name'      => '',
				'reference' => '',
			)
		);
		echo '</template></div>';
		self::close( $name, $help );
	}

	/**
	 * One chosen product of a picker.
	 *
	 * @param string                                                  $name     Field name of the ids.
	 * @param string                                                  $quantity Field name of the quantities, '' for none.
	 * @param array{id:int,name:string,reference:string,quantity?:int} $product Product.
	 */
	private static function picker_item( string $name, string $quantity, array $product ): void {
		$text = '' === $product['reference'] ? $product['name'] : $product['name'] . ' (' . $product['reference'] . ')';
		printf(
			'<li data-bs-store-picker-item><input type="hidden" name="%1$s[]" value="%2$s"><span data-bs-store-picker-label>%3$s</span>',
			esc_attr( $name ),
			esc_attr( 0 === $product['id'] ? '' : (string) $product['id'] ),
			esc_html( $text )
		);
		if ( '' !== $quantity ) {
			printf(
				' <label>%1$s <input type="number" min="1" step="1" class="small-text" name="%2$s[]" value="%3$d"></label>',
				esc_html__( 'Quantity', 'bs-store' ),
				esc_attr( $quantity ),
				(int) ( $product['quantity'] ?? 1 )
			);
		}
		printf( ' <button type="button" class="button-link button-link-delete" data-bs-store-picker-remove>%s</button></li>', esc_html__( 'Remove', 'bs-store' ) );
	}

	/**
	 * Start of a row.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param string $id    Id of the control when it is not the usual one.
	 */
	private static function open( string $label, string $name, string $id = '' ): void {
		printf( '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td>', esc_attr( '' === $id ? self::id( $name ) : $id ), esc_html( $label ) );
	}

	/**
	 * End of a row, with its help text.
	 *
	 * @param string $name Field name.
	 * @param string $help Help text.
	 */
	private static function close( string $name, string $help ): void {
		if ( '' !== $help ) {
			printf( '<p class="description" id="%1$s-help">%2$s</p>', esc_attr( self::id( $name ) ), esc_html( $help ) );
		}
		echo '</td></tr>';
	}
}
