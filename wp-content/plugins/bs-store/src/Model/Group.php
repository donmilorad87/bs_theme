<?php
/**
 * Model of the bs_store_group table (customer groups).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

use BlazingSun\Store\Service\Configuration;

/**
 * Customer group: a discount for its members and how prices are shown to them.
 */
final class Group extends ObjectModel {

	/** Prices are shown with tax. */
	public const PRICE_TAX_INCL = 0;

	/** Prices are shown without tax. */
	public const PRICE_TAX_EXCL = 1;

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'group',
			'primary' => 'id_group',
			'fields'  => array(
				'name'                 => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 32,
					'validate' => 'generic_name',
				),
				'reduction'            => array(
					'type'     => self::TYPE_FLOAT,
					'validate' => 'unsigned',
				),
				'price_display_method' => array( 'type' => self::TYPE_INT ),
				'show_prices'          => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'date_add'             => array( 'type' => self::TYPE_DATE ),
				'date_upd'             => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Checks every column; the discount is a percentage, so at most 100.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( (float) $this->get( 'reduction' ) > 100 ) {
			$errors['reduction'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Deletes the group with its customer links and category discounts. The visitor, guest and customer groups cannot be deleted.
	 */
	public function delete(): bool {
		global $wpdb;
		$config = new Configuration( $wpdb );
		foreach ( array( 'BS_UNIDENTIFIED_GROUP', 'BS_GUEST_GROUP', 'BS_CUSTOMER_GROUP' ) as $setting ) {
			if ( (int) $config->get( $setting, '0' ) === $this->id() ) {
				return false;
			}
		}
		if ( ! parent::delete() ) {
			return false;
		}
		foreach ( array( 'customer_group', 'group_reduction' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->delete( $wpdb->prefix . 'bs_store_' . $table, array( 'id_group' => $this->id() ), array( '%d' ) );
		}

		return true;
	}
}
