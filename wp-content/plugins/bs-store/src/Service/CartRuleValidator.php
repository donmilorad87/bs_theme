<?php
/**
 * Whether a cart rule may be used for a cart, decided from facts Service\CartRuleService gathers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure: no database, no hooks. Makes thirty bees' checks in their order and stops at the first one that fails.
 *
 * Rule: the cart_rule columns plus id_cart_rule, and its link tables as id lists: groups, countries, carriers
 * (carrier references), shops, combinable (rules it may be combined with), product_groups
 * (list of {quantity, rules: list of {type, values}}).
 * Cart: feature_active, now ('Y-m-d H:i:s'), id_customer, logged_in, uses_by_customer, group_ids, id_country
 * (delivery address, 0 for none), id_carrier_reference (0 for none), id_shop, multistore, id_currency,
 * rates (id_currency => conversion rate), products_excl / products_incl / shipping_excl / shipping_incl,
 * lines (list of {id_product, id_product_attribute, quantity, price_excl, price_incl (unit), categories, attributes,
 * id_manufacturer, id_supplier}), in_cart (rules already in the cart: {id_cart_rule, name, priority,
 * cart_rule_restriction, gift_product, gift_product_attribute}).
 */
final class CartRuleValidator {

	public const OK             = '';
	public const FEATURE_OFF    = 'feature_off';
	public const DISABLED       = 'disabled';
	public const USED_UP        = 'used_up';
	public const NOT_YET        = 'not_yet';
	public const EXPIRED        = 'expired';
	public const USER_LIMIT     = 'user_limit';
	public const GROUP          = 'group';
	public const NO_ADDRESS     = 'no_address';
	public const COUNTRY        = 'country';
	public const NO_CARRIER     = 'no_carrier';
	public const CARRIER        = 'carrier';
	public const SHOP           = 'shop';
	public const PRODUCTS       = 'products';
	public const LOG_IN         = 'log_in';
	public const CUSTOMER       = 'customer';
	public const MINIMUM        = 'minimum';
	public const IN_CART        = 'in_cart';
	public const NOT_COMBINABLE = 'not_combinable';
	public const EMPTY_CART     = 'empty_cart';
	public const NOT_FOUND      = 'not_found';

	/** Every reason a rule can be refused. */
	public const CODES = array( self::FEATURE_OFF, self::DISABLED, self::USED_UP, self::NOT_YET, self::EXPIRED, self::USER_LIMIT, self::GROUP, self::NO_ADDRESS, self::COUNTRY, self::NO_CARRIER, self::CARRIER, self::SHOP, self::PRODUCTS, self::LOG_IN, self::CUSTOMER, self::MINIMUM, self::IN_CART, self::NOT_COMBINABLE, self::EMPTY_CART, self::NOT_FOUND );

	/** Kinds of product rules. */
	public const TYPES = array( 'products', 'categories', 'attributes', 'manufacturers', 'suppliers' );

	/**
	 * Why the rule cannot be used, OK when it can.
	 *
	 * @param array<string,mixed> $rule            Rule, see the class description.
	 * @param array<string,mixed> $cart            Cart facts, see the class description.
	 * @param bool                $already_in_cart Whether the rule is in the cart already (re-checking it after a change).
	 * @param bool                $check_carrier   False while the customer has not chosen a carrier: skips the carrier,
	 *                                             the minimum amount and the rules in the cart, as thirty bees does.
	 * @return array{code:string,name:string,remove:int[]} name: the rule in the way (NOT_COMBINABLE); remove: rules in
	 *                                                     the cart this one pushes out (they cannot be combined and come after it).
	 */
	public static function check( array $rule, array $cart, bool $already_in_cart = false, bool $check_carrier = true ): array {
		$code = self::state( $rule, $cart );
		if ( self::OK === $code ) {
			$code = self::restrictions( $rule, $cart, $already_in_cart, $check_carrier );
		}
		if ( self::OK === $code && $check_carrier && ! self::reaches_minimum( $rule, $cart ) ) {
			$code = self::MINIMUM;
		}
		if ( self::OK !== $code ) {
			return array(
				'code'   => $code,
				'name'   => '',
				'remove' => array(),
			);
		}

		return self::against_cart( $rule, $cart, $already_in_cart, $check_carrier );
	}

