<?php
/**
 * Forms of the seller dashboard (admin-post.php): apply, shop profile, product save / delete, mark shipped.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Controller;

use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\MediaUploads;
use BlazingSun\StoreMarketplace\Service\SellerAccess;

/**
 * Every handler: signed in, nonce, the user's own seller, objects only through SellerAccess (another seller's id is
 * "not found"). Sellers are ordinary users: nothing here needs or gives a wp-admin capability.
 */
final class SellerFormsController {

	/** Nonce action of the dashboard forms. */
	public const NONCE = 'bs_store_mp_form';

	/** Option prefix of a form sent back with errors (an option: transients do not survive between requests here). */
	private const FORM_OPTION = 'bs_store_mp_form_';

	/**
	 * Constructor.
	 *
	 * @param Marketplace $market Marketplace services.
	 */
	public function __construct( private readonly Marketplace $market ) {}

	/**
	 * Hooks the handlers (signed-in users only: there is no admin_post_nopriv_ handler).
	 */
	public function register(): void {
		foreach ( array( 'apply', 'profile', 'product_save', 'product_delete', 'ship' ) as $form ) {
			add_action( 'admin_post_bs_store_mp_' . $form, array( $this, 'handle_' . $form ) );
		}
	}

	/**
	 * Apply for a shop.
	 */
	public function handle_apply(): void {
		$input  = $this->guard();
		$result = $this->market->sellers->apply( get_current_user_id(), $input, $this->uploads() );
		$this->finish( array() === $result['errors'] ? 'applied' : '', $result['errors'], $input, 'seller' );
	}

	/**
	 * Save the shop profile.
	 */
	public function handle_profile(): void {
		$input  = $this->guard();
		$seller = $this->seller();
		$errors = $this->market->sellers->save_profile( $seller, $input, $this->uploads() );
		$this->finish( array() === $errors ? 'saved' : '', $errors, $input, 'seller/profile' );
	}

	/**
	 * Save a product (new, or one of the seller's own).
	 */
	public function handle_product_save(): void {
		$input  = $this->guard();
		$seller = $this->seller( true );
		$id     = absint( $input['id'] ?? 0 );
		$owned  = $id > 0 ? SellerAccess::product( $seller, $id ) : null;
		if ( $id > 0 && null === $owned ) {
			$this->deny();
		}
		$result = $this->market->products->save( $seller, $owned, $input, MediaUploads::files( $_FILES['images'] ?? null ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); uploads are checked by MediaUploads (size, type from the content).
		$back   = add_query_arg( 'id', $result['id'], bs_store_links()->page( 'seller/product' ) );
		if ( 0 === $result['id'] ) {
			$back = bs_store_links()->page( 'seller/product' );
		}
		$this->finish( array() === $result['errors'] ? 'saved' : '', $result['errors'], $input, $back );
	}

	/**
	 * Delete one of the seller's products (switched off instead when it was ordered).
	 */
	public function handle_product_delete(): void {
		$input  = $this->guard();
		$seller = $this->seller( true );
		$owned  = SellerAccess::product( $seller, absint( $input['id'] ?? 0 ) );
		if ( null === $owned ) {
			$this->deny();
		}
		$done = $this->market->products->remove( $seller, $owned );
		$this->finish( 'failed' === $done ? '' : $done, 'failed' === $done ? array( 'form' => __( 'The product could not be removed. Please try again.', 'bs-store-marketplace' ) ) : array(), array(), 'seller/products' );
	}

	/**
	 * Mark the seller's part of an order shipped.
	 */
	public function handle_ship(): void {
		$input  = $this->guard();
		$seller = $this->seller( true );
		$id     = absint( $input['id_order'] ?? 0 );
		$part   = SellerAccess::order( $seller, $id );
		if ( null === $part ) {
			$this->deny();
		}
		$error = $this->market->orders->ship( $part, sanitize_text_field( (string) ( $input['tracking'] ?? '' ) ) );
		$this->finish( '' === $error ? 'shipped' : '', '' === $error ? array() : array( 'tracking' => $error ), $input, add_query_arg( 'id', $id, bs_store_links()->page( 'seller/order' ) ) );
	}

	/**
	 * Signed in and a valid nonce; returns the posted form (unslashed; each field is sanitised by its reader).
	 * Also used by the exchange forms (Exchange\ExchangeController).
	 *
	 * @return array<string,mixed>
	 */
	public static function guard(): array {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( bs_store_links()->my_account() );
			exit;
		}
		check_admin_referer( self::NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; every field is sanitised where it is read (SellerInput, ProductInput).
		return wp_unslash( $_POST );
	}

	/**
	 * The signed-in user's seller; stops with 403 when there is none, or when $selling and the shop is not open.
	 *
	 * @param bool $selling Whether the action needs an open shop.
	 */
	private function seller( bool $selling = false ): Seller {
		$seller = Seller::for_user( get_current_user_id() );
		if ( null === $seller || ( $selling && ! SellerAccess::may_sell( $seller ) ) ) {
			wp_die( esc_html__( 'Your shop cannot do this now.', 'bs-store-marketplace' ), '', array( 'response' => 403 ) );
		}

		return $seller;
	}

	/**
	 * Another seller's (or a missing) object: the same answer as for one that does not exist.
	 */
	public static function deny(): never {
		wp_die( esc_html__( 'This cannot be found in your shop.', 'bs-store-marketplace' ), '', array( 'response' => 404 ) );
	}

	/**
	 * Logo and banner uploads.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function uploads(): array {
		return array(
			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); uploads are checked by MediaUploads (size, type from the content).
			'logo'   => MediaUploads::files( $_FILES['logo'] ?? null ),
			'banner' => MediaUploads::files( $_FILES['banner'] ?? null ),
			// phpcs:enable
		);
	}

	/**
	 * Goes back to a dashboard page; with errors the posted values come back too (once).
	 *
	 * @param string               $notice Notice code ('' with errors).
	 * @param array<string,string> $errors Errors by field.
	 * @param array<string,mixed>  $input  Posted form.
	 * @param string               $where  Dashboard path or full address.
	 */
	public static function finish( string $notice, array $errors, array $input, string $where ): never {
		$url = str_starts_with( $where, 'http' ) ? $where : bs_store_links()->page( $where );
		if ( array() !== $errors ) {
			unset( $input['_wpnonce'], $input['_wp_http_referer'], $input['action'] );
			update_option(
				self::FORM_OPTION . get_current_user_id(),
				array(
					'errors' => $errors,
					'values' => $input,
				),
				false
			);
			$notice = 'failed';
		}
		wp_safe_redirect( add_query_arg( 'bs_mp_notice', $notice, $url ) );
		exit;
	}

	/**
	 * The form a user sent back with errors, once.
	 *
	 * @param int $user_id User.
	 * @return array{errors:array<string,string>,values:array<string,mixed>}
	 */
	public static function take_form( int $user_id ): array {
		$empty = array(
			'errors' => array(),
			'values' => array(),
		);
		if ( $user_id <= 0 ) {
			return $empty;
		}
		$form = get_option( self::FORM_OPTION . $user_id, null );
		if ( null === $form ) {
			return $empty;
		}
		delete_option( self::FORM_OPTION . $user_id );

		return is_array( $form ) ? $form + $empty : $empty;
	}

	/**
	 * Notice code of the page (one of a fixed list).
	 */
	public static function notice(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of the fixed messages.
		$code = isset( $_GET['bs_mp_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_mp_notice'] ) ) : '';

		return in_array( $code, array( 'applied', 'saved', 'deleted', 'disabled', 'shipped', 'failed', 'offered', 'done' ), true ) ? $code : '';
	}
}
