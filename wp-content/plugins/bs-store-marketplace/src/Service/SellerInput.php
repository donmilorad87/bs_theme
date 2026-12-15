<?php
/**
 * Reads and checks the shop profile a seller types (apply form, profile form, API).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * Pure: no database. Whether the address is free is checked by SellerService.
 */
final class SellerInput {

	/** Text fields => [longest, label]. */
	private const LIMITS = array(
		'phone'    => 32,
		'address'  => 255,
		'city'     => 64,
		'postcode' => 12,
	);

	/**
	 * Values ready for the Seller model, and the errors by field.
	 *
	 * @param array<string,mixed> $input     Posted form or request body.
	 * @param array<int,string>   $countries Countries a seller may choose (id => name).
	 * @return array{values:array<string,int|string>,errors:array<string,string>}
	 */
	public static function profile( array $input, array $countries ): array {
		$text   = static fn( string $key ): string => is_scalar( $input[ $key ] ?? null ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
		$values = array(
			'shop_name'      => $text( 'shop_name' ),
			'description'    => is_string( $input['description'] ?? null ) ? wp_kses_post( $input['description'] ) : '',
			'email'          => $text( 'email' ),
			'id_country'     => absint( $input['id_country'] ?? 0 ),
			'payout_method'  => $text( 'payout_method' ),
			'payout_details' => is_scalar( $input['payout_details'] ?? null ) ? trim( sanitize_textarea_field( (string) $input['payout_details'] ) ) : '',
		);
		foreach ( array_keys( self::LIMITS ) as $field ) {
			$values[ $field ] = $text( $field );
		}
		$typed          = strtolower( $text( 'slug' ) );
		$values['slug'] = '' !== $typed ? $typed : SellerRules::slug( $values['shop_name'] );

		return array(
			'values' => $values,
			'errors' => self::errors( $values, $countries ),
		);
	}

	/**
	 * Errors of the read values.
	 *
	 * @param array<string,int|string> $values    Values.
	 * @param array<int,string>        $countries Allowed countries.
	 * @return array<string,string>
	 */
	private static function errors( array $values, array $countries ): array {
		$errors = array();
		$name   = (string) $values['shop_name'];
		if ( '' === $name || mb_strlen( $name ) > 128 || 1 !== preg_match( '/^[^<>;{}]*$/u', $name ) ) {
			$errors['shop_name'] = __( 'Enter the shop name (up to 128 characters, without < > ; { }).', 'bs-store-marketplace' );
		}
		if ( ! SellerRules::slug_allowed( (string) $values['slug'] ) ) {
			$errors['slug'] = __( 'Choose a shop address of 3 to 64 lower-case latin letters, digits and dashes, for example my-shop.', 'bs-store-marketplace' );
		}
		if ( false === is_email( (string) $values['email'] ) ) {
			$errors['email'] = __( 'Enter a valid contact email address.', 'bs-store-marketplace' );
		}
		foreach ( self::LIMITS as $field => $limit ) {
			if ( mb_strlen( (string) $values[ $field ] ) > $limit ) {
				/* translators: %d: largest number of characters. */
				$errors[ $field ] = sprintf( __( 'Use at most %d characters.', 'bs-store-marketplace' ), $limit );
			}
		}
		if ( 0 !== $values['id_country'] && ! isset( $countries[ (int) $values['id_country'] ] ) ) {
			$errors['id_country'] = __( 'Choose a country from the list.', 'bs-store-marketplace' );
		}
		if ( ! in_array( $values['payout_method'], array( SellerRules::PAYOUT_BANK, SellerRules::PAYOUT_PAYPAL ), true ) ) {
			$errors['payout_method'] = __( 'Choose how you want to be paid.', 'bs-store-marketplace' );
		} elseif ( SellerRules::PAYOUT_PAYPAL === $values['payout_method'] && false === is_email( (string) $values['payout_details'] ) ) {
			$errors['payout_details'] = __( 'Enter the email address of your PayPal account.', 'bs-store-marketplace' );
		}
		if ( mb_strlen( (string) $values['payout_details'] ) > 1000 ) {
			$errors['payout_details'] = __( 'Use at most 1000 characters.', 'bs-store-marketplace' );
		}

		return $errors;
	}
}