	/**
	 * Lines a rule's product selection picks ("<id_product>-<id_product_attribute>"), in cart order. Empty for a rule
	 * without product selection; null when a group of the selection is not met.
	 *
	 * @param array<string,mixed>            $rule            Rule.
	 * @param array<int,array<string,mixed>> $lines           Cart lines.
	 * @param bool                           $already_in_cart Whether the rule's free gift is in the cart (it does not count).
	 * @return string[]|null
	 */
	public static function selected_products( array $rule, array $lines, bool $already_in_cart = false ): ?array {
		if ( empty( $rule['product_restriction'] ) ) {
			return array();
		}
		if ( $already_in_cart && (int) ( $rule['gift_product'] ?? 0 ) > 0 ) {
			$lines = self::without_gift( $lines, (int) $rule['gift_product'], (int) ( $rule['gift_product_attribute'] ?? 0 ) );
		}
		$selected = array();
		foreach ( (array) ( $rule['product_groups'] ?? array() ) as $group ) {
			$eligible = $lines;
			foreach ( (array) $group['rules'] as $product_rule ) {
				$eligible = array_values( array_filter( $eligible, static fn( array $line ): bool => self::line_matches( $line, (string) $product_rule['type'], array_map( 'intval', (array) $product_rule['values'] ) ) ) );
				if ( array() === $eligible || array_sum( array_column( $eligible, 'quantity' ) ) < max( 1, (int) $group['quantity'] ) ) {
					return null;
				}
			}
			foreach ( $eligible as $line ) {
				$selected[] = (int) $line['id_product'] . '-' . (int) $line['id_product_attribute'];
			}
		}

		return array_values( array_unique( $selected ) );
	}

	/**
	 * Message for a reason code: thirty bees' wording for the customer, a plainer one for the shop owner.
	 *
	 * @param string $code         One of CODES.
	 * @param string $other        Name of the rule in the way (NOT_COMBINABLE).
	 * @param bool   $for_customer True for the storefront, false for the back office.
	 */
	public static function message( string $code, string $other = '', bool $for_customer = true ): string {
		$messages = $for_customer ? self::customer_messages() : self::owner_messages();
		$message  = $messages[ $code ] ?? $messages[ self::NOT_FOUND ];

		return str_replace( '%s', $other, $message );
	}

	/**
	 * Switch, status, quantity left, dates, uses by this customer.
	 *
	 * @param array<string,mixed> $rule Rule.
	 * @param array<string,mixed> $cart Cart.
	 */
	private static function state( array $rule, array $cart ): string {
		$now  = (string) $cart['now'];
		$from = self::date( $rule['date_from'] ?? '' );
		$to   = self::date( $rule['date_to'] ?? '' );

		return match ( true ) {
			empty( $cart['feature_active'] )                => self::FEATURE_OFF,
			empty( $rule['active'] )                        => self::DISABLED,
			(int) $rule['quantity'] <= 0                    => self::USED_UP,
			'' !== $from && $from > $now                    => self::NOT_YET,
			'' !== $to && $to < $now                        => self::EXPIRED,
			(int) $cart['id_customer'] > 0 && (int) $cart['uses_by_customer'] + 1 > (int) $rule['quantity_per_user'] => self::USER_LIMIT,
			default                                         => self::OK,
		};
	}

