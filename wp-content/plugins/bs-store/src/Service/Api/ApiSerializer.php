<?php
/**
 * Turns the storefront's views and rows into the JSON the store API hands out.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Api;

use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StoreText;
use Closure;

/**
 * Every method copies listed keys only (allow-list), so a column added to a table or a key added to a storefront view
 * never reaches a client by accident. Texts are translated (StoreText) and not escaped: the client escapes them for
 * its own output. Descriptions are the shop's HTML, as the storefront prints it.
 */
final class ApiSerializer {

	/** Keys of a product card. */
	public const CARD_KEYS = array( 'id', 'name', 'slug', 'url', 'image', 'price', 'on_sale', 'is_new', 'has_combinations', 'minimal_quantity', 'availability', 'can_add' );

	/** Keys of a product detail. */
	public const PRODUCT_KEYS = array( 'id', 'name', 'slug', 'url', 'reference', 'condition', 'description_short', 'description', 'images', 'price', 'availability', 'minimal_quantity', 'online_only', 'on_sale', 'can_buy', 'customizable', 'customization_fields', 'quantity_discounts', 'features', 'attachments', 'pack', 'accessories', 'attribute_groups', 'default_combination', 'combinations', 'manufacturer', 'breadcrumb', 'seo' );

	/** Keys of a category. */
	public const CATEGORY_KEYS = array( 'id', 'parent', 'name', 'slug', 'url', 'description', 'image', 'depth', 'position', 'children_count', 'seo' );

	/** Address fields a customer sees and sends (AccountService::ADDRESS_FIELDS). */
	public const ADDRESS_FIELDS = array( 'alias', 'firstname', 'lastname', 'company', 'vat_number', 'address1', 'address2', 'postcode', 'city', 'id_country', 'id_state', 'dni', 'phone', 'phone_mobile', 'other' );

	/**
	 * Constructor.
	 *
	 * @param Closure $image fn( int $attachment_id, string $alt ): ?array — image with its sizes, null for none.
	 */
	public function __construct( private readonly Closure $image ) {}

	/**
	 * A product card (ProductPresenter::card()).
	 *
	 * @param array<string,mixed> $card  Presenter card.
	 * @param array<string,mixed> $extra slug, regular (raw regular price), tax_included.
	 * @return array<string,mixed>
	 */
	public function card( array $card, array $extra ): array {
		return array(
			'id'               => (int) $card['id'],
			'name'             => (string) $card['name'],
			'slug'             => (string) $extra['slug'],
			'url'              => (string) $card['url'],
			'image'            => ( $this->image )( (int) $card['image'], (string) $card['name'] ),
			'price'            => self::price( $card, (float) $extra['regular'], (bool) $extra['tax_included'] ),
			'on_sale'          => (bool) $card['on_sale'],
			'is_new'           => (bool) $card['is_new'],
			'has_combinations' => (bool) $card['has_combinations'],
			'minimal_quantity' => (int) $card['minimal_quantity'],
			'availability'     => self::availability( (array) $card['availability'] ),
			'can_add'          => (bool) $card['can_add'],
		);
	}

	/**
	 * A product with everything its page shows (ProductPage::view()).
	 *
	 * @param array<string,mixed> $view  Product page view.
	 * @param array<string,mixed> $extra slug, regular, tax_included, combinations (id => amount, regular), accessories (cards).
	 * @return array<string,mixed>
	 */
	public function product( array $view, array $extra ): array {
		$name = (string) $view['title'];

		return array(
			'id'                   => (int) $view['id'],
			'name'                 => $name,
			'slug'                 => (string) $extra['slug'],
			'url'                  => (string) $view['canonical'],
			'reference'            => (string) $view['reference'],
			'condition'            => array(
				'value' => (string) ( $view['condition']['value'] ?? '' ),
				'label' => (string) ( $view['condition']['label'] ?? '' ),
			),
			'description_short'    => (string) $view['description_short'],
			'description'          => (string) $view['description'],
			'images'               => $this->images( (array) $view['images'], $name ),
			'price'                => self::price( $view, (float) $extra['regular'], (bool) $extra['tax_included'] ),
			'availability'         => self::availability( (array) $view['availability'] ),
			'minimal_quantity'     => (int) $view['minimal_quantity'],
			'online_only'          => (bool) $view['online_only'],
			'on_sale'              => (bool) $view['on_sale'],
			'can_buy'              => (bool) $view['can_buy'],
			'customizable'         => (int) $view['customizable'],
			'customization_fields' => self::customization( (array) $view['customization'] ),
			'quantity_discounts'   => self::pick_all( (array) $view['quantity_discounts'], array( 'quantity', 'price', 'saving' ) ),
			'features'             => self::pick_all( (array) $view['features'], array( 'name', 'value' ) ),
			'attachments'          => self::pick_all( (array) $view['attachments'], array( 'name', 'description', 'url', 'size' ) ),
			'pack'                 => self::pick_all( (array) $view['pack'], array( 'name', 'url', 'quantity' ) ),
			'accessories'          => (array) $extra['accessories'],
			'attribute_groups'     => self::groups( (array) $view['groups'] ),
			'default_combination'  => (int) $view['default_combination'],
			'combinations'         => $this->combinations( (array) ( $view['picker']['combinations'] ?? array() ), (array) ( $extra['combinations'] ?? array() ), (bool) $extra['tax_included'], (bool) $view['show_price'] ),
			'manufacturer'         => is_array( $view['manufacturer'] ) ? self::pick( $view['manufacturer'], array( 'name', 'url' ) ) : null,
			'breadcrumb'           => self::pick_all( (array) $view['breadcrumb'], array( 'label', 'url' ) ),
			'seo'                  => array(
				'meta_title'       => (string) $view['meta_title'],
				'meta_description' => (string) $view['meta_description'],
				'canonical'        => (string) $view['canonical'],
			),
		);
	}

