<?php
/**
 * Model of the bs_store_customer table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

use BlazingSun\Store\Service\CustomerService;

/**
 * Store data of a WordPress user. WordPress owns the login (password, sessions); id_user links the two.
 */
final class Customer extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$name = array(
			'type'     => self::TYPE_STRING,
			'required' => true,
			'size'     => 32,
			'validate' => 'generic_name',
		);

		return array(
			'table'   => 'customer',
			'primary' => 'id_customer',
			'fields'  => array(
				// Filled in by save() for a customer typed into the form.
				'id_user'                  => array( 'type' => self::TYPE_INT ),
				'id_shop_group'            => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_shop'                  => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_gender'                => array( 'type' => self::TYPE_INT ),
				'id_default_group'         => array(
					'type'    => self::TYPE_INT,
					'default' => 3,
				),
				'id_risk'                  => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'company'                  => array(
					'type'     => self::TYPE_STRING,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'siret'                    => array(
					'type' => self::TYPE_STRING,
					'size' => 14,
				),
				'ape'                      => array(
					'type' => self::TYPE_STRING,
					'size' => 5,
				),
				'firstname'                => $name,
				// Optional: many WordPress users have no last name.
				'lastname'                 => array( 'required' => false ) + $name,
				'email'                    => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'email',
				),
				'birthday'                 => array( 'type' => self::TYPE_DATE ),
				'newsletter'               => array( 'type' => self::TYPE_BOOL ),
				'newsletter_date_add'      => array( 'type' => self::TYPE_DATE ),
				'optin'                    => array( 'type' => self::TYPE_BOOL ),
				'website'                  => array(
					'type' => self::TYPE_STRING,
					'size' => 128,
				),
				'outstanding_allow_amount' => array(
					'type'     => self::TYPE_FLOAT,
					'validate' => 'unsigned',
				),
				'show_public_prices'       => array( 'type' => self::TYPE_BOOL ),
				'max_payment_days'         => array(
					'type'    => self::TYPE_INT,
					'default' => 60,
				),
				'note'                     => array( 'type' => self::TYPE_HTML ),
				'active'                   => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'is_guest'                 => array( 'type' => self::TYPE_BOOL ),
				'deleted'                  => array( 'type' => self::TYPE_BOOL ),
				'date_add'                 => array( 'type' => self::TYPE_DATE ),
				'date_upd'                 => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Customer linked to a WordPress user, deleted ones included.
	 *
	 * @param int $user_id WordPress user id.
	 */
	public static function find_by_user( int $user_id ): ?self {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must see the row written in this request.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i = %d', 'id_customer', self::table(), 'id_user', $user_id ) );

		return $id > 0 ? self::find( $id ) : null;
	}

	/**
	 * Checks every column; an email that belongs to another WordPress user or customer is refused.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		if ( ! isset( $errors['email'] ) && CustomerService::CONFLICT === CustomerService::pending_user_action( $this ) ) {
			$errors['email'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Saves the customer after giving it its WordPress user (linked, created, or updated with a changed name or email).
	 */
	public function save(): bool {
		if ( array() !== $this->validate() || ! CustomerService::apply_to_user( $this ) ) {
			return false;
		}
		if ( 1 === $this->get( 'newsletter' ) && (int) $this->get( 'newsletter_date_add' ) < 1 ) {
			$this->set( 'newsletter_date_add', current_time( 'mysql' ) );
		}

		return parent::save();
	}
}
