<?php
/**
 * Sellers: applying, the shop profile, approval / rejection / suspension, balances and payouts.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreMarketplace\Model\Payout;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerOrder;
use InvalidArgumentException;

/**
 * Business logic only: the controllers check who is asking before calling in.
 */
final class SellerService {

	/**
	 * Constructor.
	 *
	 * @param Configuration  $config   Store settings.
	 * @param SellerProducts $products Sellers' products (visibility follows the seller's status).
	 * @param MediaUploads   $uploads  Logo and banner uploads.
	 * @param SellerMailer   $mailer   Emails.
	 */
	public function __construct(
		private readonly Configuration $config,
		public readonly SellerProducts $products,
		private readonly MediaUploads $uploads,
		private readonly SellerMailer $mailer
	) {}

	/**
	 * Countries a seller may choose (active store countries).
	 *
	 * @return array<int,string>
	 */
	public function countries(): array {
		$out = array();
		foreach ( Country::paginate(
			array(
				'where'    => array( 'active' => 1 ),
				'orderby'  => 'name',
				'per_page' => 500,
			)
		)['rows'] as $country ) {
			$out[ $country->id() ] = StoreText::get( (string) $country->get( 'name' ) );
		}

		return $out;
	}

	/**
	 * A signed-in user applies for a shop (or applies again after a rejection).
	 *
	 * @param int                                       $user_id WordPress user.
	 * @param array<string,mixed>                       $input   Posted form.
	 * @param array<string,array<int,array<string,mixed>>> $files logo / banner uploads.
	 * @return array{seller:Seller|null,errors:array<string,string>}
	 */
	public function apply( int $user_id, array $input, array $files ): array {
		$seller = Seller::for_user( $user_id );
		if ( null !== $seller && SellerRules::REJECTED !== $seller->get( 'status' ) ) {
			return array(
				'seller' => $seller,
				'errors' => array( 'form' => __( 'You already have a shop.', 'bs-store-marketplace' ) ),
			);
		}
		try {
			$customer = ( new CustomerService( $this->config ) )->for_user( $user_id );
		} catch ( InvalidArgumentException $e ) {
			Log::write( 'No store customer for user ' . $user_id . ': ' . $e->getMessage() );
			$customer = null;
		}
		if ( null === $customer || 1 === (int) $customer->get( 'is_guest' ) ) {
			return array(
				'seller' => null,
				'errors' => array( 'form' => __( 'Your account cannot open a shop. Please contact us.', 'bs-store-marketplace' ) ),
			);
		}
		$seller ??= new Seller(
			array(
				'id_customer' => $customer->id(),
				'id_user'     => $user_id,
			)
		);
		$seller->set( 'status', SellerRules::first_status( '1' === $this->config->get( 'BS_MP_AUTO_APPROVE', '0' ) ) );
		$seller->set( 'status_reason', '' );
		$errors = $this->save_profile( $seller, $input, $files );
		if ( array() === $errors ) {
			$this->mail_application( $seller );
		}

		return array(
			'seller' => array() === $errors ? $seller : null,
			'errors' => $errors,
		);
	}

	/**
	 * Saves the shop profile (apply form or profile form).
	 *
	 * @param Seller                                        $seller Seller (new or the asker's own).
	 * @param array<string,mixed>                           $input  Posted form.
	 * @param array<string,array<int,array<string,mixed>>>  $files  logo / banner uploads.
	 * @return array<string,string> Errors by field.
	 */
	public function save_profile( Seller $seller, array $input, array $files ): array {
		$read   = SellerInput::profile( $input, $this->countries() );
		$errors = $read['errors'];
		$other  = Seller::by_slug( (string) $read['values']['slug'] );
		if ( ! isset( $errors['slug'] ) && null !== $other && $other->id() !== $seller->id() ) {
			$errors['slug'] = __( 'Another shop already uses this address. Choose another one.', 'bs-store-marketplace' );
		}
		if ( array() !== $errors ) {
			return $errors;
		}
		$old_name = (string) $seller->get( 'shop_name' );
		foreach ( $read['values'] as $column => $value ) {
			$seller->set( $column, $value );
		}
		$errors = $this->save_media( $seller, $files );
		if ( ! $seller->save() ) {
			return array( 'form' => __( 'Your shop could not be saved. Please try again.', 'bs-store-marketplace' ) );
		}
		if ( $old_name !== $seller->get( 'shop_name' ) ) {
			// Product pages say "Sold by <shop>".
			do_action( 'bs_store_catalog_changed' );
		}

		return $errors;
	}

