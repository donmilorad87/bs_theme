<?php
/**
 * WooCommerce catalogue (categories, tags, brands, attributes, products, variations, images, prices, stock,
 * downloads) as rows of our tables.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration\Woo;

/**
 * Product meta names are those of WC_Product_Data_Store_CPT. Attributes: global attributes (pa_* taxonomies) become
 * attribute groups; a product's own ("custom") attributes become attribute groups when variations use them (a
 * combination needs attribute values) and features otherwise, like global attributes that only describe a product.
 */
final class WooCatalog {

	/** Product taxonomies read with each product. */
	private const TAXONOMIES = array( 'product_type', 'product_cat', 'product_tag', 'product_visibility', 'product_brand', 'product_shipping_class' );

	/**
	 * Constructor.
	 *
	 * @param WooReader $r Reader.
	 */
	public function __construct( private readonly WooReader $r ) {}

	/**
	 * Rows of a step; null when the step is not one of these.
	 *
	 * @param string $table  Step.
	 * @param int    $offset Offset.
	 * @param int    $limit  Items.
	 * @return array{0:array<int,array<string,mixed>>,1:int}|null
	 */
	public function rows( string $table, int $offset, int $limit ): ?array {
		$lists = array(
			'category'        => fn(): array => $this->categories(),
			'category_group'  => fn(): array => $this->category_groups(),
			'manufacturer'    => fn(): array => $this->brands(),
			'attribute_group' => fn(): array => $this->attribute_groups(),
			'attribute'       => fn(): array => $this->attributes(),
			'feature'         => fn(): array => $this->features(),
			'feature_value'   => fn(): array => $this->feature_values(),
			'tag'             => fn(): array => $this->tags(),
		);
		if ( isset( $lists[ $table ] ) ) {
			return WooReader::slice( $lists[ $table ](), $offset, $limit );
		}
		$per_product = array(
			'product'                       => 'product',
			'category_product'              => 'category_products',
			'image'                         => 'images',
			'product_attribute'             => 'combinations',
			'product_attribute_combination' => 'combination_values',
			'product_attribute_image'       => 'combination_images',
			'specific_price'                => 'sale_prices',
			'product_download'              => 'downloads',
			'product_tag'                   => 'product_tags',
			'accessory'                     => 'accessories',
			'feature_product'               => 'product_features',
			'stock_available'               => 'stock',
		);
		if ( ! isset( $per_product[ $table ] ) ) {
			return null;
		}

		$build = array( $this, $per_product[ $table ] );

		return WooReader::each(
			$this->products( $offset, $limit ),
			// Rows of a product that is left out would point nowhere.
			fn( array $p ): array => 'product' === $table || null !== WooMap::product_kind( $this->type( $p ), false, false ) ? $build( $p ) : array()
		);
	}

	/**
	 * Products of a page, each with its meta, terms, variations and image files.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Products.
	 * @return array<int,array<string,mixed>>
	 */
	private function products( int $offset, int $limit ): array {
		return $this->r->memo(
			'products:' . $offset . ':' . $limit,
			function () use ( $offset, $limit ): array {
				$woo        = $this->r->woo;
				$posts      = $woo->posts( 'product', WooSource::PRODUCT_STATUSES, $limit, $offset );
				$ids        = array_map( 'intval', array_column( $posts, 'ID' ) );
				$meta       = $woo->meta( 'postmeta', 'post_id', $ids );
				$terms      = $woo->object_terms( $ids, array_merge( self::TAXONOMIES, array_keys( $this->global_attributes() ) ) );
				$variations = $woo->children( $ids, 'product_variation' );
				$vmeta      = $woo->meta( 'postmeta', 'post_id', array_map( 'intval', array_column( array_merge( array(), ...array_values( $variations ) ), 'ID' ) ) );
				$out        = array();
				foreach ( $posts as $post ) {
					$id   = (int) $post['ID'];
					$vars = array();
					foreach ( $variations[ $id ] ?? array() as $variation ) {
						$vars[] = array(
							'post' => $variation,
							'meta' => $vmeta[ (int) $variation['ID'] ] ?? array(),
						);
					}
					$out[] = array(
						'post'       => $post,
						'meta'       => $meta[ $id ] ?? array(),
						'terms'      => $terms[ $id ] ?? array(),
						'variations' => $vars,
					);
				}
				return $out;
			}
		);
	}

	/**
	 * Slugs of a product's terms in a taxonomy.
	 *
	 * @param array<string,mixed> $p        Product.
	 * @param string              $taxonomy Taxonomy.
	 * @return string[]
	 */
	private function slugs( array $p, string $taxonomy ): array {
		$terms = $this->terms( $taxonomy );

		return array_map( static fn( int $id ): string => (string) ( $terms[ $id ]['slug'] ?? '' ), $p['terms'][ $taxonomy ] ?? array() );
	}

	/**
	 * Terms of a taxonomy (read once).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int,array<string,mixed>>
	 */
	private function terms( string $taxonomy ): array {
		return $this->r->memo( 'terms:' . $taxonomy, fn(): array => $this->r->woo->terms( $taxonomy ) );
	}

