<?php
/**
 * An exchange as the two sides (dashboard, API, emails) and the shop's admin see it.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\Balance;
use BlazingSun\StoreMarketplace\Service\SellerCatalog;

/**
 * The other side's delivery address is shown only once the exchange is agreed (both addresses given, difference paid).
 */
final class ExchangeView {

	/**
	 * Address of the exchange page in the seller dashboard.
	 *
	 * @param int $id Exchange.
	 */
	public static function url( int $id ): string {
		return add_query_arg( 'id', $id, bs_store_links()->page( 'seller/exchange' ) );
	}

	/**
	 * Labels of the states.
	 *
	 * @return array<string,string>
	 */
	public static function states(): array {
		return array(
			ExchangeRules::PROPOSED  => __( 'Offer sent', 'bs-store-marketplace' ),
			ExchangeRules::COUNTERED => __( 'Counter-offer', 'bs-store-marketplace' ),
			ExchangeRules::ACCEPTED  => __( 'Accepted: addresses and payment', 'bs-store-marketplace' ),
			ExchangeRules::AGREED    => __( 'Agreed: items on their way', 'bs-store-marketplace' ),
			ExchangeRules::COMPLETED => __( 'Completed', 'bs-store-marketplace' ),
			ExchangeRules::REJECTED  => __( 'Refused', 'bs-store-marketplace' ),
			ExchangeRules::WITHDRAWN => __( 'Withdrawn', 'bs-store-marketplace' ),
			ExchangeRules::EXPIRED   => __( 'Expired', 'bs-store-marketplace' ),
			ExchangeRules::CANCELLED => __( 'Cancelled', 'bs-store-marketplace' ),
		);
	}

	/**
	 * Labels of the history steps.
	 *
	 * @return array<string,string>
	 */
	public static function steps(): array {
		return array(
			'propose'  => __( 'Offer', 'bs-store-marketplace' ),
			'counter'  => __( 'Counter-offer', 'bs-store-marketplace' ),
			'accept'   => __( 'Accepted', 'bs-store-marketplace' ),
			'reject'   => __( 'Refused', 'bs-store-marketplace' ),
			'withdraw' => __( 'Withdrawn', 'bs-store-marketplace' ),
			'address'  => __( 'Delivery address given', 'bs-store-marketplace' ),
			'paid'     => __( 'Difference paid', 'bs-store-marketplace' ),
			'agree'    => __( 'Agreed', 'bs-store-marketplace' ),
			'ship'     => __( 'Item sent', 'bs-store-marketplace' ),
			'receive'  => __( 'Item received', 'bs-store-marketplace' ),
			'complete' => __( 'Completed', 'bs-store-marketplace' ),
			'expire'   => __( 'Expired', 'bs-store-marketplace' ),
			'cancel'   => __( 'Cancelled', 'bs-store-marketplace' ),
		);
	}

	/**
	 * The difference as a side reads it: "You pay 800,00 RSD", "You receive …", "No payment".
	 *
	 * @param Exchange $exchange Exchange.
	 * @param string   $side     Side reading.
	 * @param string   $payer    Payer to describe (default: the current offer's).
	 * @param float    $amount   Amount to describe (default: the current offer's).
	 */
	public static function offer_text( Exchange $exchange, string $side, ?string $payer = null, ?float $amount = null ): string {
		$payer  ??= (string) $exchange->get( 'payer' );
		$amount ??= (float) $exchange->get( 'amount' );
		$money    = ExchangeCatalog::money( $amount, (int) $exchange->get( 'id_currency' ) );

		return match ( ExchangeRules::needs_payment( $payer, $amount ) ? ExchangeRules::payer_for( $payer, $side ) : 'none' ) {
			/* translators: %s: amount with currency. */
			'me'    => sprintf( __( 'You pay %s', 'bs-store-marketplace' ), $money ),
			/* translators: %s: amount with currency. */
			'them'  => sprintf( __( 'You receive %s', 'bs-store-marketplace' ), $money ),
			default => __( 'No payment: an even swap', 'bs-store-marketplace' ),
		};
	}

