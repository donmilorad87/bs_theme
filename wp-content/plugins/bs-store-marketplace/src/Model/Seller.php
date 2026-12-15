<?php
/**
 * Model of the bs_store_mp_seller table.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Model;

use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * A seller: a store customer with a shop on the site.
 */
final class Seller extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$text = static fn( int $size, bool $required = false, string $validate = '' ): array => array(
			'type'     => self::TYPE_STRING,
			'size'     => $size,
			'required' => $required,
		) + ( '' === $validate ? array() : array( 'validate' => $validate ) );

		return array(
			'table'   => 'mp_seller',
			'primary' => 'id_seller',
			'fields'  => array(
				'id_customer'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_user'        => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'shop_name'      => $text( 128, true, 'catalog_name' ),
				'slug'           => $text( 128, true, 'link_rewrite' ),
				'description'    => array( 'type' => self::TYPE_HTML ),
				'id_logo'        => array( 'type' => self::TYPE_INT ),
				'id_banner'      => array( 'type' => self::TYPE_INT ),
				'email'          => $text( 255, true, 'email' ),
				'phone'          => $text( 32 ),
				'address'        => $text( 255 ),
				'city'           => $text( 64 ),
				'postcode'       => $text( 12 ),
				'id_country'     => array( 'type' => self::TYPE_INT ),
				'payout_method'  => array(
					'type'    => self::TYPE_STRING,
					'size'    => 16,
					'default' => SellerRules::PAYOUT_BANK,
				),
				'payout_details' => $text( 1000 ),
				'status'         => array(
					'type'    => self::TYPE_STRING,
					'size'    => 16,
					'default' => SellerRules::PENDING,
				),
				'status_reason'  => $text( 1000 ),
				'commission'     => $text( 12 ),
				'date_add'       => array( 'type' => self::TYPE_DATE ),
				'date_upd'       => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Column checks plus: a known status and payout method, a commission that is empty or a percentage.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! in_array( $this->get( 'status' ), SellerRules::STATUSES, true ) ) {
			$errors['status'] = 'invalid';
		}
		if ( ! in_array( $this->get( 'payout_method' ), array( SellerRules::PAYOUT_BANK, SellerRules::PAYOUT_PAYPAL ), true ) ) {
			$errors['payout_method'] = 'invalid';
		}
		if ( null === SellerRules::rate( (string) $this->get( 'commission' ) ) && '' !== $this->get( 'commission' ) ) {
			$errors['commission'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Whether the seller may sell now.
	 */
	public function is_active(): bool {
		return SellerRules::ACTIVE === $this->get( 'status' );
	}

	/**
	 * The seller of a WordPress user, or null.
	 *
	 * @param int $user_id WordPress user.
	 */
	public static function for_user( int $user_id ): ?self {
		return $user_id > 0 ? self::first( array( 'id_user' => $user_id ) ) : null;
	}

	/**
	 * The seller with this address name, or null.
	 *
	 * @param string $slug Address name.
	 */
	public static function by_slug( string $slug ): ?self {
		return '' !== $slug ? self::first( array( 'slug' => $slug ) ) : null;
	}

	/**
	 * First row matching the columns.
	 *
	 * @param array<string,int|string> $where Column => value.
	 */
	private static function first( array $where ): ?self {
		return self::paginate(
			array(
				'where'    => $where,
				'per_page' => 1,
			)
		)['rows'][0] ?? null;
	}

	/**
	 * Id => shop name of every seller, for select boxes.
	 *
	 * @return array<int,string>
	 */
	public static function names(): array {
		return self::options( 'shop_name' );
	}
}
