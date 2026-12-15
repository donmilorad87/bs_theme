<?php
/**
 * Public reads: active sellers and the products a visitor may see in a seller's shop.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use wpdb;

/**
 * Same visibility as the store's own lists: enabled, shown in the catalogue, in a category the visitor's groups see.
 */
final class SellerCatalog {

	/** Sort keys => column (the store's list sort keys). */
	private const ORDER = array(
		'name'     => 'p.name',
		'price'    => 'p.price',
		'date_add' => 'p.date_add',
	);

	/**
	 * Owner of each product, cached for the request (product id => seller or null).
	 *
	 * @var array<int,Seller|null>
	 */
	private array $owners = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config
	) {}

	/**
	 * Customer groups of the visitor (the store's rule: the customer's groups, else the visitors' group).
	 *
	 * @return int[]
	 */
	public function visitor_groups(): array {
		$customer = is_user_logged_in() ? Customer::find_by_user( get_current_user_id() ) : null;
		$groups   = null === $customer ? array() : Association::ids( 'customer_group', 'id_customer', $customer->id(), 'id_group' );
		if ( null !== $customer && array() === $groups ) {
			$groups = array( (int) $customer->get( 'id_default_group' ) );
		}

		return array() === $groups ? array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) ) : array_map( 'intval', $groups );
	}

	/**
	 * One page of a seller's products a visitor may see.
	 *
	 * @param int    $id_seller Seller.
	 * @param int[]  $groups    Visitor's customer groups.
	 * @param int    $page      Page, from 1.
	 * @param int    $per_page  Products per page.
	 * @param string $order     Store sort key (position | name:asc | price:desc | …).
	 * @return array{rows:Product[],total:int}
	 */
	public function products( int $id_seller, array $groups, int $page, int $per_page, string $order ): array {
		$groups   = array() === $groups ? array( 0 ) : array_values( array_map( 'intval', $groups ) );
		$in       = implode( ',', array_fill( 0, count( $groups ), '%d' ) );
		$parts    = explode( ':', $order );
		$column   = self::ORDER[ $parts[0] ] ?? 'p.date_add';
		$way      = 'asc' === ( $parts[1] ?? ( isset( self::ORDER[ $parts[0] ] ) ? 'asc' : 'desc' ) ) ? 'ASC' : 'DESC';
		$from     = "FROM %i p JOIN %i m ON m.id_product = p.id_product WHERE m.id_seller = %d AND p.active = 1 AND p.visibility IN ('both', 'catalog') AND EXISTS (SELECT 1 FROM %i gcp JOIN %i gcg ON gcg.id_category = gcp.id_category WHERE gcp.id_product = p.id_product AND gcg.id_group IN ({$in}))";
		$t        = fn( string $table ): string => $this->db->prefix . 'bs_store_' . $table;
		$params   = array( Product::table(), SellerProduct::table(), $id_seller, $t( 'category_product' ), $t( 'category_group' ), ...$groups );
		$per_page = max( 1, $per_page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $from holds placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from}", ...$params ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $column and $way come from fixed lists.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.* {$from} ORDER BY {$column} {$way}, p.id_product DESC LIMIT %d OFFSET %d", ...array( ...$params, $per_page, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A );

		return array(
			'rows'  => array_map( static fn( array $row ): Product => new Product( $row ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * One page of active sellers, by shop name.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Sellers per page.
	 * @return array{rows:Seller[],total:int}
	 */
	public function sellers( int $page, int $per_page ): array {
		return Seller::paginate(
			array(
				'where'    => array( 'status' => SellerRules::ACTIVE ),
				'orderby'  => 'shop_name',
				'per_page' => max( 1, min( 100, $per_page ) ),
				'paged'    => $page,
			)
		);
	}

	/**
	 * The seller of a product (null for the shop's own), once per request.
	 *
	 * @param int $id_product Store product.
	 */
	public function owner( int $id_product ): ?Seller {
		if ( ! array_key_exists( $id_product, $this->owners ) ) {
			$owned                       = SellerProduct::for_product( $id_product );
			$this->owners[ $id_product ] = null === $owned ? null : Seller::find( (int) $owned->get( 'id_seller' ) );
		}

		return $this->owners[ $id_product ];
	}

	/**
	 * Public address of a seller's shop.
	 *
	 * @param Seller $seller Seller.
	 */
	public static function url( Seller $seller ): string {
		return bs_store_links()->page( 'seller/' . $seller->get( 'slug' ) );
	}

	/**
	 * A seller as the public sees it (no contact, address or payout details).
	 *
	 * @param Seller $seller Seller.
	 * @return array<string,mixed>
	 */
	public static function card( Seller $seller ): array {
		return array(
			'id'          => $seller->id(),
			'slug'        => (string) $seller->get( 'slug' ),
			'name'        => (string) $seller->get( 'shop_name' ),
			'description' => (string) $seller->get( 'description' ),
			'logo'        => (string) wp_get_attachment_image_url( (int) $seller->get( 'id_logo' ), 'medium' ),
			'banner'      => (string) wp_get_attachment_image_url( (int) $seller->get( 'id_banner' ), 'large' ),
			'url'         => self::url( $seller ),
		);
	}
}
