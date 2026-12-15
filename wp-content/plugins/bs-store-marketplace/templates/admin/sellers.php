<?php
/**
 * Marketplace → Sellers: the list.
 *
 * Expects $bs_store_mp_view: rows (Seller[]), total, paged, status, statuses, products (callable), url (callable), notice.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_url = $bs_store_mp_view['url'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Sellers', 'bs-store-marketplace' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_mp_view['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_mp_view['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_mp_view['notice']['text'] ); ?></div>
	<?php endif; ?>
	<ul class="subsubsub">
		<li><a href="<?php echo esc_url( $bs_store_mp_url() ); ?>"<?php echo '' === $bs_store_mp_view['status'] ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'bs-store-marketplace' ); ?></a> |</li>
		<?php foreach ( $bs_store_mp_view['statuses'] as $bs_store_mp_key => $bs_store_mp_label ) : ?>
			<li><a href="<?php echo esc_url( $bs_store_mp_url( array( 'status' => $bs_store_mp_key ) ) ); ?>"<?php echo $bs_store_mp_key === $bs_store_mp_view['status'] ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_mp_label ); ?></a><?php echo array_key_last( $bs_store_mp_view['statuses'] ) === $bs_store_mp_key ? '' : ' |'; ?></li>
		<?php endforeach; ?>
	</ul>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Shop', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Contact email', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Products', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Applied', 'bs-store-marketplace' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store_mp_view['rows'] ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No sellers yet.', 'bs-store-marketplace' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store_mp_view['rows'] as $bs_store_mp_seller ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( $bs_store_mp_url( array( 'id' => $bs_store_mp_seller->id() ) ) ); ?>"><?php echo esc_html( (string) $bs_store_mp_seller->get( 'shop_name' ) ); ?></a></strong></td>
					<td><?php echo esc_html( (string) $bs_store_mp_seller->get( 'email' ) ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_view['statuses'][ (string) $bs_store_mp_seller->get( 'status' ) ] ?? (string) $bs_store_mp_seller->get( 'status' ) ); ?></td>
					<td><?php echo esc_html( (string) ( $bs_store_mp_view['products'] )( $bs_store_mp_seller ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $bs_store_mp_seller->get( 'date_add' ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $bs_store_mp_view['total'] > 50 * $bs_store_mp_view['paged'] ) : ?>
		<p><a class="button" href="
		<?php
		echo esc_url(
			$bs_store_mp_url(
				array(
					'status' => $bs_store_mp_view['status'],
					'paged'  => $bs_store_mp_view['paged'] + 1,
				)
			)
		);
		?>
									"><?php esc_html_e( 'Next page', 'bs-store-marketplace' ); ?></a></p>
	<?php endif; ?>
</div>
