<?php
/**
 * "My account" addresses.
 *
 * $args: see Service\AccountPages::view() (addresses, form).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<p><a class="bs-store-button" href="<?php echo esc_url( bs_store_links()->my_account( 'address' ) ); ?>"><?php esc_html_e( 'Add an address', 'bs-store' ); ?></a></p>
<?php if ( array() === $args['addresses'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You have no saved addresses yet.', 'bs-store' ); ?></p>
<?php else : ?>
	<ul class="bs-store-account__addresses">
		<?php foreach ( $args['addresses'] as $bs_store_address ) : ?>
			<li class="bs-store-card-box">
				<h2 class="bs-store-account__address-title"><?php echo esc_html( $bs_store_address['alias'] ); ?></h2>
				<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store_address['lines'] ) ), array( 'br' => array() ) ); ?></address>
				<p class="bs-store-account__actions">
					<?php /* translators: %s: address name. */ ?>
					<a href="<?php echo esc_url( $bs_store_address['edit'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Edit %s', 'bs-store' ), $bs_store_address['alias'] ) ); ?>"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a>
				</p>
				<form method="post" class="bs-store-form bs-store-inline-form" data-bs-store-form="account/address_delete" data-bs-store-confirm="<?php esc_attr_e( 'Delete this address?', 'bs-store' ); ?>">
					<?php
					bs_store_template_part(
						'form-hidden',
						array(
							'action' => 'address_delete',
							'form'   => $args['form'],
						)
					);
					?>
					<input type="hidden" name="id_address" value="<?php echo esc_attr( (string) $bs_store_address['id_address'] ); ?>">
					<?php /* translators: %s: address name. */ ?>
					<button type="submit" class="bs-store-line__remove" aria-label="<?php echo esc_attr( sprintf( __( 'Delete %s', 'bs-store' ), $bs_store_address['alias'] ) ); ?>"><?php esc_html_e( 'Delete', 'bs-store' ); ?></button>
				</form>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