	/**
	 * Global attributes: taxonomy (pa_*) => attribute row.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function global_attributes(): array {
		return $this->r->memo(
			'attributes',
			function (): array {
				$out = array();
				foreach ( $this->r->woo->attribute_taxonomies() as $row ) {
					$out[ 'pa_' . $row['attribute_name'] ] = $row;
				}
				return $out;
			}
		);
	}

	/**
	 * A product's attributes (_product_attributes): key => name, is_taxonomy, is_variation, values (custom ones).
	 *
	 * @param array<string,string> $meta     Product meta.
	 * @param bool                 $variable The product is variable.
	 * @return array<string,array{name:string,taxonomy:bool,variation:bool,values:string[],position:int}>
	 */
	private static function product_attributes( array $meta, bool $variable ): array {
		$out = array();
		foreach ( WooMap::unserialize( (string) ( $meta['_product_attributes'] ?? '' ) ) as $key => $attribute ) {
			if ( ! is_array( $attribute ) ) {
				continue;
			}
			$out[ (string) $key ] = array(
				'name'      => (string) ( $attribute['name'] ?? $key ),
				'taxonomy'  => ! empty( $attribute['is_taxonomy'] ),
				'variation' => $variable && ! empty( $attribute['is_variation'] ),
				'values'    => array_values( array_filter( array_map( 'trim', explode( '|', (string) ( $attribute['value'] ?? '' ) ) ), 'strlen' ) ),
				'position'  => (int) ( $attribute['position'] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * Key of a custom attribute (group or feature) and of one of its values.
	 *
	 * @param string $name  Attribute name.
	 * @param string $value Value ('' for the attribute itself).
	 */
	private static function key( string $name, string $value = '' ): string {
		return 'l' . md5( mb_strtolower( trim( $name ) ) . ( '' === $value ? '' : '|' . mb_strtolower( trim( $value ) ) ) );
	}

	/**
	 * Every product's attributes, once: custom attributes of variations (groups with their values) and attributes
	 * that only describe (features with their values).
	 *
	 * @return array{groups:array<string,array{name:string,values:array<string,string>}>,features:array<string,array{name:string,position:int,values:array<string,string>}>}
	 */
	private function scan(): array {
		return $this->r->memo(
			'scan',
			function (): array {
				$all      = $this->r->woo->meta_by_key( '_product_attributes', 'product' );
				$types    = $this->r->woo->object_terms( array_keys( $all ), array( 'product_type' ) );
				$variable = $this->terms( 'product_type' );
				$out      = array(
					'groups'   => array(),
					'features' => array(),
				);
				foreach ( $all as $id => $value ) {
					$is_variable = 'variable' === ( $variable[ $types[ $id ]['product_type'][0] ?? 0 ]['slug'] ?? '' );
					foreach ( self::product_attributes( array( '_product_attributes' => $value ), $is_variable ) as $key => $attribute ) {
						$out = $this->scan_one( $out, (string) $key, $attribute );
					}
				}
				return $out;
			}
		);
	}

	/**
	 * Adds one product attribute to the scan.
	 *
	 * @param array<string,mixed>                                                                   $out       Scan so far.
	 * @param string                                                                                $key       Attribute key.
	 * @param array{name:string,taxonomy:bool,variation:bool,values:string[],position:int}          $attribute Attribute.
	 * @return array<string,mixed>
	 */
	private function scan_one( array $out, string $key, array $attribute ): array {
		if ( $attribute['taxonomy'] ) {
			$global = $this->global_attributes()[ $key ] ?? null;
			if ( null !== $global && ! $attribute['variation'] ) {
				$fkey                       = 'g' . $global['attribute_id'];
				$out['features'][ $fkey ] ??= array(
					'name'     => (string) ( '' !== $global['attribute_label'] ? $global['attribute_label'] : $global['attribute_name'] ),
					'position' => $attribute['position'],
					'values'   => array(),
				);
				foreach ( $this->terms( $key ) as $term_id => $term ) {
					$out['features'][ $fkey ]['values'][ 'g' . $term_id ] = (string) $term['name'];
				}
			}
			return $out;
		}
		$part                    = $attribute['variation'] ? 'groups' : 'features';
		$gkey                    = self::key( $attribute['name'] );
		$out[ $part ][ $gkey ] ??= array(
			'name'     => $attribute['name'],
			'position' => $attribute['position'],
			'values'   => array(),
		);
		foreach ( $attribute['values'] as $value ) {
			$out[ $part ][ $gkey ]['values'][ self::key( $attribute['name'], $value ) ] = $value;
		}

		return $out;
	}

	/**
	 * Image file of an attachment as a _media entry; null when it has no file.
	 *
	 * @param int    $attachment Attachment id.
	 * @param string $fallback   Title when the file has none.
	 * @return array{0:string,1:string,2:string}|null
	 */
	private function media( int $attachment, string $fallback ): ?array {
		if ( $attachment <= 0 ) {
			return null;
		}
		$files = $this->r->memo( 'file:' . $attachment, fn(): array => $this->r->woo->attachments( array( $attachment ) ) );
		if ( ! isset( $files[ $attachment ] ) || '' === $files[ $attachment ][0] ) {
			return null;
		}
		[ $path, $title, $alt ] = $files[ $attachment ];

		return array( $path, '', '' !== $alt ? $alt : ( '' !== $title ? $title : $fallback ) );
	}

	/**
	 * Categories, parents first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function categories(): array {
		$terms = $this->terms( 'product_cat' );
		$depth = static function ( int $id ) use ( $terms ): int {
			$level = 0;
			for ( $parent = (int) ( $terms[ $id ]['parent'] ?? 0 ); $parent > 0 && $level < 100; $parent = (int) ( $terms[ $parent ]['parent'] ?? 0 ) ) {
				++$level;
			}
			return $level;
		};
		$now   = current_time( 'mysql' );
		$out   = array();
		foreach ( $terms as $id => $term ) {
			$parent = (int) $term['parent'];
			$row    = array(
				'id_category'      => $id,
				'name'             => (string) $term['name'],
				'description'      => (string) $term['description'],
				'link_rewrite'     => urldecode( (string) $term['slug'] ),
				'position'         => (int) ( $term['meta']['order'] ?? 0 ),
				'active'           => 1,
				'is_root_category' => 0,
				'date_add'         => $now,
				'date_upd'         => $now,
				'_depth'           => $depth( $id ),
			);
			$media  = $this->media( (int) ( $term['meta']['thumbnail_id'] ?? 0 ), (string) $term['name'] );
			$row   += null === $media ? array() : array( '_media' => $media );
			$row   += $parent > 0 && isset( $terms[ $parent ] ) ? array( 'id_parent' => $parent ) : array( '_ours' => array( 'id_parent' => $this->r->home_category() ) );
			$out[]  = $row;
		}
		usort( $out, static fn( array $a, array $b ): int => array( $a['_depth'], $a['id_category'] ) <=> array( $b['_depth'], $b['id_category'] ) );

		return $out;
	}

	/**
	 * Every customer group may see the categories.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function category_groups(): array {
		$groups = array_unique( array( $this->r->setting( 'BS_UNIDENTIFIED_GROUP' ), $this->r->setting( 'BS_GUEST_GROUP' ), $this->r->setting( 'BS_CUSTOMER_GROUP' ) ) );
		$out    = array();
		foreach ( array_keys( $this->terms( 'product_cat' ) ) as $id ) {
			foreach ( array_filter( $groups ) as $group ) {
				$out[] = array(
					'id_category' => $id,
					'_ours'       => array( 'id_group' => $group ),
				);
			}
		}

		return $out;
	}

	/**
	 * Brands (WooCommerce Brands, product_brand) as manufacturers.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function brands(): array {
		$out = array();
		$now = current_time( 'mysql' );
		foreach ( $this->terms( 'product_brand' ) as $id => $term ) {
			$row   = array(
				'id_manufacturer'   => $id,
				'name'              => (string) $term['name'],
				'description'       => (string) $term['description'],
				'short_description' => '',
				'active'            => 1,
				'date_add'          => $now,
				'date_upd'          => $now,
			);
			$media = $this->media( (int) ( $term['meta']['thumbnail_id'] ?? 0 ), (string) $term['name'] );
			$out[] = $row + ( null === $media ? array() : array( '_media' => $media ) );
		}

		return $out;
	}

	/**
	 * Attribute groups: global attributes and custom attributes of variations.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function attribute_groups(): array {
		$out = array();
		foreach ( $this->global_attributes() as $row ) {
			$label = (string) ( '' !== (string) $row['attribute_label'] ? $row['attribute_label'] : $row['attribute_name'] );
			$out[] = array(
				'id_attribute_group' => (int) $row['attribute_id'],
				'name'               => $label,
				'public_name'        => $label,
				'group_type'         => 'select',
				'is_color_group'     => 0,
				'position'           => count( $out ),
			);
		}
		foreach ( $this->scan()['groups'] as $key => $group ) {
			$out[] = array(
				'id_attribute_group' => $key,
				'name'               => $group['name'],
				'public_name'        => $group['name'],
				'group_type'         => 'select',
				'is_color_group'     => 0,
				'position'           => count( $out ),
			);
		}

		return $out;
	}

	/**
	 * Attribute values: terms of the global attributes and values of custom variation attributes.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function attributes(): array {
		$out = array();
		foreach ( $this->global_attributes() as $taxonomy => $row ) {
			foreach ( $this->terms( $taxonomy ) as $id => $term ) {
				$out[] = array(
					'id_attribute'       => $id,
					'id_attribute_group' => (int) $row['attribute_id'],
					'name'               => (string) $term['name'],
					'color'              => '',
					'position'           => (int) ( $term['meta']['order'] ?? 0 ),
				);
			}
		}
		foreach ( $this->scan()['groups'] as $key => $group ) {
			$position = 0;
			foreach ( $group['values'] as $value_key => $value ) {
				$out[] = array(
					'id_attribute' => $value_key,
					'name'         => $value,
					'color'        => '',
					'position'     => $position++,
					'_ours'        => array( 'id_attribute_group' => $this->r->ours( 'attribute_group', $key ) ),
				);
			}
		}

		return $out;
	}

	/**
	 * Features: attributes that only describe products.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function features(): array {
		$out = array();
		foreach ( $this->scan()['features'] as $key => $feature ) {
			$out[] = array(
				'id_feature' => $key,
				'name'       => $feature['name'],
				'position'   => count( $out ),
			);
		}

		return $out;
	}

	/**
	 * Feature values.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function feature_values(): array {
		$out = array();
		foreach ( $this->scan()['features'] as $key => $feature ) {
			foreach ( $feature['values'] as $value_key => $value ) {
				$out[] = array(
					'id_feature_value' => $value_key,
					'value'            => $value,
					'custom'           => 0,
					'_ours'            => array( 'id_feature' => $this->r->ours( 'feature', $key ) ),
				);
			}
		}

		return $out;
	}

	/**
	 * Tags.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function tags(): array {
		$out = array();
		foreach ( $this->terms( 'product_tag' ) as $id => $term ) {
			$out[] = array(
				'id_tag' => $id,
				'name'   => (string) $term['name'],
			);
		}

		return $out;
	}

	/**
	 * Tax rate of a tax class at the shop's address (0 when not taxed).
	 *
	 * @param string $tax_class  Tax class ('' = standard).
	 * @param string $status Tax status (taxable, shipping, none).
	 */
	private function rate( string $tax_class, string $status ): float {
		$c = $this->r->context();

		return $c['taxes'] && 'taxable' === ( '' === $status ? 'taxable' : $status ) ? WooMap::base_rate( $c['rates'], $c['country'], $c['state'], $tax_class ) : 0.0;
	}

	/**
	 * Tax class of a variation ("parent" = the product's).
	 *
	 * @param array<string,string> $vmeta Variation meta.
	 * @param array<string,string> $meta  Product meta.
	 */
	private static function class_of( array $vmeta, array $meta ): string {
		$tax_class = (string) ( $vmeta['_tax_class'] ?? 'parent' );

		return 'parent' === $tax_class ? (string) ( $meta['_tax_class'] ?? '' ) : $tax_class;
	}

	/**
	 * Enabled variations of a product.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	private static function enabled( array $p ): array {
		return array_values( array_filter( $p['variations'], static fn( array $v ): bool => 'publish' === $v['post']['post_status'] ) );
	}

	/**
	 * Price of a product without tax: its regular price, or for a variable product its cheapest variation.
	 *
	 * @param array<string,mixed> $p Product.
	 */
	private function base_price( array $p ): float {
		$meta = $p['meta'];
		$tax  = (string) ( $meta['_tax_status'] ?? 'taxable' );
		if ( array() === $p['variations'] ) {
			$price = (string) ( $meta['_regular_price'] ?? '' );
			return WooMap::net( '' !== $price ? $price : (string) ( $meta['_price'] ?? '0' ), $this->rate( (string) ( $meta['_tax_class'] ?? '' ), $tax ), $this->r->context()['incl'] );
		}
		$prices = array();
		foreach ( self::enabled( $p ) as $v ) {
			if ( '' !== (string) ( $v['meta']['_regular_price'] ?? '' ) ) {
				$prices[] = $this->variation_price( $p, $v );
			}
		}

		return array() === $prices ? 0.0 : min( $prices );
	}

	/**
	 * Regular price of a variation without tax.
	 *
	 * @param array<string,mixed> $p Product.
	 * @param array<string,mixed> $v Variation.
	 */
	private function variation_price( array $p, array $v ): float {
		return WooMap::net( (string) ( $v['meta']['_regular_price'] ?? '0' ), $this->rate( self::class_of( $v['meta'], $p['meta'] ), (string) ( $p['meta']['_tax_status'] ?? 'taxable' ) ), $this->r->context()['incl'] );
	}

	/**
	 * A weight or size in our unit.
	 *
	 * @param string $value Value.
	 * @param string $kind  weight or size.
	 */
	private function unit( string $value, string $kind ): float {
		[ $from, $to ] = $this->r->context()[ $kind ];

		return '' === $value ? 0.0 : WooMap::convert( $value, $from, $to );
	}

	/**
	 * Product type slug.
	 *
	 * @param array<string,mixed> $p Product.
	 */
	private function type( array $p ): string {
		return $this->slugs( $p, 'product_type' )[0] ?? 'simple';
	}

	/**
	 * The product row.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function product( array $p ): array {
		$post = $p['post'];
		$meta = $p['meta'];
		$kind = WooMap::product_kind( $this->type( $p ), 'yes' === ( $meta['_virtual'] ?? '' ), 'yes' === ( $meta['_downloadable'] ?? '' ) );
		if ( null === $kind ) {
			return array(
				array(
					'id_product' => (int) $post['ID'],
					/* translators: 1: product name, 2: product type. */
					'_skip'      => sprintf( __( '%1$s: product type "%2$s" belongs to another plugin.', 'bs-store' ), (string) $post['post_title'], $this->type( $p ) ),
				),
			);
		}
		$gtin  = WooMap::gtin( (string) ( $meta['_global_unique_id'] ?? '' ) );
		$stock = $this->product_stock( $p );
		$row   = array(
			'id_product'          => (int) $post['ID'],
			'name'                => (string) $post['post_title'],
			'description'         => (string) $post['post_content'],
			'description_short'   => (string) $post['post_excerpt'] . $this->external_link( $meta ),
			'link_rewrite'        => urldecode( (string) $post['post_name'] ),
			'reference'           => (string) ( $meta['_sku'] ?? '' ),
			'ean13'               => $gtin['ean13'],
			'upc'                 => $gtin['upc'],
			'price'               => $this->base_price( $p ),
			'wholesale_price'     => (float) ( $meta['_cogs_total_value'] ?? 0 ),
			'on_sale'             => $this->on_sale( $p ) ? 1 : 0,
			'quantity'            => $stock['quantity'],
			'out_of_stock'        => $stock['out_of_stock'],
			'minimal_quantity'    => 1,
			'weight'              => $this->unit( (string) ( $meta['_weight'] ?? '' ), 'weight' ),
			'width'               => $this->unit( (string) ( $meta['_width'] ?? '' ), 'size' ),
			'height'              => $this->unit( (string) ( $meta['_height'] ?? '' ), 'size' ),
			'depth'               => $this->unit( (string) ( $meta['_length'] ?? '' ), 'size' ),
			'is_virtual'          => $kind['virtual'] ? 1 : 0,
			'active'              => WooMap::active( (string) $post['post_status'] ),
			'visibility'          => WooMap::visibility( $this->slugs( $p, 'product_visibility' ) ),
			'available_for_order' => $kind['orderable'] ? 1 : 0,
			'show_price'          => 'grouped' === $this->type( $p ) ? 0 : 1,
			'condition'           => 'new',
			'meta_title'          => (string) ( $meta['_yoast_wpseo_title'] ?? '' ),
			'meta_description'    => (string) ( $meta['_yoast_wpseo_metadesc'] ?? '' ),
			'date_add'            => WooReader::local( (string) $post['post_date_gmt'] ),
			'date_upd'            => WooReader::local( (string) $post['post_modified_gmt'] ),
			'_ours'               => array( 'id_tax_rules_group' => 'taxable' === ( $meta['_tax_status'] ?? 'taxable' ) ? $this->r->tax_group( (string) ( $meta['_tax_class'] ?? '' ) ) : 0 ),
			'_problems'           => $this->product_problems( $p, $kind['note'], $gtin['problem'] ),
		);
		$cats  = $p['terms']['product_cat'] ?? array();
		if ( array() !== $cats ) {
			$primary                    = (int) ( $meta['_yoast_wpseo_primary_product_cat'] ?? 0 );
			$row['id_category_default'] = in_array( $primary, $cats, true ) ? $primary : $cats[0];
		}
		if ( isset( $p['terms']['product_brand'][0] ) ) {
			$row['id_manufacturer'] = $p['terms']['product_brand'][0];
		}
		$default = $this->default_combination( $p );
		if ( is_int( $default ) ) {
			$row['cache_default_attribute'] = $default;
		}

		return array( $row );
	}

