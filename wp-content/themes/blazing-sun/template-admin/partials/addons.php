<?php
/**
 * Blazing Sun Theme → Add-ons: the pages of the active bs-* plugins.
 *
 * Included from AdminMenuSubscriber::render_page(); $this->addons is slug → title.
 *
 * @package BlazingSun
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-admin-section">
	<h2><?php esc_html_e( 'Installed add-ons', 'blazing-sun' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Extra features added by the Blazing Sun plugins. Open one to change its settings.', 'blazing-sun' ); ?></p>
	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Add-on', 'blazing-sun' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Open', 'blazing-sun' ); ?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $this->addons as $bs_addon_slug => $bs_addon_title ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $bs_addon_title ); ?></th>
					<td><a class="button" href="<?php echo esc_url( add_query_arg( 'page', $bs_addon_slug, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Open', 'blazing-sun' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
