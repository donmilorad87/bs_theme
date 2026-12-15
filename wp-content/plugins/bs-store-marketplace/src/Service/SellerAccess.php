<?php
/**
 * The ownership checks every seller page and API route goes through.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerOrder;
use BlazingSun\StoreMarketplace\Model\SellerProduct;

/**
 * A seller reaches a product or an order only through these methods; anything else answers "not found".
 */
final class SellerAccess {

	/**
	 * The seller's own ownership row of a store product, or null (another seller's, the shop's own, or missing).
	 *
	 * @param Seller $seller     Seller asking.
	 * @param int    $id_product Store product.
	 */
	public static function product( Seller $seller, int $id_product ): ?SellerProduct {
		$row = $id_product > 0 ? SellerProduct::for_product( $id_product ) : null;

		return null !== $row && SellerRules::owns( (int) $row->get( 'id_seller' ), $seller->id() ) ? $row : null;
	}

	/**
	 * The seller's own part of a store order, or null.
	 *
	 * @param Seller $seller   Seller asking.
	 * @param int    $id_order Store order.
	 */
	public static function order( Seller $seller, int $id_order ): ?SellerOrder {
		$row = $id_order > 0 ? SellerOrder::of( $id_order, $seller->id() ) : null;

		return null !== $row && SellerRules::owns( (int) $row->get( 'id_seller' ), $seller->id() ) ? $row : null;
	}

	/**
	 * Whether a seller may add and change products and ship orders (active only; pending, suspended and rejected
	 * sellers can read their dashboard and profile).
	 *
	 * @param Seller|null $seller Seller.
	 */
	public static function may_sell( ?Seller $seller ): bool {
		return null !== $seller && $seller->is_active();
	}
}
