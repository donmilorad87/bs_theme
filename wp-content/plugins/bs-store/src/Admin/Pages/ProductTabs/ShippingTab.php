<?php
/**
 * Product editor, Shipping tab: package size and weight, extra shipping fee, carriers allowed.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;

/**
 * Carriers are linked by their id_reference, so a carrier that is copied when edited stays allowed.
 */
final class ShippingTab implements TabInterface {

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
		return 'shipping';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Shipping', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 50;
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$size   = (string) $this->config->get( 'BS_DIMENSION_UNIT', 'cm' );
		$weight = (string) $this->config->get( 'BS_WEIGHT_UNIT', 'kg' );
		echo '<table class="form-table" role="presentation">';
		foreach ( self::labels() as $field => $label ) {
			$unit = match ( $field ) {
				'weight'                   => $weight,
				'additional_shipping_cost' => __( 'without tax', 'bs-store' ),
				default                    => $size,
			};
			/* translators: 1: field label, 2: unit such as cm or kg. */
			ProductFields::text( sprintf( __( '%1$s (%2$s)', 'bs-store' ), $label, $unit ), $field, ProductPage::old( $field, $product->get( $field ) ), 'additional_shipping_cost' === $field ? __( 'Added to the carrier price for each one ordered.', 'bs-store' ) : '', 'small-text' );
		}
		$ticked = array_map( 'absint', (array) ProductPage::old( 'carriers', Association::ids( 'product_carrier', 'id_product', $product->id(), 'id_carrier_reference' ) ) );
		echo '<tr><th scope="row">' . esc_html__( 'Carriers', 'bs-store' ) . '</th><td><fieldset aria-describedby="bs-store-product-carriers-help"><legend class="screen-reader-text">' . esc_html__( 'Carriers', 'bs-store' ) . '</legend>';
		foreach ( self::carriers() as $reference => $name ) {
			printf( '<label><input type="checkbox" name="carriers[]" value="%1$d"%2$s> %3$s</label><br>', (int) $reference, checked( in_array( $reference, $ticked, true ), true, false ), esc_html( $name ) );
		}
		echo '</fieldset><p class="description" id="bs-store-product-carriers-help">' . esc_html__( 'Tick none to allow every carrier.', 'bs-store' ) . '</p></td></tr></table>';
	}

	/**
	 * Reads size, weight and fee.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$errors = array();
		foreach ( self::labels() as $field => $label ) {
			$value = ProductFields::decimal( $input[ $field ] ?? '' );
			if ( null === $value ) {
				/* translators: %s: field label. */
				$errors[ $field ] = sprintf( __( '%s must be a number of 0 or more.', 'bs-store' ), $label );
				continue;
			}
			$product->set( $field, $value );
		}

		return $errors;
	}

	/**
	 * Saves the allowed carriers.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$ticked = array_intersect( array_map( 'absint', (array) ( $input['carriers'] ?? array() ) ), array_keys( self::carriers() ) );

		return Association::replace( 'product_carrier', 'id_product', $product->id(), 'id_carrier_reference', $ticked )
			? array()
			: array( 'carriers' => __( 'The carriers could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Size, weight and fee columns with their labels.
	 *
	 * @return array<string,string>
	 */
	private static function labels(): array {
		return array(
			'width'                    => __( 'Package width', 'bs-store' ),
			'height'                   => __( 'Package height', 'bs-store' ),
			'depth'                    => __( 'Package depth', 'bs-store' ),
			'weight'                   => __( 'Package weight', 'bs-store' ),
			'additional_shipping_cost' => __( 'Extra shipping fee', 'bs-store' ),
		);
	}

	/**
	 * Carriers that are not deleted: id_reference => name.
	 *
	 * @return array<int,string>
	 */
	private static function carriers(): array {
		$carriers = array();
		foreach ( Carrier::paginate( array( 'per_page' => 500 ) )['rows'] as $carrier ) {
			$carriers[ (int) $carrier->get( 'id_reference' ) ] = (string) $carrier->get( 'name' );
		}

		return $carriers;
	}
}
