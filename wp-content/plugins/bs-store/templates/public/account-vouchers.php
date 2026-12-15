<?php
/**
 * "My account" vouchers: the shop's offers for this customer and the vouchers made for them.
 *
 * $args: see Service\AccountPages::view() (vouchers).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() === $args['vouchers'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You have no vouchers right now.', 'bs-store' ); ?></p>
<?php else : ?>
	<ul class="bs-store-account__vouchers">
		<?php foreach ( $args['vouchers'] as $bs_store_voucher ) : ?>
			<li class="bs-store-card-box">
				<h2 class="bs-store-account__address-title"><?php echo esc_html( $bs_store_voucher['name'] ); ?></h2>
				<?php if ( '' !== $bs_store_voucher['code'] ) : ?>
					<p><?php esc_html_e( 'Code:', 'bs-store' ); ?> <strong class="bs-store-code"><?php echo esc_html( $bs_store_voucher['code'] ); ?></strong></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Applied to your cart by itself.', 'bs-store' ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $bs_store_voucher['description'] ) : ?>
					<p><?php echo esc_html( $bs_store_voucher['description'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $bs_store_voucher['date_to'] ) : ?>
					<?php /* translators: %s: date. */ ?>
					<p class="bs-store-field__help"><?php echo esc_html( sprintf( __( 'Valid until %s', 'bs-store' ), $bs_store_voucher['date_to'] ) ); ?></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
