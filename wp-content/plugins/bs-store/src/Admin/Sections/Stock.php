<?php
/**
 * Stock menu (thirty bees' advanced stock management): warehouses, stock management, movements, instant stock status,
 * stock coverage, supply orders and the stock settings.
 *
 * Left out of thirty bees' Stock menu: supply order templates and the PDF / CSV exports of supply orders.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\StockManagementPage;
use BlazingSun\Store\Admin\Pages\StockReportsPage;
use BlazingSun\Store\Admin\Pages\SupplyOrdersPage;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\StockMvtReason;
use BlazingSun\Store\Model\SupplyOrderState;
use BlazingSun\Store\Model\Warehouse;

/**
 * Stock section.
 */
final class Stock {

	/** Screens that need BS_ADVANCED_STOCK_MANAGEMENT; they show a notice while it is off. */
	public const ADVANCED_SLUGS = array( 'bs-store-warehouses', 'bs-store-stock-management', 'bs-store-stock-movements', 'bs-store-stock-instant', 'bs-store-stock-cover', 'bs-store-supply-orders' );

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Stock', 'bs-store' ),
			'icon'     => 'dashicons-archive',
			'position' => 90,
			'screens'  => array(
				self::warehouses(),
				new CustomScreen( self::ADVANCED_SLUGS[1], __( 'Stock Management', 'bs-store' ), StockManagementPage::class ),
				new CustomScreen( self::ADVANCED_SLUGS[2], __( 'Stock Movement', 'bs-store' ), StockReportsPage::class ),
				new CustomScreen( self::ADVANCED_SLUGS[3], __( 'Instant Stock Status', 'bs-store' ), StockReportsPage::class ),
				new CustomScreen( self::ADVANCED_SLUGS[4], __( 'Stock Coverage', 'bs-store' ), StockReportsPage::class ),
				new CustomScreen( self::ADVANCED_SLUGS[5], __( 'Supply Orders', 'bs-store' ), SupplyOrdersPage::class ),
				self::configuration(),
				self::reasons(),
				self::states(),
			),
		);
	}

	/**
	 * Warehouses.
	 */
	private static function warehouses(): CrudScreen {
		return new CrudScreen(
			self::ADVANCED_SLUGS[0],
			__( 'Warehouses', 'bs-store' ),
			Warehouse::class,
			array(
				'reference'       => __( 'Reference', 'bs-store' ),
				'name'            => __( 'Name', 'bs-store' ),
				'management_type' => __( 'Valuation method', 'bs-store' ),
				'id_currency'     => __( 'Currency', 'bs-store' ),
				'id_employee'     => __( 'Manager', 'bs-store' ),
			),
			array(
				'reference'       => array(
					'label' => __( 'Reference', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Your own short code for the warehouse, for example BG-01.', 'bs-store' ),
				),
				'name'            => array(
					'label' => __( 'Name', 'bs-store' ),
					'type'  => 'text',
				),
				'id_address'      => array(
					'label'   => __( 'Address', 'bs-store' ),
					'type'    => 'select',
					'options' => array( Address::class, 'address1' ),
					'empty'   => __( 'None', 'bs-store' ),
					'help'    => __( 'Add the address first under Customers → Addresses (leave the customer empty).', 'bs-store' ),
				),
				'id_employee'     => array(
					'label'   => __( 'Manager', 'bs-store' ),
					'type'    => 'select',
					'options' => static fn(): array => self::managers(),
					'empty'   => __( 'None', 'bs-store' ),
				),
				'carriers'        => array(
					'label'       => __( 'Carriers', 'bs-store' ),
					'type'        => 'multiselect',
					'options'     => static fn(): array => self::carriers(),
					'association' => array( 'warehouse_carrier', 'id_warehouse', 'id_carrier' ),
					'help'        => __( 'Carriers that can ship from this warehouse. None chosen: every carrier.', 'bs-store' ),
				),
				'shops'           => array(
					'label'       => __( 'Shops', 'bs-store' ),
					'type'        => 'multiselect',
					'options'     => array( Shop::class, 'name' ),
					'association' => array( 'warehouse_shop', 'id_warehouse', 'id_shop' ),
					'help'        => __( 'Shops that sell from this warehouse.', 'bs-store' ),
				),
				'management_type' => array(
					'label'   => __( 'Valuation method', 'bs-store' ),
					'type'    => 'select',
					'options' => array(
						'WA'   => __( 'Weighted average', 'bs-store' ),
						'FIFO' => __( 'First in, first out (FIFO)', 'bs-store' ),
						'LIFO' => __( 'Last in, first out (LIFO)', 'bs-store' ),
					),
					'help'    => __( 'How the stock is valued. Cannot be changed while the warehouse holds stock.', 'bs-store' ),
				),
				'id_currency'     => array(
					'label'   => __( 'Currency of valuation', 'bs-store' ),
					'type'    => 'select',
					'options' => array( Currency::class, 'name' ),
					'help'    => __( 'Purchase prices in this warehouse are kept in this currency. Cannot be changed while the warehouse holds stock.', 'bs-store' ),
				),
			)
		);
	}

	/**
	 * Stock settings.
	 */
	private static function configuration(): SettingsScreen {
		$reason = static fn( string $label, string $help ): array => array(
			'label'   => $label,
			'type'    => 'select',
			'options' => array( StockMvtReason::class, 'name' ),
			'help'    => $help,
		);

		return new SettingsScreen(
			'bs-store-stock-configuration',
			__( 'Stock Configuration', 'bs-store' ),
			array(
				'BS_STOCK_MVT_INC_REASON_DEFAULT' => $reason( __( 'Reason for adding stock by hand', 'bs-store' ), __( 'Suggested when you add stock on Stock Management.', 'bs-store' ) ),
				'BS_STOCK_MVT_DEC_REASON_DEFAULT' => $reason( __( 'Reason for removing stock by hand', 'bs-store' ), __( 'Suggested when you remove stock on Stock Management.', 'bs-store' ) ),
				'BS_STOCK_CUSTOMER_ORDER_REASON'  => $reason( __( 'Reason for stock leaving with a customer order', 'bs-store' ), '' ),
				'BS_STOCK_MVT_TRANSFER_FROM'      => $reason( __( 'Reason for stock leaving a warehouse in a transfer', 'bs-store' ), '' ),
				'BS_STOCK_MVT_TRANSFER_TO'        => $reason( __( 'Reason for stock arriving in a warehouse in a transfer', 'bs-store' ), '' ),
				'BS_STOCK_MVT_SUPPLY_ORDER'       => $reason( __( 'Reason for stock arriving with a supply order', 'bs-store' ), '' ),
				'BS_STOCK_COVER_DAYS'             => array(
					'label' => __( 'Stock coverage period (days)', 'bs-store' ),
					'type'  => 'number',
					'help'  => __( 'Stock Coverage looks at the sales of this many past days to tell how long the stock lasts.', 'bs-store' ),
				),
			)
		);
	}

	/**
	 * Stock movement reasons.
	 */
	private static function reasons(): CrudScreen {
		return new CrudScreen(
			'bs-store-stock-mvt-reasons',
			__( 'Movement Reasons', 'bs-store' ),
			StockMvtReason::class,
			array(
				'name' => __( 'Name', 'bs-store' ),
				'sign' => __( 'Direction', 'bs-store' ),
			),
			array(
				'name' => array(
					'label' => __( 'Name', 'bs-store' ),
					'type'  => 'text',
				),
				'sign' => array(
					'label'   => __( 'Direction', 'bs-store' ),
					'type'    => 'select',
					'options' => array(
						1  => __( 'Adds stock', 'bs-store' ),
						-1 => __( 'Removes stock', 'bs-store' ),
					),
				),
			)
		);
	}

	/**
	 * Supply order states.
	 */
	private static function states(): CrudScreen {
		$flag = static fn( string $label, string $help ): array => array(
			'label' => $label,
			'type'  => 'switch',
			'help'  => $help,
		);

		return new CrudScreen(
			'bs-store-supply-order-states',
			__( 'Supply Order States', 'bs-store' ),
			SupplyOrderState::class,
			array(
				'name'            => __( 'Name', 'bs-store' ),
				'editable'        => __( 'Editable', 'bs-store' ),
				'pending_receipt' => __( 'Waiting for goods', 'bs-store' ),
				'receipt_state'   => __( 'Goods received', 'bs-store' ),
				'enclosed'        => __( 'Closed', 'bs-store' ),
			),
			array(
				'name'            => array(
					'label' => __( 'Name', 'bs-store' ),
					'type'  => 'text',
				),
				'color'           => array(
					'label' => __( 'Colour', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'For example #faab00.', 'bs-store' ),
				),
				'editable'        => $flag( __( 'The order can still be changed', 'bs-store' ), '' ),
				'delivery_note'   => $flag( __( 'The order has been sent to the supplier', 'bs-store' ), '' ),
				'pending_receipt' => $flag( __( 'Goods are on the way', 'bs-store' ), __( 'Counted as stock to come in the real quantity.', 'bs-store' ) ),
				'receipt_state'   => $flag( __( 'Goods have arrived (all or some)', 'bs-store' ), '' ),
				'enclosed'        => $flag( __( 'The order is closed', 'bs-store' ), __( 'A closed order cannot move to another state.', 'bs-store' ) ),
			)
		);
	}

	/**
	 * WordPress users who may manage the store, as id => name.
	 *
	 * @return array<int,string>
	 */
	private static function managers(): array {
		$users = get_users(
			array(
				'capability' => AdminController::CAPABILITY,
				'fields'     => array( 'ID', 'display_name' ),
			)
		);
		$list  = array();
		foreach ( $users as $user ) {
			$list[ (int) $user->ID ] = (string) $user->display_name;
		}

		return $list;
	}

	/**
	 * Current carriers keyed by their reference (the id that survives edits of a carrier).
	 *
	 * @return array<int,string>
	 */
	private static function carriers(): array {
		$list = array();
		foreach ( \BlazingSun\Store\Model\Carrier::paginate( array( 'per_page' => 500 ) )['rows'] as $carrier ) {
			$reference = (int) $carrier->get( 'id_reference' );
			$list[ $reference > 0 ? $reference : $carrier->id() ] = (string) $carrier->get( 'name' );
		}

		return $list;
	}
}
