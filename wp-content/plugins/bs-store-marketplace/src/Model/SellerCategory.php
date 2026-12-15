<?php
/**
 * Model of the bs_store_mp_category table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Model;

use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * A store category sellers may use, with its own commission.
 */
final class SellerCategory extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'mp_category',
			'primary' => 'id_mp_category',
			'fields'  => array(
				'id_category' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'open'        => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'commission'  => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
			),
		);
	}

	/**
	 * Column checks plus a commission that is empty or a percentage.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( '' !== $this->get( 'commission' ) && null === SellerRules::rate( (string) $this->get( 'commission' ) ) ) {
			$errors['commission'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Every row: id_category => [open, commission].
	 *
	 * @return array<int,array{open:bool,commission:string}>
	 */
	public static function all(): array {
		$out = array();
		foreach ( self::paginate( array( 'per_page' => 5000 ) )['rows'] as $row ) {
			$out[ (int) $row->get( 'id_category' ) ] = array(
				'open'       => 1 === (int) $row->get( 'open' ),
				'commission' => (string) $row->get( 'commission' ),
			);
		}

		return $out;
	}
}