	/**
	 * Short form for the lists.
	 *
	 * @param Exchange     $exchange Exchange.
	 * @param string       $side     Side reading.
	 * @param PriceService $prices   Prices.
	 * @return array<string,mixed>
	 */
	public static function summary( Exchange $exchange, string $side, PriceService $prices ): array {
		$other = ExchangeRules::other( $side );
		$shop  = Seller::find( (int) $exchange->of( 'id_seller', $other ) );

		return array(
			'id'               => $exchange->id(),
			'state'            => (string) $exchange->get( 'state' ),
			'state_label'      => self::states()[ (string) $exchange->get( 'state' ) ] ?? '',
			'side'             => $side,
			'list'             => ExchangeRules::list_of( (string) $exchange->get( 'state' ), $side, (string) $exchange->get( 'last_by' ) ),
			'mine'             => ExchangeCatalog::item( $prices, (int) $exchange->of( 'id_product', $side ), (int) $exchange->of( 'id_product_attribute', $side ) ),
			'theirs'           => ExchangeCatalog::item( $prices, (int) $exchange->of( 'id_product', $other ), (int) $exchange->of( 'id_product_attribute', $other ) ),
			'other_shop'       => null === $shop ? '' : (string) $shop->get( 'shop_name' ),
			'other_url'        => null === $shop || ! $shop->is_active() ? '' : SellerCatalog::url( $shop ),
			'payer'            => ExchangeRules::payer_for( (string) $exchange->get( 'payer' ), $side ),
			'amount'           => (float) $exchange->get( 'amount' ),
			'amount_formatted' => ExchangeCatalog::money( (float) $exchange->get( 'amount' ), (int) $exchange->get( 'id_currency' ) ),
			'offer'            => self::offer_text( $exchange, $side ),
			'expires'          => Balance::is_date( (string) $exchange->get( 'date_expires' ) ) && in_array( $exchange->get( 'state' ), array( ExchangeRules::PROPOSED, ExchangeRules::COUNTERED, ExchangeRules::ACCEPTED ), true ) ? (string) $exchange->get( 'date_expires' ) : '',
			'updated'          => (string) $exchange->get( 'date_upd' ),
			'url'              => self::url( $exchange->id() ),
		);
	}

	/**
	 * Everything a side sees on the exchange page.
	 *
	 * @param Exchange     $exchange Exchange.
	 * @param string       $side     Side reading.
	 * @param PriceService $prices   Prices.
	 * @return array<string,mixed>
	 */
	public static function detail( Exchange $exchange, string $side, PriceService $prices ): array {
		$other  = ExchangeRules::other( $side );
		$agreed = in_array( $exchange->get( 'state' ), array( ExchangeRules::AGREED, ExchangeRules::COMPLETED ), true );
		$due    = ExchangeRules::needs_payment( (string) $exchange->get( 'payer' ), (float) $exchange->get( 'amount' ) );
		$payee  = ExchangeRules::payee( (string) $exchange->get( 'payer' ) );
		$money  = static fn( string $column ): string => ExchangeCatalog::money( (float) $exchange->get( $column ), (int) $exchange->get( 'id_currency' ) );

		return self::summary( $exchange, $side, $prices ) + array(
			'actions'           => self::actions( $exchange, $side ),
			'needs_payment'     => $due,
			'paid'              => Balance::is_date( (string) $exchange->get( 'date_paid' ) ),
			'id_order'          => $side === (string) $exchange->get( 'payer' ) ? (int) $exchange->get( 'id_order' ) : 0,
			'fee'               => $due && $side === $payee && (float) $exchange->get( 'rate' ) > 0 ? $money( 'commission' ) : '',
			'you_receive'       => $due && $side === $payee ? $money( 'earning' ) : '',
			'my_address'        => OrderPresenter::address_lines( Address::find( (int) $exchange->of( 'id_address', $side ) ) ),
			'my_address_id'     => (int) $exchange->of( 'id_address', $side ),
			'their_address'     => $agreed ? OrderPresenter::address_lines( Address::find( (int) $exchange->of( 'id_address', $other ) ) ) : array(),
			'their_address_set' => (int) $exchange->of( 'id_address', $other ) > 0,
			'my_shipped'        => self::date( $exchange->of( 'date_shipped', $side ) ),
			'my_tracking'       => (string) $exchange->of( 'tracking', $side ),
			'their_shipped'     => self::date( $exchange->of( 'date_shipped', $other ) ),
			'their_tracking'    => (string) $exchange->of( 'tracking', $other ),
			'my_received'       => self::date( $exchange->of( 'date_received', $side ) ),
			'their_received'    => self::date( $exchange->of( 'date_received', $other ) ),
			'history'           => self::history( $exchange, $side ),
		);
	}