	/**
	 * Group, country, carrier, shop, product selection, customer.
	 *
	 * @param array<string,mixed> $rule            Rule.
	 * @param array<string,mixed> $cart            Cart.
	 * @param bool                $already_in_cart Whether the rule is in the cart already.
	 * @param bool                $check_carrier   Whether the carrier is checked.
	 */
	private static function restrictions( array $rule, array $cart, bool $already_in_cart, bool $check_carrier ): string {
		$listed = static fn( string $key, int $id ): bool => in_array( $id, array_map( 'intval', (array) ( $rule[ $key ] ?? array() ) ), true );
		$groups = array_intersect( array_map( 'intval', (array) ( $rule['groups'] ?? array() ) ), array_map( 'intval', (array) $cart['group_ids'] ) );
		$owner  = (int) $rule['id_customer'];

		return match ( true ) {
			! empty( $rule['group_restriction'] ) && array() === $groups                                                  => self::GROUP,
			! empty( $rule['country_restriction'] ) && 0 === (int) $cart['id_country']                                     => self::NO_ADDRESS,
			! empty( $rule['country_restriction'] ) && ! $listed( 'countries', (int) $cart['id_country'] )                 => self::COUNTRY,
			$check_carrier && ! empty( $rule['carrier_restriction'] ) && 0 === (int) $cart['id_carrier_reference']        => self::NO_CARRIER,
			$check_carrier && ! empty( $rule['carrier_restriction'] ) && ! $listed( 'carriers', (int) $cart['id_carrier_reference'] ) => self::CARRIER,
			! empty( $rule['shop_restriction'] ) && ! empty( $cart['multistore'] ) && ! $listed( 'shops', (int) $cart['id_shop'] ) => self::SHOP,
			! empty( $rule['product_restriction'] ) && array() === (array) $cart['lines']                                  => self::EMPTY_CART,
			! is_array( self::selected_products( $rule, (array) $cart['lines'], $already_in_cart ) )                       => self::PRODUCTS,
			$owner > 0 && $owner !== (int) $cart['id_customer'] && empty( $cart['logged_in'] )                             => self::LOG_IN,
			$owner > 0 && $owner !== (int) $cart['id_customer']                                                            => self::CUSTOMER,
			default                                                                                                        => self::OK,
		};
	}

	/**
	 * Whether the cart reaches the rule's minimum amount (converted to the cart's currency).
	 *
	 * @param array<string,mixed> $rule Rule.
	 * @param array<string,mixed> $cart Cart.
	 */
	private static function reaches_minimum( array $rule, array $cart ): bool {
		$minimum = (float) $rule['minimum_amount'];
		if ( $minimum <= 0.0 ) {
			return true;
		}
		$rates   = (array) $cart['rates'];
		$minimum = Money::convert( $minimum, (float) ( $rates[ (int) $rule['minimum_amount_currency'] ] ?? 1.0 ), (float) ( $rates[ (int) $cart['id_currency'] ] ?? 1.0 ) );
		$tax     = empty( $rule['minimum_amount_tax'] ) ? 'excl' : 'incl';
		$total   = (float) $cart[ 'products_' . $tax ] + ( empty( $rule['minimum_amount_shipping'] ) ? 0.0 : (float) $cart[ 'shipping_' . $tax ] );
		$lines   = (array) $cart['lines'];
		if ( ! empty( $rule['product_restriction'] ) && ! empty( $rule['minimum_amount_product_restriction'] ) ) {
			// Only the selected products count, without shipping (thirty bees, which uses the price without tax in both
			// cases: here the price with tax counts when the minimum includes tax).
			$keys  = self::selected_products( $rule, $lines ) ?? array();
			$total = 0.0;
			foreach ( $lines as $line ) {
				$total += in_array( (int) $line['id_product'] . '-' . (int) $line['id_product_attribute'], $keys, true ) ? (float) ( $line[ 'price_' . $tax ] ?? 0 ) * (int) $line['quantity'] : 0.0;
			}
		}
		// A free gift in the cart does not count towards the minimum: one unit for each gift rule in the cart.
		foreach ( (array) $cart['in_cart'] as $other ) {
			$gift = (int) ( $other['gift_product'] ?? 0 ) . '-' . (int) ( $other['gift_product_attribute'] ?? 0 );
			foreach ( (int) ( $other['gift_product'] ?? 0 ) > 0 ? $lines : array() as $line ) {
				if ( (int) $line['id_product'] . '-' . (int) $line['id_product_attribute'] === $gift ) {
					$total -= (float) ( $line[ 'price_' . $tax ] ?? 0 );
				}
			}
		}

		// Float noise must not refuse a cart that is exactly at the minimum.
		return round( $total - $minimum, 6 ) >= 0.0;
	}