	/**
	 * Link of an external product, added to its short description.
	 *
	 * @param array<string,string> $meta Product meta.
	 */
	private function external_link( array $meta ): string {
		$url = esc_url_raw( (string) ( $meta['_product_url'] ?? '' ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$text = (string) ( $meta['_button_text'] ?? '' );

		return '<p><a href="' . esc_url( $url ) . '" rel="nofollow">' . esc_html( '' !== $text ? $text : __( 'Buy product', 'bs-store' ) ) . '</a></p>';
	}

	/**
	 * What of a product cannot be carried over.
	 *
	 * @param array<string,mixed> $p    Product.
	 * @param string              $note Note of its type.
	 * @param string              $gtin GTIN problem.
	 * @return string[]
	 */
	private function product_problems( array $p, string $note, string $gtin ): array {
		$name     = (string) $p['post']['post_title'];
		$problems = array_filter( array( $note, $gtin ) );
		$problems = array_map( static fn( string $text ): string => $name . ': ' . $text, $problems );
		if ( 'private' === $p['post']['post_status'] || '' !== (string) $p['post']['post_password'] ) {
			/* translators: %s: product name. */
			$problems[] = sprintf( __( '%s: private or password-protected, copied as inactive.', 'bs-store' ), $name );
		}
		if ( array() !== ( $p['terms']['product_shipping_class'] ?? array() ) ) {
			/* translators: %s: product name. */
			$problems[] = sprintf( __( '%s: its shipping class is not copied.', 'bs-store' ), $name );
		}
		if ( 'yes' === ( $p['meta']['_sold_individually'] ?? '' ) ) {
			/* translators: %s: product name. */
			$problems[] = sprintf( __( '%s: "sold individually" has no place.', 'bs-store' ), $name );
		}

		return array_values( $problems );
	}

	/**
	 * True when the product or one of its variations has a sale price.
	 *
	 * @param array<string,mixed> $p Product.
	 */
	private function on_sale( array $p ): bool {
		foreach ( array_merge( array( array( 'meta' => $p['meta'] ) ), self::enabled( $p ) ) as $item ) {
			if ( null !== WooMap::sale( (string) ( $item['meta']['_regular_price'] ?? '' ), (string) ( $item['meta']['_sale_price'] ?? '' ), '', '', false ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stock of the product as a whole (combinations added up).
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array{quantity:int,out_of_stock:int}
	 */
	private function product_stock( array $p ): array {
		$meta  = $p['meta'];
		$stock = WooMap::stock( (string) ( $meta['_manage_stock'] ?? 'no' ), (string) ( $meta['_stock'] ?? '' ), (string) ( $meta['_backorders'] ?? 'no' ), (string) ( $meta['_stock_status'] ?? 'instock' ) );
		if ( array() === $p['variations'] || 'yes' === ( $meta['_manage_stock'] ?? 'no' ) ) {
			return $stock;
		}
		$stock['quantity'] = 0;
		foreach ( $this->expanded( $p ) as $c ) {
			$stock['quantity'] += $this->combination_stock( $p, $c )['quantity'];
		}

		return $stock;
	}

	/**
	 * Stock of a combination: a variation that does not count its own stock follows the product; a variation made into
	 * several combinations ("any" value) keeps its stock on the first of them.
	 *
	 * @param array<string,mixed> $p Product.
	 * @param array<string,mixed> $c Combination (see expanded()).
	 * @return array{quantity:int,out_of_stock:int}
	 */
	private function combination_stock( array $p, array $c ): array {
		$meta = $c['v']['meta'];
		if ( 'yes' !== ( $meta['_manage_stock'] ?? 'no' ) && 'yes' === ( $p['meta']['_manage_stock'] ?? 'no' ) ) {
			return array(
				'quantity'     => 0,
				'out_of_stock' => WooMap::stock( 'yes', '0', (string) ( $p['meta']['_backorders'] ?? 'no' ), '' )['out_of_stock'],
			);
		}
		$stock = WooMap::stock( (string) ( $meta['_manage_stock'] ?? 'no' ), (string) ( $meta['_stock'] ?? '' ), (string) ( $meta['_backorders'] ?? 'no' ), (string) ( $meta['_stock_status'] ?? 'instock' ) );

		return $c['first'] ? $stock : array( 'quantity' => 0 ) + $stock;
	}

	/**
	 * Combinations of a variable product: each enabled variation, and for a variation that leaves an attribute open
	 * ("any size") one combination per value of that attribute. A combination that an earlier variation already
	 * covers is left out (WooCommerce takes the first matching variation too).
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array{v:array<string,mixed>,key:int|string,values:array<string,string>,first:bool}>
	 */
	private function expanded( array $p ): array {
		return $this->r->memo(
			'expanded:' . $p['post']['ID'],
			function () use ( $p ): array {
				$attributes = array_filter( self::product_attributes( $p['meta'], true ), static fn( array $a ): bool => $a['variation'] );
				$out        = array();
				$seen       = array();
				foreach ( self::enabled( $p ) as $v ) {
					$sets = array( array() );
					foreach ( $attributes as $key => $attribute ) {
						$value   = (string) ( $v['meta'][ 'attribute_' . $key ] ?? '' );
						$choices = '' !== $value ? array( $value ) : ( $attribute['taxonomy'] ? $this->slugs( $p, (string) $key ) : $attribute['values'] );
						$next    = array();
						foreach ( $sets as $set ) {
							foreach ( $choices as $choice ) {
								$next[] = $set + array( (string) $key => strtolower( $choice ) );
							}
						}
						$sets = $next;
					}
					foreach ( $sets as $n => $set ) {
						$sign = wp_json_encode( $set );
						if ( isset( $seen[ $sign ] ) ) {
							continue;
						}
						$seen[ $sign ] = true;
						$out[]         = array(
							'v'      => $v,
							'key'    => 0 === $n ? (int) $v['post']['ID'] : 'v' . $v['post']['ID'] . ':' . $n,
							'values' => $set,
							'first'  => 0 === $n,
						);
					}
				}
				return $out;
			}
		);
	}

	/**
	 * A combination's own id (int, rewritten) or, for the extra ones of an "any" variation, our id ('_ours').
	 *
	 * @param array<string,mixed> $c Combination.
	 * @return array<string,mixed>
	 */
	private function combination_column( array $c ): array {
		return is_int( $c['key'] )
			? array( 'id_product_attribute' => $c['key'] )
			: array( '_ours' => array( 'id_product_attribute' => $this->r->ours( 'product_attribute', $c['key'] ) ) );
	}

	/**
	 * The combination chosen by default (_default_attributes); null for none.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return int|string|null
	 */
	private function default_combination( array $p ): int|string|null {
		$wanted = array_map( static fn( $value ): string => strtolower( (string) $value ), WooMap::unserialize( (string) ( $p['meta']['_default_attributes'] ?? '' ) ) );
		if ( array() === $wanted ) {
			return null;
		}
		foreach ( $this->expanded( $p ) as $c ) {
			if ( array_intersect_assoc( $wanted, $c['values'] ) === $wanted ) {
				return $c['key'];
			}
		}

		return null;
	}

	/**
	 * Category links.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function category_products( array $p ): array {
		return array_map(
			static fn( int $category ): array => array(
				'id_category' => $category,
				'id_product'  => (int) $p['post']['ID'],
				'position'    => (int) $p['post']['menu_order'],
			),
			$p['terms']['product_cat'] ?? array()
		);
	}

	/**
	 * Image attachments of a product: its image, its gallery, then images of variations not in the gallery.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return int[]
	 */
	private static function image_ids( array $p ): array {
		$ids = array_merge( array( (int) ( $p['meta']['_thumbnail_id'] ?? 0 ) ), WooMap::ids( (string) ( $p['meta']['_product_image_gallery'] ?? '' ) ) );
		foreach ( $p['variations'] as $v ) {
			$ids[] = (int) ( $v['meta']['_thumbnail_id'] ?? 0 );
		}

		return array_values( array_unique( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) ) );
	}

	/**
	 * Images (the first one is the cover).
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function images( array $p ): array {
		$id    = (int) $p['post']['ID'];
		$files = $this->r->woo->attachments( self::image_ids( $p ) );
		$out   = array();
		foreach ( self::image_ids( $p ) as $position => $attachment ) {
			$file   = $files[ $attachment ] ?? array( '', '', '' );
			$legend = '' !== $file[2] ? $file[2] : (string) $p['post']['post_title'];
			$row    = array(
				'id_image'   => 'p' . $id . 'a' . $attachment,
				'id_product' => $id,
				'position'   => $position,
				'cover'      => 0 === $position ? 1 : 0,
				'legend'     => $legend,
				'_media'     => array( $file[0], '', $legend ),
			);
			if ( '' === $file[0] ) {
				/* translators: 1: product name, 2: attachment id. */
				$row['_skip'] = sprintf( __( '%1$s: image %2$d has no file in the old site.', 'bs-store' ), (string) $p['post']['post_title'], $attachment );
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Variations as combinations.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function combinations( array $p ): array {
		$base    = $this->base_price( $p );
		$weight  = $this->unit( (string) ( $p['meta']['_weight'] ?? '' ), 'weight' );
		$default = $this->default_combination( $p );
		$out     = array();
		foreach ( $p['variations'] as $v ) {
			if ( 'publish' !== $v['post']['post_status'] ) {
				$out[] = array(
					'id_product_attribute' => (int) $v['post']['ID'],
					/* translators: %s: variation name. */
					'_skip'                => sprintf( __( '%s: switched off in WooCommerce.', 'bs-store' ), (string) $v['post']['post_title'] ),
				);
			}
		}
		foreach ( $this->expanded( $p ) as $c ) {
			$meta  = $c['v']['meta'];
			$gtin  = WooMap::gtin( (string) ( $meta['_global_unique_id'] ?? '' ) );
			$stock = $this->combination_stock( $p, $c );
			$out[] = array(
				'id_product_attribute' => $c['key'],
				'id_product'           => (int) $p['post']['ID'],
				'reference'            => (string) ( $meta['_sku'] ?? '' ),
				'ean13'                => $gtin['ean13'],
				'upc'                  => $gtin['upc'],
				'wholesale_price'      => (float) ( $meta['_cogs_total_value'] ?? 0 ),
				'price'                => '' === (string) ( $meta['_regular_price'] ?? '' ) ? 0.0 : WooMap::impact( $this->variation_price( $p, $c['v'] ), $base ),
				'weight'               => WooMap::impact( $this->unit( (string) ( $meta['_weight'] ?? '' ), 'weight' ), $weight ),
				'width'                => $this->unit( (string) ( $meta['_width'] ?? '' ), 'size' ),
				'height'               => $this->unit( (string) ( $meta['_height'] ?? '' ), 'size' ),
				'depth'                => $this->unit( (string) ( $meta['_length'] ?? '' ), 'size' ),
				'quantity'             => $stock['quantity'],
				'default_on'           => $c['key'] === $default ? 1 : 0,
				'minimal_quantity'     => 1,
				'_problems'            => array_values( array_filter( array( $gtin['problem'], $this->any_note( $p, $c ) ) ) ),
			);
		}

		return $out;
	}

	/**
	 * Note for the first combination of a variation that was made into several.
	 *
	 * @param array<string,mixed> $p Product.
	 * @param array<string,mixed> $c Combination.
	 */
	private function any_note( array $p, array $c ): string {
		$count = count( array_filter( $this->expanded( $p ), static fn( array $other ): bool => $other['v']['post']['ID'] === $c['v']['post']['ID'] ) );
		if ( ! $c['first'] || $count < 2 ) {
			return '';
		}

		/* translators: 1: variation name, 2: number of combinations. */
		return sprintf( __( '%1$s: "any" value made into %2$d combinations; its stock is on the first one, check the others.', 'bs-store' ), (string) $c['v']['post']['post_title'], $count );
	}

	/**
	 * Attribute values of the combinations.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function combination_values( array $p ): array {
		$attributes = self::product_attributes( $p['meta'], true );
		$out        = array();
		foreach ( $this->expanded( $p ) as $c ) {
			foreach ( $c['values'] as $key => $value ) {
				$attribute = $attributes[ $key ];
				$row       = $this->combination_column( $c );
				if ( $attribute['taxonomy'] ) {
					$by_slug             = array_change_key_case( array_column( $this->terms( (string) $key ), 'term_id', 'slug' ) );
					$row['id_attribute'] = (int) ( $by_slug[ $value ] ?? 0 );
				} else {
					$row['_ours']['id_attribute'] = $this->r->ours( 'attribute', self::key( $attribute['name'], $this->label( $attribute['values'], $value ) ) );
				}
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * The value of a custom attribute as written on the product (variations may keep another letter case).
	 *
	 * @param string[] $values Values of the attribute.
	 * @param string   $value  Value of the variation.
	 */
	private function label( array $values, string $value ): string {
		foreach ( $values as $candidate ) {
			if ( 0 === strcasecmp( $candidate, $value ) || sanitize_title( $candidate ) === $value ) {
				return $candidate;
			}
		}

		return $value;
	}

	/**
	 * Images of the combinations.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function combination_images( array $p ): array {
		$out = array();
		foreach ( $this->expanded( $p ) as $c ) {
			$attachment = (int) ( $c['v']['meta']['_thumbnail_id'] ?? 0 );
			if ( $attachment > 0 ) {
				$row                      = $this->combination_column( $c );
				$row['_ours']['id_image'] = $this->r->ours( 'image', 'p' . $p['post']['ID'] . 'a' . $attachment );
				$out[]                    = $row;
			}
		}

		return $out;
	}

	/**
	 * Sale prices of the product and its combinations.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function sale_prices( array $p ): array {
		$out   = array();
		$items = array() === $p['variations'] ? array(
			array(
				'v'   => array( 'meta' => $p['meta'] ),
				'key' => 0,
			),
		) : $this->expanded( $p );
		foreach ( $items as $c ) {
			$meta = $c['v']['meta'];
			$sale = WooMap::sale( (string) ( $meta['_regular_price'] ?? '' ), (string) ( $meta['_sale_price'] ?? '' ), (string) ( $meta['_sale_price_dates_from'] ?? '' ), (string) ( $meta['_sale_price_dates_to'] ?? '' ), $this->r->context()['incl'] );
			if ( null === $sale ) {
				continue;
			}
			$row   = array(
				'id_specific_price' => 's' . ( 0 === $c['key'] ? $p['post']['ID'] : $c['key'] ),
				'id_product'        => (int) $p['post']['ID'],
				'price'             => -1,
				'from_quantity'     => 1,
				'reduction'         => $sale['reduction'],
				'reduction_tax'     => $sale['reduction_tax'],
				'reduction_type'    => $sale['reduction_type'],
				'from'              => WooReader::local( $sale['from'] ),
				'to'                => WooReader::local( $sale['to'] ),
				'id_shop'           => 0,
				'id_shop_group'     => 0,
			);
			$out[] = 0 === $c['key'] ? $row : array_merge_recursive( $row, $this->combination_column( $c ) );
		}

		return $out;
	}

	/**
	 * Download files (files of the old site's uploads folder only).
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function downloads( array $p ): array {
		if ( 'yes' !== ( $p['meta']['_downloadable'] ?? '' ) ) {
			return array();
		}
		$id  = (int) $p['post']['ID'];
		$out = array();
		foreach ( WooMap::unserialize( (string) ( $p['meta']['_downloadable_files'] ?? '' ) ) as $key => $file ) {
			$url  = (string) ( $file['file'] ?? '' );
			$name = (string) ( '' !== (string) ( $file['name'] ?? '' ) ? $file['name'] : basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
			$path = self::inside( $url, $this->r->context()['uploads'] );
			$row  = array(
				'id_product_download' => 'd' . $id . ':' . $key,
				'id_product'          => $id,
				'display_filename'    => $name,
				'filename'            => basename( $path ),
				'date_add'            => current_time( 'mysql' ),
				'date_expiration'     => WooMap::NO_DATE,
				'nb_days_accessible'  => max( 0, (int) ( $p['meta']['_download_expiry'] ?? 0 ) ),
				'nb_downloadable'     => max( 0, (int) ( $p['meta']['_download_limit'] ?? 0 ) ),
				'active'              => 1,
				'is_shareable'        => 0,
				'_media'              => array( $path, basename( $path ), $name ),
			);
			if ( '' === $path ) {
				/* translators: 1: product name, 2: file address. */
				$row['_skip'] = sprintf( __( '%1$s: the download %2$s is not in the old site’s uploads folder; add the file on the product page.', 'bs-store' ), (string) $p['post']['post_title'], $url );
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Path of a file address inside the uploads folder ('' when it is elsewhere); http and https count the same.
	 *
	 * @param string $url     File address.
	 * @param string $uploads Address of the uploads folder.
	 */
	private static function inside( string $url, string $uploads ): string {
		$strip = static fn( string $address ): string => (string) preg_replace( '#^https?://#i', '', $address );
		$base  = trailingslashit( $strip( $uploads ) );
		$file  = $strip( $url );

		return '/' !== $base && str_starts_with( $file, $base ) && ! str_contains( $file, '..' ) ? substr( $file, strlen( $base ) ) : '';
	}

	/**
	 * Tag links.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function product_tags( array $p ): array {
		return array_map(
			static fn( int $tag ): array => array(
				'id_product' => (int) $p['post']['ID'],
				'id_tag'     => $tag,
			),
			$p['terms']['product_tag'] ?? array()
		);
	}

	/**
	 * Accessories: up-sells, cross-sells and the products of a grouped product.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function accessories( array $p ): array {
		$id     = (int) $p['post']['ID'];
		$others = array();
		foreach ( array( '_upsell_ids', '_crosssell_ids', '_children' ) as $key ) {
			$others = array_merge( $others, WooMap::ids( (string) ( $p['meta'][ $key ] ?? '' ) ) );
		}

		return array_map(
			static fn( int $other ): array => array(
				'id_product_1' => $id,
				'id_product_2' => $other,
			),
			array_values( array_diff( array_unique( $others ), array( $id ) ) )
		);
	}

	/**
	 * Feature values of a product (its attributes that only describe it).
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function product_features( array $p ): array {
		$out = array();
		foreach ( self::product_attributes( $p['meta'], array() !== $p['variations'] || 'variable' === $this->type( $p ) ) as $key => $attribute ) {
			if ( $attribute['variation'] ) {
				continue;
			}
			$global  = $attribute['taxonomy'] ? ( $this->global_attributes()[ $key ] ?? null ) : null;
			$feature = null === $global ? self::key( $attribute['name'] ) : 'g' . $global['attribute_id'];
			$values  = null === $global
				? array_map( static fn( string $value ): string => self::key( $attribute['name'], $value ), $attribute['values'] )
				: array_map( static fn( int $term ): string => 'g' . $term, $p['terms'][ $key ] ?? array() );
			foreach ( $attribute['taxonomy'] && null === $global ? array() : $values as $value ) {
				$out[] = array(
					'id_product' => (int) $p['post']['ID'],
					'_ours'      => array(
						'id_feature'       => $this->r->ours( 'feature', $feature ),
						'id_feature_value' => $this->r->ours( 'feature_value', $value ),
					),
				);
			}
		}

		return $out;
	}

	/**
	 * Stock rows: the product as a whole, and each combination.
	 *
	 * @param array<string,mixed> $p Product.
	 * @return array<int,array<string,mixed>>
	 */
	public function stock( array $p ): array {
		$id    = (int) $p['post']['ID'];
		$total = $this->product_stock( $p );
		$out   = array(
			array(
				'id_stock_available'   => 'p' . $id,
				'id_product'           => $id,
				'id_product_attribute' => 0,
				'quantity'             => $total['quantity'],
				'out_of_stock'         => $total['out_of_stock'],
				'depends_on_stock'     => 0,
				'id_shop'              => 1,
				'id_shop_group'        => 0,
			),
		);
		foreach ( $this->expanded( $p ) as $c ) {
			$stock = $this->combination_stock( $p, $c );
			$out[] = array(
				'id_stock_available' => 'v' . $c['key'],
				'id_product'         => $id,
				'quantity'           => $stock['quantity'],
				'out_of_stock'       => $stock['out_of_stock'],
				'depends_on_stock'   => 0,
				'id_shop'            => 1,
				'id_shop_group'      => 0,
			) + $this->combination_column( $c );
		}

		return $out;
	}
}
