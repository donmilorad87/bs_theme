<?php
/**
 * Category tree.
 *
 * Expects $bs_store: title, form (CrudScreen that edits one category), tree (id => level_depth… in tree order), rows (id => row), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Controller\AdminController;

defined( 'ABSPATH' ) || exit;

$bs_store_form = $bs_store['form'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['title'] ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button button-primary" href="<?php echo esc_url( AdminController::screen_url( $bs_store_form, array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add new', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Category', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Friendly URL', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Enabled', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['tree'] ) : ?>
				<tr><td colspan="3"><?php esc_html_e( 'Nothing here yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['tree'] as $bs_store_id => $bs_store_node ) : ?>
				<?php
				$bs_store_row    = $bs_store['rows'][ $bs_store_id ];
				$bs_store_active = '1' === (string) $bs_store_row['active'];
				$bs_store_fixed  = 0 === $bs_store_node['level_depth'] || '1' === (string) $bs_store_row['is_root_category'];
				$bs_store_edit   = AdminController::screen_url(
					$bs_store_form,
					array(
						'action' => 'edit',
						'id'     => $bs_store_id,
					)
				);
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( str_repeat( '— ', $bs_store_node['level_depth'] ) . $bs_store_row['name'] ); ?></strong>
						<?php if ( 0 < $bs_store_node['level_depth'] ) : ?>
							<div class="row-actions">
								<span class="edit"><a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a></span>
								<?php if ( ! $bs_store_fixed ) : ?>
									| <span class="delete"><a class="submitdelete" href="<?php echo esc_url( AdminController::action_url( 'delete', $bs_store_form, $bs_store_id ) ); ?>" data-bs-store-confirm="<?php esc_attr_e( 'Delete this category? Its subcategories move up one level.', 'bs-store' ); ?>"><?php esc_html_e( 'Delete', 'bs-store' ); ?></a></span>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $bs_store_row['link_rewrite'] ); ?></td>
					<td>
						<a href="<?php echo esc_url( AdminController::action_url( 'toggle', $bs_store_form, $bs_store_id, array( 'field' => 'active' ) ) ); ?>" class="dashicons dashicons-<?php echo esc_attr( $bs_store_active ? 'yes-alt' : 'dismiss' ); ?>" aria-label="<?php echo esc_attr( $bs_store_active ? __( 'Yes — click to switch off', 'bs-store' ) : __( 'No — click to switch on', 'bs-store' ) ); ?>" title="<?php echo esc_attr( $bs_store_active ? __( 'Yes — click to switch off', 'bs-store' ) : __( 'No — click to switch on', 'bs-store' ) ); ?>"></a>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
