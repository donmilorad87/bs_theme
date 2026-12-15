<?php
/**
 * Product editor, Customization tab: how many files and texts a customer can add to the product, with their labels.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\CustomizationField;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;

/**
 * As in thirty bees: the owner sets the numbers, saves, then labels each field. Lowering a number drops the last fields.
 * Posted: uploadable_files, text_fields, customization[id][name|required].
 */
final class CustomizationTab implements TabInterface {

	public const TYPE_FILE = 0;
	public const TYPE_TEXT = 1;

	/** Most fields of one type. */
	private const MAX_FIELDS = 50;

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
		return 'customization';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Customization', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 100;
	}

	/**
	 * Prints the numbers and the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$posted = (array) ProductPage::old( 'customization', array() );
		echo '<table class="form-table" role="presentation">';
		ProductFields::text( __( 'File fields', 'bs-store' ), 'uploadable_files', ProductPage::old( 'uploadable_files', $product->get( 'uploadable_files' ) ), __( 'How many files (for example a photo to print) the customer can send with the product.', 'bs-store' ), 'small-text' );
		ProductFields::text( __( 'Text fields', 'bs-store' ), 'text_fields', ProductPage::old( 'text_fields', $product->get( 'text_fields' ) ), __( 'How many texts (for example an engraving) the customer can type. Save to get the fields below.', 'bs-store' ), 'small-text' );
		foreach ( self::fields( $product->id() ) as $field ) {
			$id    = $field->id();
			$label = self::TYPE_FILE === $field->get( 'type' ) ? __( 'File field label', 'bs-store' ) : __( 'Text field label', 'bs-store' );
			$name  = (string) ( $posted[ $id ]['name'] ?? $field->get( 'name' ) );
			$must  = array() === $posted ? $field->get( 'required' ) : (int) isset( $posted[ $id ]['required'] );
			printf(
				'<tr><th scope="row"><label for="bs-store-product-customization-%1$d">%2$s</label></th><td><input type="text" class="regular-text" id="bs-store-product-customization-%1$d" name="customization[%1$d][name]" value="%3$s"> <label><input type="checkbox" name="customization[%1$d][required]" value="1"%4$s> %5$s</label></td></tr>',
				(int) $id,
				esc_html( $label ),
				esc_attr( $name ),
				checked( 1, $must, false ),
				esc_html__( 'Required', 'bs-store' )
			);
		}
		echo '</table>';
	}

	/**
	 * Reads the numbers and the "customizable" flag (2 when a field must be filled).
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$errors = array();
		foreach ( array(
			'uploadable_files' => __( 'File fields', 'bs-store' ),
			'text_fields'      => __( 'Text fields', 'bs-store' ),
		) as $column => $label ) {
			$raw = is_scalar( $input[ $column ] ?? null ) ? trim( (string) $input[ $column ] ) : '';
			if ( '' !== $raw && ( ! ctype_digit( $raw ) || (int) $raw > self::MAX_FIELDS ) ) {
				/* translators: 1: field label, 2: highest number allowed. */
				$errors[ $column ] = sprintf( __( '%1$s must be a whole number from 0 to %2$d.', 'bs-store' ), $label, self::MAX_FIELDS );
				continue;
			}
			$product->set( $column, (int) $raw );
		}
		$fields   = (array) ( $input['customization'] ?? array() );
		$required = array() !== array_filter( $fields, static fn( $field ): bool => is_array( $field ) && isset( $field['required'] ) );
		$count    = (int) $product->get( 'uploadable_files' ) + (int) $product->get( 'text_fields' );
		$product->set( 'customizable', 0 === $count ? 0 : ( $required ? 2 : 1 ) );
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && '' === trim( sanitize_text_field( (string) ( $field['name'] ?? '' ) ) ) ) {
				$errors['customization'] = __( 'Give every customization field a label.', 'bs-store' );
			}
		}

		return $errors;
	}

	/**
	 * Saves the labels, then adds or drops fields to match the numbers.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$posted = (array) ( $input['customization'] ?? array() );
		$done   = true;
		$wanted = array(
			self::TYPE_FILE => (int) $product->get( 'uploadable_files' ),
			self::TYPE_TEXT => (int) $product->get( 'text_fields' ),
		);
		$seen   = array(
			self::TYPE_FILE => 0,
			self::TYPE_TEXT => 0,
		);
		foreach ( self::fields( $product->id() ) as $field ) {
			$type = (int) $field->get( 'type' );
			if ( ++$seen[ $type ] > $wanted[ $type ] ) {
				$done = $field->delete() && $done;
				continue;
			}
			if ( isset( $posted[ $field->id() ] ) && is_array( $posted[ $field->id() ] ) ) {
				$field->set( 'name', sanitize_text_field( (string) ( $posted[ $field->id() ]['name'] ?? '' ) ) );
				$field->set( 'required', isset( $posted[ $field->id() ]['required'] ) ? 1 : 0 );
				$done = $field->save() && $done;
			}
		}
		foreach ( $wanted as $type => $count ) {
			for ( $number = $seen[ $type ] + 1; $number <= $count; $number++ ) {
				$field = new CustomizationField(
					array(
						'id_product' => $product->id(),
						'type'       => $type,
						/* translators: %d: number of the field. */
						'name'       => sprintf( self::TYPE_FILE === $type ? __( 'File %d', 'bs-store' ) : __( 'Text %d', 'bs-store' ), $number ),
					)
				);
				$done  = $field->save() && $done;
			}
		}

		return $done ? array() : array( 'customization' => __( 'Some customization fields could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Fields of a product, files first, each type in the order they were added.
	 *
	 * @param int $id Product id.
	 * @return CustomizationField[]
	 */
	private static function fields( int $id ): array {
		$rows = CustomizationField::paginate(
			array(
				'where'    => array( 'id_product' => $id ),
				'per_page' => 2 * self::MAX_FIELDS + 10,
			)
		)['rows'];
		usort( $rows, static fn( CustomizationField $a, CustomizationField $b ): int => array( $a->get( 'type' ), $a->id() ) <=> array( $b->get( 'type' ), $b->id() ) );

		return $rows;
	}
}
