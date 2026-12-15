<?php
/**
 * Catalog monitoring page.
 *
 * Expects $bs_store: lists (key => title, rows, total, paged, pages), limit (highest count shown).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CategoriesPage;
use BlazingSun\Store\Admin\Pages\ProductPage;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Monitoring', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Categories and products that may need your attention. Click a name to fix it.', 'bs-store' ); ?></p>

	<?php foreach ( $bs_store['lists'] as $bs_store_key => $bs_store_list ) : ?>
		<section class="bs-admin-section" id="<?php echo esc_attr( 'bs-store-monitor-' . $bs_store_key ); ?>">
			<h2>
				<?php echo esc_html( $bs_store_list['title'] ); ?>
				<span class="count">(<?php echo esc_html( $bs_store_list['total'] >= $bs_store['limit'] ? $bs_store['limit'] . '+' : (string) $bs_store_list['total'] ); ?>)</span>
			</h2>
			<?php if ( array() === $bs_store_list['rows'] ) : ?>
				<p><?php esc_html_e( 'Nothing here. Well done.', 'bs-store' ); ?></p>
				<?php continue; ?>
			<?php endif; ?>
			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'ID', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reference', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Name', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_store_list['rows'] as $bs_store_row ) : ?>
						<?php
						$bs_store_edit = 'empty_categories' === $bs_store_key
							? add_query_arg(
								array(
									'page'   => CategoriesPage::FORM_SLUG,
									'action' => 'edit',
									'id'     => $bs_store_row['id'],
								),
								admin_url( 'admin.php' )
							)
							: ProductPage::url(
								array(
									'action' => 'edit',
									'id'     => $bs_store_row['id'],
								)
							);
						?>
						<tr>
							<td><?php echo esc_html( (string) $bs_store_row['id'] ); ?></td>
							<td><?php echo esc_html( $bs_store_row['reference'] ); ?></td>
							<td><a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php echo esc_html( '' !== $bs_store_row['name'] ? $bs_store_row['name'] : __( '(no name)', 'bs-store' ) ); ?></a></td>
							<td><?php echo 1 === $bs_store_row['active'] ? esc_html__( 'Enabled', 'bs-store' ) : esc_html__( 'Disabled', 'bs-store' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $bs_store_list['pages'] > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							(string) paginate_links(
								array(
									'base'    => add_query_arg( 'paged_' . $bs_store_key, '%#%' ) . '#bs-store-monitor-' . $bs_store_key,
									'format'  => '',
									'current' => $bs_store_list['paged'],
									'total'   => $bs_store_list['pages'],
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