	/**
	 * A category row (CatalogRepository).
	 *
	 * @param array<string,mixed> $row      Row.
	 * @param string              $url      Storefront address.
	 * @param int                 $children Visible subcategories.
	 * @return array<string,mixed>
	 */
	public function category( array $row, string $url, int $children ): array {
		$name = StoreText::get( (string) $row['name'] );

		return array(
			'id'             => (int) $row['id_category'],
			'parent'         => (int) $row['id_parent'],
			'name'           => $name,
			'slug'           => (string) $row['link_rewrite'],
			'url'            => $url,
			'description'    => StoreText::get( (string) $row['description'] ),
			'image'          => ( $this->image )( (int) $row['id_image'], $name ),
			'depth'          => (int) $row['level_depth'],
			'position'       => (int) $row['position'],
			'children_count' => $children,
			'seo'            => self::seo( $row, $url ),
		);
	}

	/**
	 * A manufacturer or supplier row.
	 *
	 * @param array<string,mixed> $row    Row.
	 * @param string              $kind   manufacturer | supplier.
	 * @param string              $url    Storefront address.
	 * @param bool                $detail Whether to add the description and SEO fields.
	 * @return array<string,mixed>
	 */
	public function brand( array $row, string $kind, string $url, bool $detail ): array {
		$name = StoreText::get( (string) $row['name'] );
		$out  = array(
			'id'                => (int) $row[ 'id_' . $kind ],
			'name'              => $name,
			'slug'              => StoreLinks::slug( (string) $row['name'] ),
			'url'               => $url,
			'image'             => ( $this->image )( (int) $row['id_image'], $name ),
			'short_description' => StoreText::get( (string) ( $row['short_description'] ?? '' ) ),
		);

		return $detail ? $out + array(
			'description' => StoreText::get( (string) ( $row['description'] ?? '' ) ),
			'seo'         => self::seo( $row, $url ),
		) : $out;
	}

	/**
	 * A customer's address.
	 *
	 * @param array<string,mixed> $row   Address columns.
	 * @param string[]            $lines Address as printed lines.
	 * @return array<string,mixed>
	 */
	public function address( array $row, array $lines ): array {
		$out = array( 'id' => (int) $row['id_address'] );
		foreach ( self::ADDRESS_FIELDS as $field ) {
			$out[ $field ] = in_array( $field, array( 'id_country', 'id_state' ), true ) ? (int) ( $row[ $field ] ?? 0 ) : (string) ( $row[ $field ] ?? '' );
		}
		$out['lines'] = array_values( array_map( 'strval', $lines ) );

		return $out;
	}

	/**
	 * Price block: amounts (null when the shop hides prices), formatted texts, whether tax is included.
	 *
	 * @param array<string,mixed> $block   price_block() keys.
	 * @param float               $regular Price before discounts, raw.
	 * @param bool                $tax     Whether amounts include tax.
	 * @return array<string,mixed>
	 */
	public static function price( array $block, float $regular, bool $tax ): array {
		$show = ! empty( $block['show_price'] );

		return array(
			'show'              => $show,
			'amount'            => $show ? (float) $block['price'] : null,
			'formatted'         => (string) $block['price_formatted'],
			'regular_amount'    => $show ? $regular : null,
			'regular_formatted' => '' !== (string) $block['old_price_formatted'] ? (string) $block['old_price_formatted'] : (string) $block['price_formatted'],
			'reduction'         => (string) $block['reduction'],
			'tax_included'      => $tax,
		);
	}