	/**
	 * The last checks, against the rules already in the cart: already there, not combinable, only gifts in the cart.
	 *
	 * @param array<string,mixed> $rule            Rule.
	 * @param array<string,mixed> $cart            Cart.
	 * @param bool                $already_in_cart Whether the rule is in the cart already.
	 * @param bool                $check_carrier   Whether the rules in the cart are checked.
	 * @return array{code:string,name:string,remove:int[]}
	 */
	private static function against_cart( array $rule, array $cart, bool $already_in_cart, bool $check_carrier ): array {
		$id       = (int) $rule['id_cart_rule'];
		$products = (int) array_sum( array_column( (array) $cart['lines'], 'quantity' ) );
		$result   = array(
			'code'   => self::OK,
			'name'   => '',
			'remove' => array(),
		);
		foreach ( $check_carrier ? (array) $cart['in_cart'] : array() as $other ) {
			$other_id = (int) $other['id_cart_rule'];
			if ( $other_id === $id && ! $already_in_cart ) {
				return array( 'code' => self::IN_CART ) + $result;
			}
			$products -= (int) ( $other['gift_product'] ?? 0 ) > 0 ? 1 : 0;
			if ( $other_id === $id || empty( $rule['cart_rule_restriction'] ) || empty( $other['cart_rule_restriction'] ) || in_array( $other_id, array_map( 'intval', (array) $rule['combinable'] ), true ) ) {
				continue;
			}
			if ( (int) $other['priority'] <= (int) $rule['priority'] ) {
				return array(
					'code' => self::NOT_COMBINABLE,
					'name' => (string) $other['name'],
				) + $result;
			}
			$result['remove'][] = $other_id;
		}

		return $products > 0 ? $result : array( 'code' => self::EMPTY_CART ) + $result;
	}

	/**
	 * Whether a cart line matches a product rule.
	 *
	 * @param array<string,mixed> $line   Line.
	 * @param string              $type   One of TYPES.
	 * @param int[]               $values Ids of the rule.
	 */
	private static function line_matches( array $line, string $type, array $values ): bool {
		return match ( $type ) {
			'products'      => in_array( (int) $line['id_product'], $values, true ),
			'categories'    => array() !== array_intersect( array_map( 'intval', (array) $line['categories'] ), $values ),
			'attributes'    => (int) $line['id_product_attribute'] > 0 && array() !== array_intersect( array_map( 'intval', (array) $line['attributes'] ), $values ),
			'manufacturers' => in_array( (int) $line['id_manufacturer'], $values, true ),
			'suppliers'     => in_array( (int) $line['id_supplier'], $values, true ),
			default         => false,
		};
	}

	/**
	 * Lines with one unit of the free gift taken away.
	 *
	 * @param array<int,array<string,mixed>> $lines        Lines.
	 * @param int                            $id_product   Gift product.
	 * @param int                            $id_attribute Gift combination, 0 for any.
	 * @return array<int,array<string,mixed>>
	 */
	private static function without_gift( array $lines, int $id_product, int $id_attribute ): array {
		foreach ( $lines as $index => $line ) {
			if ( (int) $line['id_product'] === $id_product && ( 0 === $id_attribute || (int) $line['id_product_attribute'] === $id_attribute ) ) {
				$lines[ $index ]['quantity'] = (int) $line['quantity'] - 1;
				break;
			}
		}

		return array_values( array_filter( $lines, static fn( array $line ): bool => (int) $line['quantity'] > 0 ) );
	}

	/**
	 * A date column, '' when it is not set.
	 *
	 * @param mixed $value Column value.
	 */
	private static function date( $value ): string {
		$value = is_string( $value ) ? $value : '';

		return '' === $value || str_starts_with( $value, '0000' ) ? '' : $value;
	}

