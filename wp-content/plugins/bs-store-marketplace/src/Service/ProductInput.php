<?php
/**
 * Reads and checks the product form of a seller (dashboard form and API).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * Pure: the choices (open categories, tax rules, attribute values) come in $context.
 */
final class ProductInput {

	/** Highest price and quantity a seller may type. */
	private const MAX_PRICE    = 1000000000.0;
	private const MAX_QUANTITY = 1000000;

	/**
	 * Read values and errors.
	 *
	 * @param array<string,mixed> $input   Posted form or request body.
	 * @param array<string,mixed> $context categories (id => name, open to sellers), taxes (id => name), types
	 *                                     (both | standard | virtual), groups (attribute value id => its group id).
	 * @return array{values:array<string,int|float|string>,combination:array{attributes:int[],price:float,quantity:int}|null,combinations:array<int,int>,delete:int[],errors:array<string,string>}
	 */
	public static function parse( array $input, array $context ): array {
		$text   = static fn( string $key ): string => is_scalar( $input[ $key ] ?? null ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
		$html   = static fn( string $key ): string => is_string( $input[ $key ] ?? null ) ? wp_kses_post( $input[ $key ] ) : '';
		$values = array(
			'name'               => $text( 'name' ),
			'description_short'  => $html( 'description_short' ),
			'description'        => $html( 'description' ),
			'id_category'        => absint( $input['id_category'] ?? 0 ),
			'price'              => self::number( $text( 'price' ), false ) ?? -1.0,
			'id_tax_rules_group' => absint( $input['id_tax_rules_group'] ?? 0 ),
			'quantity'           => self::whole( $text( 'quantity' ) ) ?? -1,
			'active'             => in_array( $input['active'] ?? '', array( '1', 1, true, 'on' ), true ) ? 1 : 0,
			'type'               => '' === $text( 'type' ) ? 'standard' : $text( 'type' ),
		);
		$errors = self::errors( $values, $context );
		$new    = self::new_combination( $input, (array) $context['groups'], $errors );
		$qty    = array();
		foreach ( is_array( $input['combination_qty'] ?? null ) ? $input['combination_qty'] : array() as $id => $raw ) {
			$value = self::whole( is_scalar( $raw ) ? (string) $raw : '' );
			if ( null === $value ) {
				$errors['combination_qty'] = __( 'Quantities must be whole numbers of 0 or more.', 'bs-store-marketplace' );
				continue;
			}
			$qty[ absint( $id ) ] = $value;
		}
		$delete = array_values( array_filter( array_map( static fn( $id ): int => is_scalar( $id ) && ctype_digit( (string) $id ) ? (int) $id : 0, is_array( $input['combination_delete'] ?? null ) ? $input['combination_delete'] : array() ) ) );

		return array(
			'values'       => $values,
			'combination'  => $new,
			'combinations' => array_filter( $qty, static fn( int $id ): bool => $id > 0, ARRAY_FILTER_USE_KEY ),
			'delete'       => $delete,
			'errors'       => $errors,
		);
	}

	/**
	 * Errors of the main fields.
	 *
	 * @param array<string,int|float|string> $values  Read values.
	 * @param array<string,mixed>            $context Choices.
	 * @return array<string,string>
	 */
	private static function errors( array $values, array $context ): array {
		$errors = array();
		$name   = (string) $values['name'];
		if ( '' === $name || mb_strlen( $name ) > 128 || 1 !== preg_match( '/^[^<>;{}]*$/u', $name ) ) {
			$errors['name'] = __( 'Enter the product name (up to 128 characters, without < > ; { }).', 'bs-store-marketplace' );
		}
		if ( mb_strlen( wp_strip_all_tags( (string) $values['description_short'] ) ) > 800 ) {
			$errors['description_short'] = __( 'The summary may hold up to 800 characters.', 'bs-store-marketplace' );
		}
		if ( ! isset( $context['categories'][ $values['id_category'] ] ) ) {
			$errors['id_category'] = __( 'Choose a category from the list.', 'bs-store-marketplace' );
		}
		if ( $values['price'] < 0 ) {
			$errors['price'] = __( 'Enter the price as a number of 0 or more, for example 12.50.', 'bs-store-marketplace' );
		}
		if ( 0 !== $values['id_tax_rules_group'] && ! isset( $context['taxes'][ $values['id_tax_rules_group'] ] ) ) {
			$errors['id_tax_rules_group'] = __( 'Choose a tax rule from the list.', 'bs-store-marketplace' );
		}
		if ( $values['quantity'] < 0 ) {
			$errors['quantity'] = __( 'Enter the quantity as a whole number of 0 or more.', 'bs-store-marketplace' );
		}
		$types = 'both' === $context['types'] ? array( 'standard', 'virtual' ) : array( (string) $context['types'] );
		if ( ! in_array( $values['type'], $types, true ) ) {
			$errors['type'] = __( 'This kind of product cannot be sold here.', 'bs-store-marketplace' );
		}

		return $errors;
	}

	/**
	 * A new combination from one value per attribute group, or null when none was chosen.
	 *
	 * @param array<string,mixed>  $input  Posted form.
	 * @param array<int,int>       $groups Attribute value => group.
	 * @param array<string,string> $errors Errors so far (added to).
	 * @return array{attributes:int[],price:float,quantity:int}|null
	 */
	private static function new_combination( array $input, array $groups, array &$errors ): ?array {
		$chosen = array();
		foreach ( is_array( $input['combination_attributes'] ?? null ) ? $input['combination_attributes'] : array() as $group => $value ) {
			$value = absint( $value );
			if ( 0 === $value ) {
				continue;
			}
			if ( ( $groups[ $value ] ?? 0 ) !== absint( $group ) ) {
				$errors['combination_attributes'] = __( 'Choose the combination\'s values from the lists.', 'bs-store-marketplace' );
				return null;
			}
			$chosen[] = $value;
		}
		if ( array() === $chosen ) {
			return null;
		}
		$price    = self::number( is_scalar( $input['combination_price'] ?? null ) ? trim( (string) $input['combination_price'] ) : '', true );
		$quantity = self::whole( is_scalar( $input['combination_quantity'] ?? null ) ? trim( (string) $input['combination_quantity'] ) : '' );
		if ( null === $price || null === $quantity ) {
			$errors['combination_price'] = __( 'Enter the price change as a number (it may be negative) and the quantity as a whole number.', 'bs-store-marketplace' );
			return null;
		}

		return array(
			'attributes' => $chosen,
			'price'      => $price,
			'quantity'   => $quantity,
		);
	}

	/**
	 * A typed amount ('' = 0), or null when it is not a number in range.
	 *
	 * @param string $typed    Typed value.
	 * @param bool   $negative Whether a minus sign is allowed.
	 */
	private static function number( string $typed, bool $negative ): ?float {
		$typed = '' === $typed ? '0' : str_replace( ',', '.', $typed );
		if ( 1 !== preg_match( $negative ? '/^-?\d{1,10}(\.\d{1,6})?$/' : '/^\d{1,10}(\.\d{1,6})?$/', $typed ) ) {
			return null;
		}

		return abs( (float) $typed ) <= self::MAX_PRICE ? (float) $typed : null;
	}

	/**
	 * A typed whole number of 0 or more ('' = 0), or null.
	 *
	 * @param string $typed Typed value.
	 */
	private static function whole( string $typed ): ?int {
		$typed = '' === $typed ? '0' : $typed;

		return ctype_digit( $typed ) && (int) $typed <= self::MAX_QUANTITY ? (int) $typed : null;
	}
}