	/**
	 * What a side may do now.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param string   $side     Side.
	 * @return string[] accept, reject, counter, withdraw, address, pay, ship, receive.
	 */
	public static function actions( Exchange $exchange, string $side ): array {
		$state   = (string) $exchange->get( 'state' );
		$last_by = (string) $exchange->get( 'last_by' );
		$other   = ExchangeRules::other( $side );
		$checks  = array(
			'accept'   => true,
			'reject'   => true,
			'counter'  => true,
			'withdraw' => true,
			'address'  => true,
			'ship'     => '' === self::date( $exchange->of( 'date_shipped', $side ) ),
			'receive'  => '' !== self::date( $exchange->of( 'date_shipped', $other ) ) && '' === self::date( $exchange->of( 'date_received', $side ) ),
		);
		$out     = array();
		foreach ( $checks as $action => $extra ) {
			if ( $extra && ExchangeRules::may( $state, $side, $last_by, $action ) ) {
				$out[] = $action;
			}
		}
		if ( ExchangeRules::ACCEPTED === $state && $side === (string) $exchange->get( 'payer' ) && ExchangeRules::needs_payment( $side, (float) $exchange->get( 'amount' ) ) && 0 === (int) $exchange->get( 'id_order' ) ) {
			$out[] = 'pay';
		}

		return $out;
	}

	/**
	 * History as a side (or the admin, side '') reads it.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param string   $side     Side reading, '' for the shop.
	 * @return array<int,array{date:string,who:string,step:string,offer:string,message:string}>
	 */
	public static function history( Exchange $exchange, string $side ): array {
		$names = array(
			ExchangeRules::A => self::shop_name( (int) $exchange->get( 'id_seller_a' ) ),
			ExchangeRules::B => self::shop_name( (int) $exchange->get( 'id_seller_b' ) ),
			'admin'          => __( 'The shop', 'bs-store-marketplace' ),
			'system'         => __( 'Automatic', 'bs-store-marketplace' ),
		);
		$out   = array();
		foreach ( ExchangeEvent::of( $exchange->id() ) as $event ) {
			$actor  = (string) $event->get( 'actor' );
			$action = (string) $event->get( 'action' );
			$out[]  = array(
				'date'    => (string) $event->get( 'date_add' ),
				'who'     => '' !== $side && $actor === $side ? __( 'You', 'bs-store-marketplace' ) : ( $names[ $actor ] ?? '' ),
				'step'    => self::steps()[ $action ] ?? $action,
				'offer'   => in_array( $action, array( 'propose', 'counter' ), true ) ? self::event_offer( $exchange, $event, $side, $names ) : '',
				'message' => (string) $event->get( 'message' ),
			);
		}

		return $out;
	}

	/**
	 * The offer made in a step: as a side reads it, or "<shop> pays …" for the shop's admin.
	 *
	 * @param Exchange             $exchange Exchange.
	 * @param ExchangeEvent        $event    Step.
	 * @param string               $side     Side reading, '' for the shop.
	 * @param array<string,string> $names    Shop names by side.
	 */
	private static function event_offer( Exchange $exchange, ExchangeEvent $event, string $side, array $names ): string {
		$payer  = (string) $event->get( 'payer' );
		$amount = (float) $event->get( 'amount' );
		if ( '' !== $side || ! ExchangeRules::needs_payment( $payer, $amount ) ) {
			return self::offer_text( $exchange, '' === $side ? ExchangeRules::A : $side, $payer, $amount );
		}

		/* translators: 1: shop name, 2: amount with currency. */
		return sprintf( __( '%1$s pays %2$s', 'bs-store-marketplace' ), $names[ $payer ] ?? '', ExchangeCatalog::money( $amount, (int) $exchange->get( 'id_currency' ) ) );
	}

	/**
	 * Shop name of a seller.
	 *
	 * @param int $id_seller Seller.
	 */
	public static function shop_name( int $id_seller ): string {
		$seller = Seller::find( $id_seller );

		return null === $seller ? '#' . $id_seller : (string) $seller->get( 'shop_name' );
	}

	/**
	 * A database date, or '' when not set.
	 *
	 * @param mixed $date Date.
	 */
	private static function date( $date ): string {
		return Balance::is_date( (string) $date ) ? (string) $date : '';
	}
}
