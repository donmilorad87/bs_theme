<?php
/**
 * Product editor, Features tab: for each feature a value from its list, or a value typed for this product.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Feature;
use BlazingSun\Store\Model\FeatureValue;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;

/**
 * Posted as features[id_feature] = id of a listed value, feature_custom[id_feature] = typed value (wins when filled).
 * A typed value is a feature_value row with custom = 1 that belongs to this product only.
 */
final class FeaturesTab implements TabInterface {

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
		return 'features';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Features', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 90;
	}

	/**
	 * Prints one row per feature.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$features = Feature::paginate(
			array(
				'orderby'  => 'position',
				'per_page' => 500,
			)
		)['rows'];
		if ( array() === $features ) {
			echo '<p>' . esc_html__( 'No features yet. Add them under Catalog → Features, for example Material or Size.', 'bs-store' ) . '</p>';
			return;
		}
		$chosen = array();
		$typed  = array();
		foreach ( ( new ProductRepository( $GLOBALS['wpdb'] ) )->features( $product->id() ) as $row ) {
			if ( 1 === $row['custom'] ) {
				$typed[ $row['id_feature'] ] = $row['value'];
			} else {
				$chosen[ $row['id_feature'] ] = $row['id_feature_value'];
			}
		}
		$chosen = (array) ProductPage::old( 'features', $chosen );
		$typed  = (array) ProductPage::old( 'feature_custom', $typed );
		echo '<table class="form-table" role="presentation">';
		foreach ( $features as $feature ) {
			$id = $feature->id();
			ProductFields::select( (string) $feature->get( 'name' ), 'features[' . $id . ']', array( 0 => '—' ) + self::values( $id ), (string) ( $chosen[ $id ] ?? '0' ) );
			/* translators: %s: feature name. */
			ProductFields::text( sprintf( __( '%s, or type a value', 'bs-store' ), (string) $feature->get( 'name' ) ), 'feature_custom[' . $id . ']', (string) ( $typed[ $id ] ?? '' ), __( 'A typed value is used instead of the one chosen above, for this product only.', 'bs-store' ) );
		}
		echo '</table>';
	}

	/**
	 * Checks the typed values.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		foreach ( self::typed( $input ) as $value ) {
			$errors = ( new FeatureValue(
				array(
					'id_feature' => 1,
					'value'      => $value,
				)
			) )->validate();
			if ( array() !== $errors ) {
				return array( 'feature_custom' => __( 'A typed feature value may hold up to 255 characters and no < > = { }.', 'bs-store' ) );
			}
		}

		return array();
	}

	/**
	 * Replaces the product's feature values.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		global $wpdb;
		$links  = $wpdb->prefix . 'bs_store_feature_product';
		$values = $wpdb->prefix . 'bs_store_feature_value';
		$id     = $product->id();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$done  = false !== $wpdb->query( $wpdb->prepare( 'DELETE fv FROM %i fv JOIN %i fp ON fp.id_feature_value = fv.id_feature_value WHERE fp.id_product = %d AND fv.custom = 1', $values, $links, $id ) );
		$done  = false !== $wpdb->delete( $links, array( 'id_product' => $id ), array( '%d' ) ) && $done;
		$typed = self::typed( $input );
		foreach ( Feature::options( 'name' ) as $feature => $name ) {
			$value = absint( ( (array) ( $input['features'] ?? array() ) )[ $feature ] ?? 0 );
			if ( isset( $typed[ $feature ] ) ) {
				$row   = new FeatureValue(
					array(
						'id_feature' => $feature,
						'value'      => $typed[ $feature ],
						'custom'     => 1,
					)
				);
				$value = $row->save() ? $row->id() : 0;
			} elseif ( ! array_key_exists( $value, self::values( $feature ) ) ) {
				continue;
			}
			$done = $value > 0 && false !== $wpdb->insert(
				$links,
				array(
					'id_feature'       => $feature,
					'id_product'       => $id,
					'id_feature_value' => $value,
				),
				array( '%d', '%d', '%d' )
			) && $done;
		}
		// phpcs:enable

		return $done ? array() : array( 'features' => __( 'Some features could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Values typed in the form, by feature id; empty ones left out.
	 *
	 * @param array<string,mixed> $input Posted form.
	 * @return array<int,string>
	 */
	private static function typed( array $input ): array {
		$typed = array();
		foreach ( (array) ( $input['feature_custom'] ?? array() ) as $feature => $value ) {
			$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
			if ( '' !== $value && absint( $feature ) > 0 ) {
				$typed[ absint( $feature ) ] = $value;
			}
		}

		return $typed;
	}

	/**
	 * Listed (not typed) values of a feature: id => value.
	 *
	 * @param int $feature Feature id.
	 * @return array<int,string>
	 */
	private static function values( int $feature ): array {
		$values = array();
		foreach ( FeatureValue::paginate(
			array(
				'where'    => array(
					'id_feature' => $feature,
					'custom'     => 0,
				),
				'orderby'  => 'value',
				'per_page' => 1000,
			)
		)['rows'] as $row ) {
			$values[ $row->id() ] = (string) $row->get( 'value' );
		}

		return $values;
	}
}
