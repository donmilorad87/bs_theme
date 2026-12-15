<?php
/**
 * Payment menu: the store's payment methods, their settings and where each may be used.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\PaymentPage;
use BlazingSun\Store\Admin\SettingsScreen;

/**
 * Payment section.
 */
final class Payment {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Payment', 'bs-store' ),
			'icon'     => 'dashicons-money-alt',
			'position' => 45,
			'screens'  => array(
				new CustomScreen( 'bs-store-payment', __( 'Payment Methods', 'bs-store' ), PaymentPage::class ),
			),
		);
	}
}