	/**
	 * Replaces the logo and the banner with uploaded images.
	 *
	 * @param Seller                                       $seller Seller.
	 * @param array<string,array<int,array<string,mixed>>> $files  logo / banner uploads.
	 * @return array<string,string>
	 */
	private function save_media( Seller $seller, array $files ): array {
		$errors = array();
		foreach ( array(
			'logo'   => 'id_logo',
			'banner' => 'id_banner',
		) as $field => $column ) {
			$file = $files[ $field ][0] ?? null;
			if ( null === $file ) {
				continue;
			}
			$kept = $this->uploads->keep( $file, (string) $seller->get( 'shop_name' ) );
			if ( ! is_int( $kept ) ) {
				$errors[ $field ] = MediaUploads::message( $kept, (int) $this->config->get( 'BS_MP_IMAGE_MAX_KB', '4096' ) );
				continue;
			}
			MediaUploads::discard( (int) $seller->get( $column ), (int) $seller->get( 'id_user' ) );
			$seller->set( $column, $kept );
		}

		return $errors;
	}

	/**
	 * Admin: approve, reject, suspend, reinstate. The seller gets an email with the reason; the products follow.
	 *
	 * @param Seller $seller Seller.
	 * @param string $action approve | reject | suspend | reinstate.
	 * @param string $reason Reason told to the seller.
	 */
	public function change_status( Seller $seller, string $action, string $reason ): bool {
		$to = SellerRules::transition( (string) $seller->get( 'status' ), $action );
		if ( null === $to || 'reapply' === $action ) {
			return false;
		}
		$seller->set( 'status', $to );
		$seller->set( 'status_reason', mb_substr( $reason, 0, 1000 ) );
		if ( ! $seller->save() ) {
			return false;
		}
		$done = $this->products->sync_seller( $seller );
		$this->mail_status( $seller, $to, $reason );

		return $done;
	}

	/**
	 * A seller's balance now.
	 *
	 * @param Seller $seller Seller.
	 * @return array{pending:float,available:float,paid:float,earned:float}
	 */
	public function balance( Seller $seller ): array {
		$parts = array_map(
			static fn( SellerOrder $p ): array => array(
				'earning'     => (float) $p->get( 'earning' ),
				'status'      => (string) $p->get( 'status' ),
				'date_settle' => (string) $p->get( 'date_settle' ),
			),
			SellerOrder::paginate(
				array(
					'where'    => array( 'id_seller' => $seller->id() ),
					'per_page' => 100000,
				)
			)['rows']
		);
		$paid  = array_sum(
			array_map(
				static fn( Payout $p ): float => (float) $p->get( 'amount' ),
				$this->payouts( $seller )
			)
		);

		return Balance::compute( $parts, (float) $paid, current_time( 'mysql' ) );
	}

	/**
	 * Payouts of a seller, newest first.
	 *
	 * @param Seller $seller Seller.
	 * @return Payout[]
	 */
	public function payouts( Seller $seller ): array {
		return Payout::paginate(
			array(
				'where'    => array( 'id_seller' => $seller->id() ),
				'orderby'  => 'date_payout',
				'order'    => 'DESC',
				'per_page' => 100000,
			)
		)['rows'];
	}