	/**
	 * Messages for the customer (thirty bees' wording).
	 *
	 * @return array<string,string>
	 */
	private static function customer_messages(): array {
		return array(
			self::FEATURE_OFF    => __( 'Vouchers cannot be used at the moment.', 'bs-store' ),
			self::DISABLED       => __( 'This voucher is disabled.', 'bs-store' ),
			self::USED_UP        => __( 'This voucher has already been used.', 'bs-store' ),
			self::NOT_YET        => __( 'This voucher is not valid yet.', 'bs-store' ),
			self::EXPIRED        => __( 'This voucher has expired.', 'bs-store' ),
			self::USER_LIMIT     => __( 'You cannot use this voucher anymore (usage limit reached).', 'bs-store' ),
			self::GROUP          => __( 'You cannot use this voucher.', 'bs-store' ),
			self::NO_ADDRESS     => __( 'You must choose a delivery address before applying this voucher to your order.', 'bs-store' ),
			self::COUNTRY        => __( 'You cannot use this voucher in your country of delivery.', 'bs-store' ),
			self::NO_CARRIER     => __( 'You must choose a carrier before applying this voucher to your order.', 'bs-store' ),
			self::CARRIER        => __( 'You cannot use this voucher with this carrier.', 'bs-store' ),
			self::SHOP           => __( 'You cannot use this voucher.', 'bs-store' ),
			self::PRODUCTS       => __( 'You cannot use this voucher with these products.', 'bs-store' ),
			self::LOG_IN         => __( 'You cannot use this voucher. Please log in first.', 'bs-store' ),
			self::CUSTOMER       => __( 'You cannot use this voucher.', 'bs-store' ),
			self::MINIMUM        => __( 'You have not reached the minimum amount required to use this voucher.', 'bs-store' ),
			self::IN_CART        => __( 'This voucher is already in your cart.', 'bs-store' ),
			/* translators: %s: name of the voucher already in the cart. */
			self::NOT_COMBINABLE => __( 'This voucher cannot be combined with a voucher already in your cart: %s', 'bs-store' ),
			self::EMPTY_CART     => __( 'Your cart is empty.', 'bs-store' ),
			self::NOT_FOUND      => __( 'This voucher does not exist.', 'bs-store' ),
		);
	}

	/**
	 * Messages for the shop owner.
	 *
	 * @return array<string,string>
	 */
	private static function owner_messages(): array {
		return array(
			self::FEATURE_OFF    => __( 'Cart rules are switched off for the store.', 'bs-store' ),
			self::DISABLED       => __( 'The cart rule is switched off.', 'bs-store' ),
			self::USED_UP        => __( 'Nothing is left of the total available.', 'bs-store' ),
			self::NOT_YET        => __( 'The rule\'s start date has not come yet.', 'bs-store' ),
			self::EXPIRED        => __( 'The rule\'s end date has passed.', 'bs-store' ),
			self::USER_LIMIT     => __( 'The customer has used the rule as often as allowed per customer.', 'bs-store' ),
			self::GROUP          => __( 'The customer is not in one of the rule\'s customer groups.', 'bs-store' ),
			self::NO_ADDRESS     => __( 'The rule is limited to some countries and the cart has no delivery address yet.', 'bs-store' ),
			self::COUNTRY        => __( 'The delivery country is not one of the rule\'s countries.', 'bs-store' ),
			self::NO_CARRIER     => __( 'The rule is limited to some carriers and the cart has no carrier yet.', 'bs-store' ),
			self::CARRIER        => __( 'The chosen carrier is not one of the rule\'s carriers.', 'bs-store' ),
			self::SHOP           => __( 'The rule is not available in this shop.', 'bs-store' ),
			self::PRODUCTS       => __( 'The cart does not hold enough of the products the rule asks for.', 'bs-store' ),
			self::LOG_IN         => __( 'The rule is for one customer only, and the visitor is not logged in.', 'bs-store' ),
			self::CUSTOMER       => __( 'The rule is for another customer.', 'bs-store' ),
			self::MINIMUM        => __( 'The cart total is below the rule\'s minimum amount.', 'bs-store' ),
			self::IN_CART        => __( 'The rule is already in the cart.', 'bs-store' ),
			/* translators: %s: name of the cart rule already in the cart. */
			self::NOT_COMBINABLE => __( 'The rule cannot be combined with "%s", which is already in the cart and comes first.', 'bs-store' ),
			self::EMPTY_CART     => __( 'The cart is empty.', 'bs-store' ),
			self::NOT_FOUND      => __( 'No active cart rule has this code.', 'bs-store' ),
		);
	}
}
