<?php
/**
 * Marketplace → Seller products: list and moderation queue.
 *
 * Expects $bs_store_mp_view: rows (owned, name, live, seller, edit), total, paged, status, seller, statuses,
 * moderation, url (callable), notice.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_url  = $bs_store_mp_view['url'];
$bs_store_mp_here = $bs_store_mp_url(
	array_filter(
		array(
			'status' => $bs_store_mp_view['status'],
			'seller' => $bs_store_mp_view['seller'],
		)
	)
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Seller products', 'bs-store-marketplace' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_mp_view['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_mp_view['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_mp_view['notice']['text'] ); ?></div>
	<?php endif; ?>
	<p class="description">
		<?php
		echo esc_html(
			$bs_store_mp_view['moderation']
				? __( 'New products of sellers are shown only after you approve them.', 'bs-store-marketplace' )
				: __( 'Checking new products is off (Marketplace → Settings): sellers\' products are shown as soon as they switch them on. You can still reject one here.', 'bs-store-marketplace' )
		);
		?>
	</p>
	<ul class="subsubsub">
		<li><a href="<?php echo esc_url( $bs_store_mp_url( array_filter( array( 'seller' => $bs_store_mp_view['seller'] ) ) ) ); ?>"<?php echo '' === $bs_store_mp_view['status'] ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'bs-store-marketplace' ); ?></a> |</li>
		<?php foreach ( $bs_store_mp_view['statuses'] as $bs_store_mp_key => $bs_store_mp_label ) : ?>
			<li><a href="
			<?php
			echo esc_url(
				$bs_store_mp_url(
					array_filter(
						array(
							'status' => $bs_store_mp_key,
							'seller' => $bs_store_mp_view['seller'],
						)
					)
				)
			);
			?>
							"<?php echo $bs_store_mp_key === $bs_store_mp_view['status'] ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_mp_label ); ?></a><?php echo array_key_last( $bs_store_mp_view['statuses'] ) === $bs_store_mp_key ? '' : ' |'; ?></li>
		<?php endforeach; ?>
	</ul>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Approval', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Shown in the shop', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Approve or reject', 'bs-store-marketplace' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store_mp_view['rows'] ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No products here.', 'bs-store-marketplace' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store_mp_view['rows'] as $bs_store_mp_row ) : ?>
				<?php $bs_store_mp_owned = $bs_store_mp_row['owned']; ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( $bs_store_mp_row['edit'] ); ?>"><?php echo esc_html( $bs_store_mp_row['name'] ); ?></a></strong></td>
					<td><?php echo esc_html( $bs_store_mp_row['seller'] ); ?></td>
					<td>
						<?php echo esc_html( $bs_store_mp_view['statuses'][ (string) $bs_store_mp_owned->get( 'status' ) ] ?? '' ); ?>
						<?php if ( '' !== (string) $bs_store_mp_owned->get( 'status_reason' ) ) : ?>
							<br><small><?php echo esc_html( (string) $bs_store_mp_owned->get( 'status_reason' ) ); ?></small>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $bs_store_mp_row['live'] ? __( 'Yes', 'bs-store-marketplace' ) : __( 'No', 'bs-store-marketplace' ) ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-mp-moderate">
							<input type="hidden" name="action" value="bs_store_mp_product_status">
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_mp_owned->id() ); ?>">
							<input type="hidden" name="back" value="<?php echo esc_url( $bs_store_mp_here ); ?>">
							<?php wp_nonce_field( 'bs_store_mp_product_' . $bs_store_mp_owned->id() ); ?>
							<label class="screen-reader-text" for="bs-mp-reason-<?php echo esc_attr( (string) $bs_store_mp_owned->id() ); ?>"><?php esc_html_e( 'Reason for a rejection (emailed to the seller)', 'bs-store-marketplace' ); ?></label>
							<input type="text" id="bs-mp-reason-<?php echo esc_attr( (string) $bs_store_mp_owned->id() ); ?>" name="reason" placeholder="<?php esc_attr_e( 'Reason for a rejection', 'bs-store-marketplace' ); ?>">
							<button type="submit" name="status" value="approved" class="button button-primary"><?php esc_html_e( 'Approve', 'bs-store-marketplace' ); ?></button>
							<button type="submit" name="status" value="rejected" class="button"><?php esc_html_e( 'Reject', 'bs-store-marketplace' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $bs_store_mp_view['total'] > 50 * $bs_store_mp_view['paged'] ) : ?>
		<p><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $bs_store_mp_view['paged'] + 1, $bs_store_mp_here ) ); ?>"><?php esc_html_e( 'Next page', 'bs-store-marketplace' ); ?></a></p>
	<?php endif; ?>
</div>
