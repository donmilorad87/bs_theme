<?php
/**
 * Exchanges between sellers: offers, answers, reservation, addresses, shipping, receipt, expiry, the shop's actions.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\Transaction;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\Balance;
use BlazingSun\StoreMarketplace\Service\Log;
use DomainException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Every change runs in a transaction on the exchange row locked with SELECT … FOR UPDATE and re-checks the rules on
 * the fresh row, so two clicks (or both sides at once) cannot both win. A refusal is a DomainException whose message is
 * shown to the person. No hooks and no superglobals here.
 */
final class ExchangeService {

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings.
	 * @param ExchangeStock $stock  Holding and giving back the products.
	 * @param ExchangeMail  $mail   Emails to the sides.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly ExchangeStock $stock,
		private readonly ExchangeMail $mail
	) {}

	/**
	 * Whether exchanges are switched on (setting BS_MP_EXCHANGE).
	 */
	public function enabled(): bool {
		return '1' === $this->config->get( 'BS_MP_EXCHANGE', '1' );
	}

	/**
	 * An exchange with the side of the seller asking; null when the seller is not one of the two parties (the same
	 * answer as for a missing exchange).
	 *
	 * @param Seller $seller Seller asking.
	 * @param int    $id     Exchange.
	 * @return array{0:Exchange,1:string}|null
	 */
	public static function find_for( Seller $seller, int $id ): ?array {
		if ( $id <= 0 || $seller->id() <= 0 ) {
			return null;
		}
		$exchange = Exchange::find( $id );
		$side     = null === $exchange ? null : ExchangeRules::side_of( (int) $exchange->get( 'id_seller_a' ), (int) $exchange->get( 'id_seller_b' ), $seller->id() );

		return null === $side ? null : array( $exchange, $side );
	}

	/**
	 * Exchanges of a seller in one dashboard list, newest change first.
	 *
	 * @param Seller $seller Seller.
	 * @param string $tab    incoming | outgoing | active | history.
	 * @return array<int,array{0:Exchange,1:string}>
	 */
	public function list( Seller $seller, string $tab ): array {
		$states = ExchangeRules::states_of( $tab );
		$in     = implode( ',', array_fill( 0, count( $states ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i WHERE (id_seller_a = %d OR id_seller_b = %d) AND state IN ({$in}) ORDER BY date_upd DESC, id_exchange DESC LIMIT 200", Exchange::table(), $seller->id(), $seller->id(), ...$states ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$exchange = new Exchange( $row );
			$side     = ExchangeRules::side_of( (int) $row['id_seller_a'], (int) $row['id_seller_b'], $seller->id() );
			if ( null !== $side && ExchangeRules::list_of( (string) $row['state'], $side, (string) $row['last_by'] ) === $tab ) {
				$out[] = array( $exchange, $side );
			}
		}

		return $out;
	}

	/**
	 * Seller A offers one of their products for a product of B that is open to exchange.
	 *
	 * @param Seller              $seller A, an active seller (checked by the caller).
	 * @param array<string,mixed> $input  id_product, id_product_attribute (B's), my_product, my_product_attribute,
	 *                                    payer (me | them | none), amount, message.
	 * @param int                 $user   WordPress user acting.
	 * @return array{id:int,errors:array<string,string>}
	 */
	public function propose( Seller $seller, array $input, int $user ): array {
		$errors = array();
		$theirs = ExchangeCatalog::open_product( absint( $input['id_product'] ?? 0 ) );
		if ( ! $this->enabled() || null === $theirs || $theirs['id_seller'] === $seller->id() ) {
			$errors['form'] = __( 'This product cannot be exchanged.', 'bs-store-marketplace' );
		}
		$mine = ExchangeCatalog::own_product( $seller, absint( $input['my_product'] ?? 0 ) );
		if ( null === $mine ) {
			$errors['my_product'] = __( 'Choose one of your products that is for sale.', 'bs-store-marketplace' );
		}
		$offer = ExchangeRules::offer( ExchangeRules::payer_from( sanitize_key( (string) ( $input['payer'] ?? '' ) ), ExchangeRules::A ), (string) ( $input['amount'] ?? '' ) );
		if ( null === $offer ) {
			$errors['amount'] = __( 'Enter the difference as an amount of 0 or more, with at most two decimals.', 'bs-store-marketplace' );
		}
		$ipa_b = absint( $input['id_product_attribute'] ?? 0 );
		$ipa_a = absint( $input['my_product_attribute'] ?? 0 );
		if ( null !== $theirs && ! ExchangeCatalog::combination_ok( $theirs['id_product'], $ipa_b ) ) {
			$errors['id_product_attribute'] = __( 'Choose the variant you want.', 'bs-store-marketplace' );
		}
		if ( null !== $mine && ! ExchangeCatalog::combination_ok( $mine['id_product'], $ipa_a ) ) {
			$errors['my_product_attribute'] = __( 'Choose the variant you offer.', 'bs-store-marketplace' );
		}
		if ( array() !== $errors ) {
			return array(
				'id'     => 0,
				'errors' => $errors,
			);
		}
		$exchange = new Exchange(
			array(
				'id_seller_a'            => $seller->id(),
				'id_product_a'           => $mine['id_product'],
				'id_product_attribute_a' => $ipa_a,
				'id_seller_b'            => $theirs['id_seller'],
				'id_product_b'           => $theirs['id_product'],
				'id_product_attribute_b' => $ipa_b,
				'payer'                  => $offer[0],
				'amount'                 => $offer[1],
				'id_currency'            => (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ),
				'last_by'                => ExchangeRules::A,
				'state'                  => ExchangeRules::PROPOSED,
				'date_expires'           => ExchangeRules::expiry( current_time( 'mysql' ), $this->days() ),
			)
		);

		return $this->insert( $exchange, $user, self::message( $input ) );
	}

	/**
	 * Saves a new offer unless the same two product lines are already in a live exchange.
	 *
	 * @param Exchange $exchange New exchange.
	 * @param int      $user     User acting.
	 * @param string   $message  Message to the other side.
	 * @return array{id:int,errors:array<string,string>}
	 */
	private function insert( Exchange $exchange, int $user, string $message ): array {
		$fail = static fn( string $text ): array => array(
			'id'     => 0,
			'errors' => array( 'form' => $text ),
		);
		if ( $this->pair_taken( $exchange ) ) {
			return $fail( __( 'There is already an open exchange for these two products.', 'bs-store-marketplace' ) );
		}
		if ( ! $exchange->save() ) {
			return $fail( __( 'Your offer could not be saved. Please try again.', 'bs-store-marketplace' ) );
		}
		$this->event( $exchange, ExchangeRules::A, $user, 'propose', $message );
		$this->mail->notify( $exchange, ExchangeRules::B, 'propose', $message );

		return array(
			'id'     => $exchange->id(),
			'errors' => array(),
		);
	}

	/**
	 * Whether the two product lines of an exchange are already in a live exchange (either way round).
	 *
	 * @param Exchange $exchange Exchange.
	 */
	private function pair_taken( Exchange $exchange ): bool {
		$a      = array( (int) $exchange->get( 'id_product_a' ), (int) $exchange->get( 'id_product_attribute_a' ) );
		$b      = array( (int) $exchange->get( 'id_product_b' ), (int) $exchange->get( 'id_product_attribute_b' ) );
		$states = ExchangeRules::LIVE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$count = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE state IN (%s, %s, %s, %s) AND ((id_product_a = %d AND id_product_attribute_a = %d AND id_product_b = %d AND id_product_attribute_b = %d) OR (id_product_a = %d AND id_product_attribute_a = %d AND id_product_b = %d AND id_product_attribute_b = %d))', Exchange::table(), ...array_merge( $states, $a, $b, $b, $a ) ) );

		return $count > 0;
	}

	/**
	 * Accept, reject, counter or withdraw.
	 *
	 * @param int                 $id     Exchange (ownership checked by the caller).
	 * @param string              $side   Side acting.
	 * @param string              $action accept | reject | counter | withdraw.
	 * @param array<string,mixed> $input  payer, amount (counter), message.
	 * @param int                 $user   User acting.
	 * @return string '' when done, else the reason.
	 */
	public function answer( int $id, string $side, string $action, array $input, int $user ): string {
		$message = self::message( $input );
		$offer   = 'counter' === $action ? ExchangeRules::offer( ExchangeRules::payer_from( sanitize_key( (string) ( $input['payer'] ?? '' ) ), $side ), (string) ( $input['amount'] ?? '' ) ) : null;
		if ( 'counter' === $action && null === $offer ) {
			return __( 'Enter the difference as an amount of 0 or more, with at most two decimals.', 'bs-store-marketplace' );
		}

		return $this->change(
			$id,
			function ( Exchange $exchange ) use ( $side, $action, $offer, $message, $user ): void {
				$this->allow( $exchange, $side, $action );
				if ( 'accept' === $action ) {
					$this->accept( $exchange );
				}
				if ( null !== $offer ) {
					$exchange->set( 'payer', $offer[0] );
					$exchange->set( 'amount', $offer[1] );
					$exchange->set( 'last_by', $side );
					$exchange->set( 'date_expires', ExchangeRules::expiry( current_time( 'mysql' ), $this->days() ) );
				}
				$exchange->set( 'state', (string) ExchangeRules::next( (string) $exchange->get( 'state' ), $action ) );
				$this->save( $exchange );
				$this->event( $exchange, $side, $user, $action, $message );
			},
			fn( Exchange $exchange ) => $this->mail->notify( $exchange, ExchangeRules::other( $side ), $action, $message )
		);
	}

	/**
	 * Acceptance: both products are held, the money is fixed, the clock restarts for the addresses and the payment.
	 *
	 * @param Exchange $exchange Exchange (locked).
	 * @throws DomainException When an item is no longer for sale or in stock.
	 */
	private function accept( Exchange $exchange ): void {
		foreach ( array( ExchangeRules::A, ExchangeRules::B ) as $item_side ) {
			$product = Product::find( (int) $exchange->of( 'id_product', $item_side ) );
			if ( null === $product || 1 !== (int) $product->get( 'active' ) ) {
				throw new DomainException( esc_html__( 'One of the two products is no longer for sale.', 'bs-store-marketplace' ) );
			}
		}
		if ( '' !== $this->stock->reserve( $exchange ) ) {
			throw new DomainException( esc_html__( 'One of the two products is no longer in stock.', 'bs-store-marketplace' ) );
		}
		$rate  = ExchangeRules::rate( (string) $this->config->get( 'BS_MP_EXCHANGE_COMMISSION', '' ), (string) $this->config->get( 'BS_MP_COMMISSION', '10' ) );
		$money = ExchangeRules::needs_payment( (string) $exchange->get( 'payer' ), (float) $exchange->get( 'amount' ) )
			? ExchangeRules::money( (float) $exchange->get( 'amount' ), $rate, OrderPresenter::precision( (int) $exchange->get( 'id_currency' ) ) )
			: array(
				'commission' => 0.0,
				'earning'    => 0.0,
			);
		$exchange->set( 'rate', $rate );
		$exchange->set( 'commission', $money['commission'] );
		$exchange->set( 'earning', $money['earning'] );
		$exchange->set( 'date_expires', ExchangeRules::expiry( current_time( 'mysql' ), $this->days() ) );
	}

	/**
	 * A side gives the address where it wants to receive the other's item (one of its own store addresses).
	 *
	 * @param int    $id         Exchange (ownership checked by the caller).
	 * @param string $side       Side acting.
	 * @param int    $id_address Address.
	 * @param int    $user       User acting.
	 * @return string '' when done, else the reason.
	 */
	public function set_address( int $id, string $side, int $id_address, int $user ): string {
		$agreed = false;

		return $this->change(
			$id,
			function ( Exchange $exchange ) use ( $side, $id_address, $user, &$agreed ): void {
				$this->allow( $exchange, $side, 'address' );
				$seller  = Seller::find( (int) $exchange->of( 'id_seller', $side ) );
				$address = Address::find( $id_address );
				if ( null === $seller || null === $address || (int) $address->get( 'id_customer' ) !== (int) $seller->get( 'id_customer' ) || 1 === (int) $address->get( 'deleted' ) ) {
					throw new DomainException( esc_html__( 'Choose one of your addresses.', 'bs-store-marketplace' ) );
				}
				$exchange->set( 'id_address_' . $side, $id_address );
				$agreed = $this->agree_if_ready( $exchange );
				$this->save( $exchange );
				$this->event( $exchange, $side, $user, 'address', '' );
			},
			function ( Exchange $exchange ) use ( &$agreed ): void {
				if ( $agreed ) {
					$this->mail->notify( $exchange, ExchangeRules::A, 'agree', '' );
					$this->mail->notify( $exchange, ExchangeRules::B, 'agree', '' );
				}
			}
		);
	}

	/**
	 * Agreed when both addresses are given and the difference is paid (when one is due). Call on a locked row.
	 *
	 * @param Exchange $exchange Exchange.
	 */
	private function agree_if_ready( Exchange $exchange ): bool {
		$due = ExchangeRules::needs_payment( (string) $exchange->get( 'payer' ), (float) $exchange->get( 'amount' ) );
		if ( ! ExchangeRules::ready( (string) $exchange->get( 'state' ), (int) $exchange->get( 'id_address_a' ), (int) $exchange->get( 'id_address_b' ), $due, self::is_date( (string) $exchange->get( 'date_paid' ) ) ) ) {
			return false;
		}
		$exchange->set( 'state', ExchangeRules::AGREED );
		$this->event( $exchange, 'system', 0, 'agree', '' );

		return true;
	}

	/**
	 * The payment of the difference was accepted (the store order reached a paid status).
	 *
	 * @param int $id       Exchange.
	 * @param int $id_order Store order.
	 */
	public function paid( int $id, int $id_order ): void {
		$agreed = false;
		$error  = $this->change(
			$id,
			function ( Exchange $exchange ) use ( $id_order, &$agreed ): void {
				if ( self::is_date( (string) $exchange->get( 'date_paid' ) ) || ExchangeRules::ACCEPTED !== $exchange->get( 'state' ) ) {
					return;
				}
				$exchange->set( 'id_order', $id_order );
				$exchange->set( 'date_paid', current_time( 'mysql' ) );
				$this->event( $exchange, (string) $exchange->get( 'payer' ), 0, 'paid', '' );
				$agreed = $this->agree_if_ready( $exchange );
				$this->save( $exchange );
			},
			function ( Exchange $exchange ) use ( &$agreed ): void {
				$this->mail->notify( $exchange, ExchangeRules::payee( (string) $exchange->get( 'payer' ) ), $agreed ? 'agree' : 'paid', '' );
				if ( $agreed ) {
					$this->mail->notify( $exchange, (string) $exchange->get( 'payer' ), 'agree', '' );
				}
			}
		);
		if ( '' !== $error ) {
			Log::write( 'Exchange ' . $id . ': the payment of order ' . $id_order . ' was not recorded: ' . $error );
		}
	}

	/**
	 * Links the store order placed for the difference (before it is paid: bank wire) or forgets a failed one.
	 *
	 * @param int $id       Exchange.
	 * @param int $id_order Order, 0 to forget the cart and order (payment error: the payer starts again).
	 */
	public function link_order( int $id, int $id_order ): void {
		$error = $this->change(
			$id,
			function ( Exchange $exchange ) use ( $id_order ): void {
				if ( ExchangeRules::ACCEPTED !== $exchange->get( 'state' ) || self::is_date( (string) $exchange->get( 'date_paid' ) ) ) {
					return;
				}
				$exchange->set( 'id_order', $id_order );
				if ( 0 === $id_order ) {
					$exchange->set( 'id_cart', 0 );
				}
				$this->save( $exchange );
			}
		);
		if ( '' !== $error ) {
			Log::write( 'Exchange ' . $id . ': order ' . $id_order . ' was not linked: ' . $error );
		}
	}

	/**
	 * A side marks its item sent, with an optional tracking number.
	 *
	 * @param int    $id       Exchange (ownership checked by the caller).
	 * @param string $side     Side acting.
	 * @param string $tracking Tracking number.
	 * @param int    $user     User acting.
	 * @return string '' when done, else the reason.
	 */
	public function ship( int $id, string $side, string $tracking, int $user ): string {
		$tracking = mb_substr( sanitize_text_field( $tracking ), 0, 64 );
		if ( 1 !== preg_match( '/^[^<>;{}]*$/u', $tracking ) ) {
			return __( 'The tracking number may not hold < > ; { }.', 'bs-store-marketplace' );
		}

		return $this->change(
			$id,
			function ( Exchange $exchange ) use ( $side, $tracking, $user ): void {
				$this->allow( $exchange, $side, 'ship' );
				if ( self::is_date( (string) $exchange->of( 'date_shipped', $side ) ) ) {
					throw new DomainException( esc_html__( 'You already marked your item as sent.', 'bs-store-marketplace' ) );
				}
				$exchange->set( 'tracking_' . $side, $tracking );
				$exchange->set( 'date_shipped_' . $side, current_time( 'mysql' ) );
				$this->save( $exchange );
				$this->event( $exchange, $side, $user, 'ship', $tracking );
			},
			fn( Exchange $exchange ) => $this->mail->notify( $exchange, ExchangeRules::other( $side ), 'ship', $tracking )
		);
	}

	/**
	 * A side confirms it received the other's item; when both have, the exchange is completed and the payee credited.
	 *
	 * @param int    $id     Exchange (ownership checked by the caller).
	 * @param string $side   Side acting.
	 * @param int    $user   User acting.
	 * @param int    $detail Order line of the surcharge in the payment order (0 when none).
	 * @return string '' when done, else the reason.
	 */
	public function receive( int $id, string $side, int $user, int $detail ): string {
		$done = false;

		return $this->change(
			$id,
			function ( Exchange $exchange ) use ( $side, $user, $detail, &$done ): void {
				$this->allow( $exchange, $side, 'receive' );
				if ( ! self::is_date( (string) $exchange->of( 'date_shipped', ExchangeRules::other( $side ) ) ) || self::is_date( (string) $exchange->of( 'date_received', $side ) ) ) {
					throw new DomainException( esc_html__( 'You can confirm receipt once the other side has sent the item, and only once.', 'bs-store-marketplace' ) );
				}
				$exchange->set( 'date_received_' . $side, current_time( 'mysql' ) );
				$this->event( $exchange, $side, $user, 'receive', '' );
				$done = ExchangeRules::completed( (string) $exchange->get( 'date_received_a' ), (string) $exchange->get( 'date_received_b' ) );
				if ( $done ) {
					$this->complete( $exchange, $detail, 'system', 0 );
				}
				$this->save( $exchange );
			},
			function ( Exchange $exchange ) use ( $side, &$done ): void {
				$this->mail->notify( $exchange, ExchangeRules::other( $side ), $done ? 'complete' : 'receive', '' );
				if ( $done ) {
					$this->mail->notify( $exchange, $side, 'complete', '' );
				}
			}
		);
	}

	/**
	 * Completion: the state, the history and the payee's credit (stock was already taken on acceptance).
	 *
	 * @param Exchange $exchange Exchange (locked).
	 * @param int      $detail   Surcharge order line.
	 * @param string   $actor    system | admin.
	 * @param int      $user     User acting.
	 * @throws DomainException When the credit cannot be written (rolled back).
	 */
	private function complete( Exchange $exchange, int $detail, string $actor, int $user ): void {
		$exchange->set( 'state', ExchangeRules::COMPLETED );
		$exchange->set( 'reserved', 0 );
		$this->event( $exchange, $actor, $user, 'complete', '' );
		if ( ! ( new ExchangeLedger() )->credit( $exchange, $detail, current_time( 'mysql' ) ) ) {
			throw new DomainException( esc_html__( 'The exchange could not be completed. Please try again.', 'bs-store-marketplace' ) );
		}
	}

	/**
	 * The shop cancels an exchange that has not ended (the products are given back; a paid difference is refunded by
	 * the caller through the store order) or marks an agreed exchange completed.
	 *
	 * @param int    $id     Exchange.
	 * @param string $action cancel | complete.
	 * @param string $reason Reason, emailed to both sides.
	 * @param int    $user   Admin acting.
	 * @param int    $detail Surcharge order line (complete).
	 * @return string '' when done, else the reason.
	 */
	public function admin( int $id, string $action, string $reason, int $user, int $detail ): string {
		return $this->change(
			$id,
			function ( Exchange $exchange ) use ( $action, $reason, $user, $detail ): void {
				if ( ! ExchangeRules::admin_may( (string) $exchange->get( 'state' ), $action ) ) {
					throw new DomainException( esc_html__( 'This is not possible in the current state of the exchange.', 'bs-store-marketplace' ) );
				}
				if ( 'complete' === $action ) {
					$this->complete( $exchange, $detail, 'admin', $user );
				} else {
					$this->stock->release( $exchange );
					$exchange->set( 'state', ExchangeRules::CANCELLED );
					$this->event( $exchange, 'admin', $user, 'cancel', $reason );
				}
				$this->save( $exchange );
			},
			function ( Exchange $exchange ) use ( $action, $reason ): void {
				$this->mail->notify( $exchange, ExchangeRules::A, $action, $reason );
				$this->mail->notify( $exchange, ExchangeRules::B, $action, $reason );
			}
		);
	}

	/**
	 * The payment order was cancelled or refunded in the shop: the exchange ends and the products are given back.
	 *
	 * @param int $id Exchange.
	 */
	public function order_cancelled( int $id ): void {
		$error = $this->change(
			$id,
			function ( Exchange $exchange ): void {
				if ( ! ExchangeRules::holds_stock( (string) $exchange->get( 'state' ) ) ) {
					return;
				}
				$this->stock->release( $exchange );
				$exchange->set( 'state', ExchangeRules::CANCELLED );
				$this->event( $exchange, 'system', 0, 'cancel', __( 'The payment was cancelled or refunded.', 'bs-store-marketplace' ) );
				$this->save( $exchange );
			}
		);
		if ( '' !== $error ) {
			Log::write( 'Exchange ' . $id . ' did not follow its cancelled order: ' . $error );
		}
	}

	/**
	 * Ends the exchanges whose time ran out (held products are given back) and emails both sides.
	 *
	 * @param string $now Site time.
	 * @return int How many expired.
	 */
	public function expire_due( string $now ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; small, indexed by state.
		$ids   = $this->db->get_col( $this->db->prepare( 'SELECT id_exchange FROM %i WHERE state IN (%s, %s, %s) AND id_order = 0 AND date_expires IS NOT NULL AND date_expires <= %s LIMIT 200', Exchange::table(), ExchangeRules::PROPOSED, ExchangeRules::COUNTERED, ExchangeRules::ACCEPTED, $now ) );
		$count = 0;
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$expired = false;
			$this->change(
				(int) $id,
				function ( Exchange $exchange ) use ( $now, &$expired ): void {
					if ( ! ExchangeRules::expires( (string) $exchange->get( 'state' ), (string) $exchange->get( 'date_expires' ), (int) $exchange->get( 'id_order' ), $now ) ) {
						return;
					}
					$this->stock->release( $exchange );
					$exchange->set( 'state', ExchangeRules::EXPIRED );
					$this->event( $exchange, 'system', 0, 'expire', '' );
					$this->save( $exchange );
					$expired = true;
				},
				function ( Exchange $exchange ) use ( &$expired ): void {
					if ( $expired ) {
						$this->mail->notify( $exchange, ExchangeRules::A, 'expire', '' );
						$this->mail->notify( $exchange, ExchangeRules::B, 'expire', '' );
					}
				}
			);
			$count += $expired ? 1 : 0;
		}

		return $count;
	}

	/**
	 * Runs a change on the locked, fresh row; then (after the commit) the follow-up, e.g. emails.
	 *
	 * @param int           $id    Exchange.
	 * @param callable      $work  fn( Exchange ): void; throws DomainException to refuse.
	 * @param callable|null $after fn( Exchange ): void.
	 * @return string '' when done, else the reason.
	 */
	private function change( int $id, callable $work, ?callable $after = null ): string {
		try {
			$exchange = Transaction::run(
				$this->db,
				function () use ( $id, $work ): Exchange {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the lock serialises changes of one exchange.
					$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_exchange = %d FOR UPDATE', Exchange::table(), $id ), ARRAY_A );
					if ( ! is_array( $row ) ) {
						throw new DomainException( esc_html__( 'This exchange cannot be found.', 'bs-store-marketplace' ) );
					}
					$exchange = new Exchange( $row );
					$work( $exchange );

					return $exchange;
				}
			);
		} catch ( DomainException $e ) {
			return $e->getMessage();
		} catch ( Throwable $e ) {
			Log::write( 'Changing exchange ' . $id . ' failed: ' . $e->getMessage() );
			return __( 'The exchange could not be saved. Please try again.', 'bs-store-marketplace' );
		}
		if ( null !== $after ) {
			$after( $exchange );
		}

		return '';
	}

	/**
	 * Refuses an action the rules do not allow now.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param string   $side     Side acting.
	 * @param string   $action   Action.
	 * @throws DomainException When not allowed.
	 */
	private function allow( Exchange $exchange, string $side, string $action ): void {
		if ( ! $this->enabled() || ! ExchangeRules::may( (string) $exchange->get( 'state' ), $side, (string) $exchange->get( 'last_by' ), $action ) ) {
			throw new DomainException( esc_html__( 'This is not possible in the current state of the exchange.', 'bs-store-marketplace' ) );
		}
	}

	/**
	 * Saves the row or rolls back.
	 *
	 * @param Exchange $exchange Exchange.
	 * @throws RuntimeException When it cannot be saved.
	 */
	private function save( Exchange $exchange ): void {
		if ( ! $exchange->save() ) {
			throw new RuntimeException( esc_html( 'exchange ' . $exchange->id() . ' not saved: ' . wp_json_encode( $exchange->validate() ) ) );
		}
	}

	/**
	 * Adds a step to the history (a failure is logged; the step itself stands).
	 *
	 * @param Exchange $exchange Exchange.
	 * @param string   $actor    a | b | admin | system.
	 * @param int      $user     User acting.
	 * @param string   $action   Action.
	 * @param string   $message  Message.
	 */
	private function event( Exchange $exchange, string $actor, int $user, string $action, string $message ): void {
		$event = new ExchangeEvent(
			array(
				'id_exchange' => $exchange->id(),
				'actor'       => $actor,
				'id_user'     => $user,
				'action'      => $action,
				'payer'       => (string) $exchange->get( 'payer' ),
				'amount'      => (float) $exchange->get( 'amount' ),
				'message'     => $message,
			)
		);
		if ( ! $event->save() ) {
			Log::write( 'Exchange ' . $exchange->id() . ': the step "' . $action . '" was not added to the history.' );
		}
	}

	/**
	 * Days an offer or an acceptance stays open (setting BS_MP_EXCHANGE_DAYS, 1 to 365).
	 */
	public function days(): int {
		return max( 1, min( 365, (int) $this->config->get( 'BS_MP_EXCHANGE_DAYS', '7' ) ) );
	}

	/**
	 * The optional message of a form, as plain text of at most 1000 characters.
	 *
	 * @param array<string,mixed> $input Form.
	 */
	private static function message( array $input ): string {
		return mb_substr( sanitize_textarea_field( (string) ( $input['message'] ?? '' ) ), 0, 1000 );
	}

	/**
	 * Whether a database date is set (an unset date is stored as the zero date).
	 *
	 * @param string $date Date.
	 */
	private static function is_date( string $date ): bool {
		return Balance::is_date( $date );
	}
}
