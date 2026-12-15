<?php
/**
 * Marketplace → Sellers → one seller: details, balance, status change with a reason, own commission.
 *
 * Expects $bs_store_mp_view: seller, statuses, actions, balance (formatted), products, country, customer, shop_url,
 * back, products_url, default, notice, flash.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_seller  = $bs_store_mp_view['seller'];
$bs_store_mp_actions = array(
	'approve'   => __( 'Approve: open the shop', 'bs-store-marketplace' ),
	'reject'    => __( 'Reject the application', 'bs-store-marketplace' ),
	'suspend'   => __( 'Suspend: hide the shop and its products', 'bs-store-marketplace' ),
	'reinstate' => __( 'Reopen the shop', 'bs-store-marketplace' ),
);
$bs_store_mp_rows    = array(
	__( 'Status', 'bs-store-marketplace' )            => $bs_store_mp_view['statuses'][ (string) $bs_store_mp_seller->get( 'status' ) ] ?? '',
	__( 'Shop address', 'bs-store-marketplace' )      => (string) $bs_store_mp_seller->get( 'slug' ),
	__( 'Contact email', 'bs-store-marketplace' )     => (string) $bs_store_mp_seller->get( 'email' ),
	__( 'Phone', 'bs-store-marketplace' )             => (string) $bs_store_mp_seller->get( 'phone' ),
	__( 'Address', 'bs-store-marketplace' )           => trim( $bs_store_mp_seller->get( 'address' ) . ', ' . $bs_store_mp_seller->get( 'postcode' ) . ' ' . $bs_store_mp_seller->get( 'city' ) . ', ' . $bs_store_mp_view['country'], ', ' ),
	__( 'Paid by', 'bs-store-marketplace' )           => 'paypal' === $bs_store_mp_seller->get( 'payout_method' ) ? __( 'PayPal', 'bs-store-marketplace' ) : __( 'Bank transfer', 'bs-store-marketplace' ),
	__( 'Payout details', 'bs-store-marketplace' )    => (string) $bs_store_mp_seller->get( 'payout_details' ),
	__( 'Last reason given', 'bs-store-marketplace' ) => (string) $bs_store_mp_seller->get( 'status_reason' ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( (string) $bs_store_mp_seller->get( 'shop_name' ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( $bs_store_mp_view['back'] ); ?>"><?php esc_html_e( 'All sellers', 'bs-store-marketplace' ); ?></a>
			<?php if ( 'active' === $bs_store_mp_seller->get( 'status' ) ) : ?>
				<a class="button" href="<?php echo esc_url( $bs_store_mp_view['shop_url'] ); ?>"><?php esc_html_e( 'View the shop', 'bs-store-marketplace' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_mp_view['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_mp_view['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_mp_view['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Shop', 'bs-store-marketplace' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $bs_store_mp_rows as $bs_store_mp_label => $bs_store_mp_value ) : ?>
				<tr><th scope="row"><?php echo esc_html( $bs_store_mp_label ); ?></th><td><?php echo nl2br( esc_html( $bs_store_mp_value ) ); ?></td></tr>
			<?php endforeach; ?>
			<tr><th scope="row"><?php esc_html_e( 'Description', 'bs-store-marketplace' ); ?></th><td><?php echo wp_kses_post( (string) $bs_store_mp_seller->get( 'description' ) ); ?></td></tr>
		</table>
		<p>
			<a href="<?php echo esc_url( $bs_store_mp_view['customer'] ); ?>"><?php esc_html_e( 'Customer account', 'bs-store-marketplace' ); ?></a> ·
			<a href="<?php echo esc_url( $bs_store_mp_view['products_url'] ); ?>">
				<?php
				/* translators: %d: number of products. */
				echo esc_html( sprintf( _n( '%d product', '%d products', (int) $bs_store_mp_view['products'], 'bs-store-marketplace' ), (int) $bs_store_mp_view['products'] ) );
				?>
			</a>
		</p>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Balance', 'bs-store-marketplace' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Waiting (orders not settled yet)', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_view['balance']['pending'] ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Available to pay out', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_view['balance']['available'] ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Paid so far', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_view['balance']['paid'] ); ?></td></tr>
		</table>
	</div>

	<?php if ( array() !== $bs_store_mp_view['actions'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Change the status', 'bs-store-marketplace' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_mp_seller_status">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_mp_seller->id() ); ?>">
				<?php wp_nonce_field( 'bs_store_mp_seller_' . $bs_store_mp_seller->id() ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'New status', 'bs-store-marketplace' ); ?></legend>
					<?php foreach ( $bs_store_mp_view['actions'] as $bs_store_mp_index => $bs_store_mp_action ) : ?>
						<?php if ( isset( $bs_store_mp_actions[ $bs_store_mp_action ] ) ) : ?>
							<p><label><input type="radio" name="seller_action" value="<?php echo esc_attr( $bs_store_mp_action ); ?>" <?php checked( 0, $bs_store_mp_index ); ?>> <?php echo esc_html( $bs_store_mp_actions[ $bs_store_mp_action ] ); ?></label></p>
						<?php endif; ?>
					<?php endforeach; ?>
				</fieldset>
				<p>
					<label for="bs-mp-reason"><?php esc_html_e( 'Reason (emailed to the seller)', 'bs-store-marketplace' ); ?></label><br>
					<textarea id="bs-mp-reason" name="reason" rows="3" class="large-text"></textarea>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Change the status', 'bs-store-marketplace' ); ?></button></p>
			</form>
		</div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Commission', 'bs-store-marketplace' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_mp_seller_commission">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_mp_seller->id() ); ?>">
			<?php wp_nonce_field( 'bs_store_mp_seller_' . $bs_store_mp_seller->id() ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-mp-commission"><?php esc_html_e( 'This seller\'s commission (%)', 'bs-store-marketplace' ); ?></label></th>
					<td>
						<input type="text" id="bs-mp-commission" name="commission" class="small-text" value="<?php echo esc_attr( (string) $bs_store_mp_seller->get( 'commission' ) ); ?>">
						<?php /* translators: %s: default commission percentage. */ ?>
						<p class="description"><?php echo esc_html( sprintf( __( 'Leave empty to use the category\'s commission or the default (%s %%). Applies to orders placed from now on.', 'bs-store-marketplace' ), $bs_store_mp_view['default'] ) ); ?></p>
					</td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store-marketplace' ); ?></button></p>
		</form>
	</div>
</div>
