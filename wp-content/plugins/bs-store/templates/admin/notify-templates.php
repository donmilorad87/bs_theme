<?php
/**
 * Notifications → Message templates: the list.
 *
 * Expects $bs_store: rows (key => Templates::get()), notice, edit (fn( key ): url).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Ui\Badge;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Message templates', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<div class="bs-admin-section">
		<h2 class="bs-store-list__title"><?php esc_html_e( 'Messages', 'bs-store' ); ?> <?php echo Badge::count( count( $bs_store['rows'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<p class="description"><?php esc_html_e( 'Each message has an email, an SMS and a push version; the channel that delivers it uses its own version. Texts you have not changed follow the shop\'s language files.', 'bs-store' ); ?></p>
		<div class="bs-store-notify__scroll">
			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Message', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Group', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Email subject', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Texts', 'bs-store' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'bs-store' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_store['rows'] as $bs_store_key => $bs_store_row ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( ( $bs_store['edit'] )( $bs_store_key ) ); ?>"><strong><?php echo esc_html( (string) $bs_store_row['label'] ); ?></strong></a><br><code><?php echo esc_html( $bs_store_key ); ?></code></td>
							<td><?php echo esc_html( (string) ( $bs_store_row['group'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) $bs_store_row['subject'] ); ?></td>
							<td><?php echo $bs_store_row['custom'] ? Badge::status( __( 'Changed', 'bs-store' ), '#dbeafe' ) : Badge::status( __( 'Default', 'bs-store' ), '#e5e7eb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></td>
							<td><a class="button" href="<?php echo esc_url( ( $bs_store['edit'] )( $bs_store_key ) ); ?>"><?php esc_html_e( 'Edit', 'bs-store' ); ?><span class="screen-reader-text"> <?php echo esc_html( (string) $bs_store_row['label'] ); ?></span></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
