<?php
/**
 * Emails of an exchange: the other side hears of every step.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\SellerMailer;

/**
 * Sent to the shop email of the seller, in the store's email layout, with a button to the exchange page.
 */
final class ExchangeMail {

	/**
	 * Constructor.
	 *
	 * @param SellerMailer $mailer Marketplace mailer.
	 */
	public function __construct( private readonly SellerMailer $mailer ) {}

	/**
	 * Tells one side what happened.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param string   $to       Side told (a | b).
	 * @param string   $action   Step that happened.
	 * @param string   $message  Message or reason written with it ('' for none).
	 */
	public function notify( Exchange $exchange, string $to, string $action, string $message ): void {
		$text   = self::texts()[ $action ] ?? null;
		$seller = Seller::find( (int) $exchange->of( 'id_seller', $to ) );
		if ( null === $text || null === $seller ) {
			return;
		}
		$details = array(
			__( 'You give', 'bs-store-marketplace' )    => self::product_name( (int) $exchange->of( 'id_product', $to ) ),
			__( 'You receive', 'bs-store-marketplace' ) => self::product_name( (int) $exchange->of( 'id_product', ExchangeRules::other( $to ) ) ),
			__( 'Difference', 'bs-store-marketplace' )  => ExchangeView::offer_text( $exchange, $to ),
		);
		if ( '' !== $message ) {
			$details[ __( 'Message', 'bs-store-marketplace' ) ] = $message;
		}
		$this->mailer->send(
			(string) $seller->get( 'email' ),
			/* translators: 1: what happened, 2: exchange number. */
			sprintf( __( '%1$s (exchange #%2$d)', 'bs-store-marketplace' ), $text[0], $exchange->id() ),
			array( $text[1] ),
			$details,
			array(
				'url'   => ExchangeView::url( $exchange->id() ),
				'label' => __( 'Open the exchange', 'bs-store-marketplace' ),
			)
		);
	}

	/**
	 * Subject and text of each step, as the side told reads them.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function texts(): array {
		return array(
			'propose'  => array( __( 'New exchange offer', 'bs-store-marketplace' ), __( 'A seller offers one of their products for one of yours. Accept, refuse or make a counter-offer.', 'bs-store-marketplace' ) ),
			'counter'  => array( __( 'Counter-offer', 'bs-store-marketplace' ), __( 'The other seller answered your offer with a new difference. Accept, refuse or make a counter-offer.', 'bs-store-marketplace' ) ),
			'accept'   => array( __( 'Exchange accepted', 'bs-store-marketplace' ), __( 'Your offer was accepted. Both products are now held. Choose the address where you want to receive the item, and pay the difference if you are the one who pays.', 'bs-store-marketplace' ) ),
			'reject'   => array( __( 'Exchange refused', 'bs-store-marketplace' ), __( 'The other seller refused the exchange.', 'bs-store-marketplace' ) ),
			'withdraw' => array( __( 'Exchange withdrawn', 'bs-store-marketplace' ), __( 'The other seller withdrew the exchange offer.', 'bs-store-marketplace' ) ),
			'paid'     => array( __( 'Difference paid', 'bs-store-marketplace' ), __( 'The other seller paid the difference. Choose your delivery address if you have not done so yet.', 'bs-store-marketplace' ) ),
			'agree'    => array( __( 'Exchange agreed: please send your item', 'bs-store-marketplace' ), __( 'Everything is settled. Send your item to the address shown on the exchange page and mark it as sent.', 'bs-store-marketplace' ) ),
			'ship'     => array( __( 'Item sent to you', 'bs-store-marketplace' ), __( 'The other seller sent their item. Confirm on the exchange page when it arrives.', 'bs-store-marketplace' ) ),
			'receive'  => array( __( 'Your item arrived', 'bs-store-marketplace' ), __( 'The other seller confirmed they received your item.', 'bs-store-marketplace' ) ),
			'complete' => array( __( 'Exchange completed', 'bs-store-marketplace' ), __( 'Both items arrived. The exchange is completed; any difference you receive is now in your balance.', 'bs-store-marketplace' ) ),
			'expire'   => array( __( 'Exchange expired', 'bs-store-marketplace' ), __( 'The exchange was not settled in time and has ended. Held products are for sale again.', 'bs-store-marketplace' ) ),
			'cancel'   => array( __( 'Exchange cancelled', 'bs-store-marketplace' ), __( 'The shop cancelled the exchange. Held products are for sale again and a paid difference is refunded.', 'bs-store-marketplace' ) ),
		);
	}

	/**
	 * Product name for an email.
	 *
	 * @param int $id_product Product.
	 */
	public static function product_name( int $id_product ): string {
		$product = Product::find( $id_product );

		return null === $product ? '#' . $id_product : StoreText::get( (string) $product->get( 'name' ) );
	}
}