	/**
	 * Availability.
	 *
	 * @param array<string,mixed> $state ProductPresenter::availability() result.
	 * @return array{state:string,text:string,orderable:bool}
	 */
	public static function availability( array $state ): array {
		return array(
			'state'     => (string) ( $state['state'] ?? '' ),
			'text'      => (string) ( $state['text'] ?? '' ),
			'orderable' => ! empty( $state['orderable'] ),
		);
	}

	/**
	 * Images of a product with their sizes.
	 *
	 * @param array<int,array<string,mixed>> $images ProductRepository::images().
	 * @param string                         $name   Product name (alt text when an image has no legend).
	 * @return array<int,array<string,mixed>>
	 */
	private function images( array $images, string $name ): array {
		$out = array();
		foreach ( $images as $image ) {
			$legend = StoreText::get( (string) ( $image['legend'] ?? '' ) );
			$data   = ( $this->image )( (int) $image['id_attachment'], '' !== $legend ? $legend : $name );
			if ( null !== $data ) {
				$out[] = $data + array( 'cover' => 1 === (int) $image['cover'] );
			}
		}

		return $out;
	}

	/**
	 * Combinations of the picker with raw prices.
	 *
	 * @param array<int,array<string,mixed>> $rows  Picker combinations.
	 * @param array<int,array<string,float>> $raw   Combination id => amount, regular.
	 * @param bool                           $tax   Whether amounts include tax.
	 * @param bool                           $shown Whether prices are shown.
	 * @return array<int,array<string,mixed>>
	 */
	private function combinations( array $rows, array $raw, bool $tax, bool $shown ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$id     = (int) $row['id'];
			$amount = (float) ( $raw[ $id ]['amount'] ?? 0 );
			$out[]  = array(
				'id'               => $id,
				'attributes'       => array_map( 'intval', (array) $row['attributes'] ),
				'reference'        => (string) $row['reference'],
				'price'            => self::price(
					array(
						'show_price'          => $shown,
						'price'               => $amount,
						'price_formatted'     => (string) $row['price'],
						'old_price_formatted' => (string) $row['old_price'],
						'reduction'           => (string) $row['reduction'],
					),
					(float) ( $raw[ $id ]['regular'] ?? $amount ),
					$tax
				),
				'images'           => array_map( 'intval', (array) $row['images'] ),
				'availability'     => self::availability( (array) $row['availability'] ),
				'minimal_quantity' => (int) $row['minimal_quantity'],
			);
		}

		return $out;
	}

	/**
	 * Attribute groups with their values.
	 *
	 * @param array<int,array<string,mixed>> $groups ProductPage groups.
	 * @return array<int,array<string,mixed>>
	 */
	private static function groups( array $groups ): array {
		$out = array();
		foreach ( $groups as $group ) {
			$out[] = self::pick( $group, array( 'id', 'name', 'type' ) ) + array( 'values' => self::pick_all( (array) $group['values'], array( 'id', 'name', 'color' ) ) );
		}

		return $out;
	}

	/**
	 * Customization fields: type "file" or "text".
	 *
	 * @param array<int,array<string,mixed>> $fields ProductPage customization.
	 * @return array<int,array<string,mixed>>
	 */
	private static function customization( array $fields ): array {
		return array_map(
			static fn( array $field ): array => array(
				'id'       => (int) $field['id_customization_field'],
				'type'     => 0 === (int) $field['type'] ? 'file' : 'text',
				'required' => 1 === (int) $field['required'],
				'name'     => (string) $field['name'],
			),
			array_values( $fields )
		);
	}

	/**
	 * SEO fields of a row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param string              $url Canonical address.
	 * @return array{meta_title:string,meta_description:string,canonical:string}
	 */
	private static function seo( array $row, string $url ): array {
		return array(
			'meta_title'       => StoreText::get( (string) ( $row['meta_title'] ?? '' ) ),
			'meta_description' => StoreText::get( (string) ( $row['meta_description'] ?? '' ) ),
			'canonical'        => $url,
		);
	}

	/**
	 * The listed keys of every row.
	 *
	 * @param array<int,mixed> $rows Rows.
	 * @param string[]         $keys Keys.
	 * @return array<int,array<string,mixed>>
	 */
	private static function pick_all( array $rows, array $keys ): array {
		return array_values( array_map( static fn( $row ): array => self::pick( (array) $row, $keys ), $rows ) );
	}

	/**
	 * The listed keys of one row (null for a missing one).
	 *
	 * @param array<string,mixed> $row  Row.
	 * @param string[]            $keys Keys.
	 * @return array<string,mixed>
	 */
	private static function pick( array $row, array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = $row[ $key ] ?? null;
		}

		return $out;
	}
}
