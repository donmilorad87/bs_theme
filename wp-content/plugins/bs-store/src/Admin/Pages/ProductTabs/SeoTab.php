<?php
/**
 * Product editor, SEO tab: page title and description for search engines, friendly URL.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\FriendlyUrl;

/**
 * An empty friendly URL is made from the name. A friendly URL another product uses is allowed but warned about.
 */
final class SeoTab implements TabInterface {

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
		return 'seo';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'SEO', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 30;
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$rewrite = (string) $product->get( 'link_rewrite' );
		if ( '' !== $rewrite && self::used_elsewhere( $product ) ) {
			printf(
				'<div class="bs-admin-notice bs-admin-notice--warning" role="status">%s</div>',
				/* translators: %s: friendly URL. */
				esc_html( sprintf( __( 'Another product also uses the friendly URL "%s". Give this product its own, so each has a unique address.', 'bs-store' ), $rewrite ) )
			);
		}
		echo '<table class="form-table" role="presentation">';
		ProductFields::text( __( 'Page title for search engines', 'bs-store' ), 'meta_title', ProductPage::old( 'meta_title', $product->get( 'meta_title' ) ), __( 'Leave empty to use the product name. Up to 128 characters; about 60 are shown.', 'bs-store' ), 'large-text' );
		ProductFields::text( __( 'Description for search engines', 'bs-store' ), 'meta_description', ProductPage::old( 'meta_description', $product->get( 'meta_description' ) ), __( 'One or two sentences shown under the title in search results. Up to 255 characters; about 160 are shown.', 'bs-store' ), 'large-text' );
		ProductFields::text( __( 'Friendly URL', 'bs-store' ), 'link_rewrite', ProductPage::old( 'link_rewrite', $rewrite ), __( 'The part of the address that names the product, for example blue-summer-dress. Leave empty to make it from the name.', 'bs-store' ), 'large-text' );
		echo '</table>';
	}

	/**
	 * Reads the fields.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		foreach ( array( 'meta_title', 'meta_description' ) as $field ) {
			$product->set( $field, is_scalar( $input[ $field ] ?? null ) ? sanitize_text_field( (string) $input[ $field ] ) : '' );
		}
		$typed = is_scalar( $input['link_rewrite'] ?? null ) ? trim( (string) $input['link_rewrite'] ) : '';
		// BS_FORCE_FRIENDLY_PRODUCT: the typed friendly URL is replaced by one made from the name.
		if ( '1' === $this->config->get( 'BS_FORCE_FRIENDLY_PRODUCT', '0' ) ) {
			$typed = '';
		}
		$product->set( 'link_rewrite', FriendlyUrl::make( '' === $typed ? (string) $product->get( 'name' ) : $typed, '1' === $this->config->get( 'BS_ALLOW_ACCENTED_CHARS_URL', '1' ) ) );

		return ProductPage::column_errors(
			$product,
			array(
				'meta_title'       => __( 'Page title for search engines', 'bs-store' ),
				'meta_description' => __( 'Description for search engines', 'bs-store' ),
				'link_rewrite'     => __( 'Friendly URL', 'bs-store' ),
			)
		);
	}

	/**
	 * Nothing outside the product row.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		return array();
	}

	/**
	 * Whether another product has the same friendly URL.
	 *
	 * @param Product $product Product.
	 */
	private static function used_elsewhere( Product $product ): bool {
		$same = Product::paginate(
			array(
				'where'    => array( 'link_rewrite' => (string) $product->get( 'link_rewrite' ) ),
				'per_page' => 2,
			)
		)['rows'];

		return array() !== array_filter( $same, static fn( Product $other ): bool => $other->id() !== $product->id() );
	}
}