	/**
	 * Admin: records money paid to a seller (no transfer is made).
	 *
	 * @param Seller $seller    Seller.
	 * @param array{amount:string,date:string,reference:string,note:string} $typed Typed values.
	 * @param int    $user_id   Admin recording it.
	 * @return string '' when saved, else the reason.
	 */
	public function record_payout( Seller $seller, array $typed, int $user_id ): string {
		$amount = str_replace( ',', '.', trim( $typed['amount'] ) );
		if ( 1 !== preg_match( '/^\d{1,12}(\.\d{1,2})?$/', $amount ) || ! Balance::payout_allowed( (float) $amount, $this->balance( $seller )['available'] ) ) {
			return __( 'Enter an amount above 0 and not more than the available balance.', 'bs-store-marketplace' );
		}
		$payout = new Payout(
			array(
				'id_seller'   => $seller->id(),
				'id_currency' => (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ),
				'amount'      => (float) $amount,
				'date_payout' => $typed['date'],
				'reference'   => mb_substr( $typed['reference'], 0, 64 ),
				'note'        => mb_substr( $typed['note'], 0, 255 ),
				'id_user'     => $user_id,
			)
		);
		if ( array() !== $payout->validate() ) {
			return __( 'Check the date (YYYY-MM-DD) and the reference (no < > ; { }).', 'bs-store-marketplace' );
		}
		if ( ! $payout->save() ) {
			return __( 'The payout could not be saved. Please try again.', 'bs-store-marketplace' );
		}
		$this->mailer->send(
			(string) $seller->get( 'email' ),
			__( 'You have been paid', 'bs-store-marketplace' ),
			array( __( 'We have sent you a payment for your sales.', 'bs-store-marketplace' ) ),
			array(
				__( 'Amount', 'bs-store-marketplace' )    => $this->money( (float) $amount ),
				__( 'Date', 'bs-store-marketplace' )      => (string) $payout->get( 'date_payout' ),
				__( 'Reference', 'bs-store-marketplace' ) => (string) $payout->get( 'reference' ),
			)
		);

		return '';
	}

	/**
	 * An amount in the shop's default currency.
	 *
	 * @param float $amount Amount.
	 */
	public function money( float $amount ): string {
		return OrderPresenter::money( $amount, (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) );
	}

	/**
	 * Emails after an application: to the seller, and to the shop when an admin must approve it.
	 *
	 * @param Seller $seller New seller.
	 */
	private function mail_application( Seller $seller ): void {
		$active = $seller->is_active();
		$this->mailer->send(
			(string) $seller->get( 'email' ),
			$active ? __( 'Your shop is open', 'bs-store-marketplace' ) : __( 'We received your shop application', 'bs-store-marketplace' ),
			array( $active ? __( 'You can add your products now.', 'bs-store-marketplace' ) : __( 'We will check your application and write to you soon.', 'bs-store-marketplace' ) ),
			array( __( 'Shop', 'bs-store-marketplace' ) => (string) $seller->get( 'shop_name' ) ),
			array(
				'url'   => bs_store_links()->page( 'seller' ),
				'label' => __( 'Open my shop', 'bs-store-marketplace' ),
			)
		);
		if ( ! $active ) {
			$this->mailer->send(
				(string) get_option( 'admin_email' ),
				__( 'New seller application', 'bs-store-marketplace' ),
				array( __( 'A customer wants to open a shop on the marketplace.', 'bs-store-marketplace' ) ),
				array(
					__( 'Shop', 'bs-store-marketplace' )  => (string) $seller->get( 'shop_name' ),
					__( 'Email', 'bs-store-marketplace' ) => (string) $seller->get( 'email' ),
				),
				array(
					'url'   => admin_url( 'admin.php?page=bs-store-mp-sellers&id=' . $seller->id() ),
					'label' => __( 'Review the application', 'bs-store-marketplace' ),
				)
			);
		}
	}

	/**
	 * Tells the seller about a new status and why.
	 *
	 * @param Seller $seller Seller.
	 * @param string $status New status.
	 * @param string $reason Reason.
	 */
	private function mail_status( Seller $seller, string $status, string $reason ): void {
		$texts = array(
			SellerRules::ACTIVE    => array( __( 'Your shop is open', 'bs-store-marketplace' ), __( 'Your shop is open: customers can see and buy your products.', 'bs-store-marketplace' ) ),
			SellerRules::REJECTED  => array( __( 'Your shop application was not accepted', 'bs-store-marketplace' ), __( 'We cannot open your shop at this time. You may change your details and apply again.', 'bs-store-marketplace' ) ),
			SellerRules::SUSPENDED => array( __( 'Your shop is suspended', 'bs-store-marketplace' ), __( 'Your shop is suspended: your products are hidden and cannot be bought.', 'bs-store-marketplace' ) ),
		);
		$text  = $texts[ $status ] ?? null;
		if ( null === $text ) {
			return;
		}
		$paragraphs = array( $text[1] );
		if ( '' !== trim( $reason ) ) {
			/* translators: %s: reason written by the shop. */
			$paragraphs[] = sprintf( __( 'Reason: %s', 'bs-store-marketplace' ), $reason );
		}
		$this->mailer->send( (string) $seller->get( 'email' ), $text[0], $paragraphs, array( __( 'Shop', 'bs-store-marketplace' ) => (string) $seller->get( 'shop_name' ) ) );
	}
}
