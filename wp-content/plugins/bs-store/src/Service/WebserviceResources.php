<?php
/**
 * Which models the webservice serves, under which resource name.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\ShopGroup;
use BlazingSun\Store\Model\ShopUrl;
use BlazingSun\Store\Model\SpecificPrice;
use BlazingSun\Store\Model\SpecificPriceRule;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Model\Tax;
use BlazingSun\Store\Model\TaxRule;
use BlazingSun\Store\Model\TaxRulesGroup;
use BlazingSun\Store\Model\Zone;

/**
 * A table that is not in MAP is never reachable through the API. To publish a model add one line: 'resource' => Model::class.
 * Never add a model holding secrets (webservice keys, configuration).
 */
final class WebserviceResources {

	private const MAP = array(
		'zones'                          => Zone::class,
		'countries'                      => Country::class,
		'states'                         => State::class,
		'currencies'                     => Currency::class,
		'taxes'                          => Tax::class,
		'tax_rule_groups'                => TaxRulesGroup::class,
		'tax_rules'                      => TaxRule::class,
		'shop_groups'                    => ShopGroup::class,
		'shops'                          => Shop::class,
		'shop_urls'                      => ShopUrl::class,
		'specific_prices'                => SpecificPrice::class,
		'specific_price_rules'           => SpecificPriceRule::class,
		'stock_availables'               => \BlazingSun\Store\Model\StockAvailable::class,
		'products'                       => \BlazingSun\Store\Model\Product::class,
		'combinations'                   => \BlazingSun\Store\Model\Combination::class,
		'images'                         => \BlazingSun\Store\Model\Image::class,
		'carts'                          => \BlazingSun\Store\Model\Cart::class,
		'cart_rules'                     => \BlazingSun\Store\Model\CartRule::class,
		'customizations'                 => \BlazingSun\Store\Model\Customization::class,
		'warehouses'                     => \BlazingSun\Store\Model\Warehouse::class,
		'warehouse_product_locations'    => \BlazingSun\Store\Model\WarehouseProductLocation::class,
		'stocks'                         => \BlazingSun\Store\Model\Stock::class,
		'stock_movements'                => \BlazingSun\Store\Model\StockMvt::class,
		'stock_movement_reasons'         => \BlazingSun\Store\Model\StockMvtReason::class,
		'supply_orders'                  => \BlazingSun\Store\Model\SupplyOrder::class,
		'supply_order_details'           => \BlazingSun\Store\Model\SupplyOrderDetail::class,
		'supply_order_states'            => \BlazingSun\Store\Model\SupplyOrderState::class,
		'supply_order_histories'         => \BlazingSun\Store\Model\SupplyOrderHistory::class,
		'supply_order_receipt_histories' => \BlazingSun\Store\Model\SupplyOrderReceiptHistory::class,
		'orders'                         => \BlazingSun\Store\Model\Order::class,
		'order_details'                  => \BlazingSun\Store\Model\OrderDetail::class,
		'order_histories'                => \BlazingSun\Store\Model\OrderHistory::class,
		'order_carriers'                 => \BlazingSun\Store\Model\OrderCarrier::class,
		'order_payments'                 => \BlazingSun\Store\Model\OrderPayment::class,
		'order_invoices'                 => \BlazingSun\Store\Model\OrderInvoice::class,
		'order_cart_rules'               => \BlazingSun\Store\Model\OrderCartRule::class,
		'order_slip'                     => \BlazingSun\Store\Model\OrderSlip::class,
		'order_returns'                  => \BlazingSun\Store\Model\OrderReturn::class,
		'messages'                       => \BlazingSun\Store\Model\Message::class,
		'aliases'                        => \BlazingSun\Store\Model\Alias::class,
	);

	/**
	 * Model class of a resource, null for anything not published.
	 *
	 * @param string $resource_name Resource name.
	 * @return class-string<ObjectModel>|null
	 */
	public static function model( string $resource_name ): ?string {
		return self::MAP[ $resource_name ] ?? null;
	}

	/**
	 * Every resource name, in map order.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		return array_keys( self::MAP );
	}
}
