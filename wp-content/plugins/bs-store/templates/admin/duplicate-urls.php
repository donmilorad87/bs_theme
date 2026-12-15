<?php
/**
 * Preferences → Duplicate URLs: groups of pages sharing one store address.
 *
 * Expects $bs_store: groups (DuplicateUrlFinder::find(), the page visitors see first), home (store home URL with a
 * trailing slash), base, labels (entity => name), edit (callable entity, id => edit URL), seo (SEO & URLs screen).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Duplicate URLs', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<p>
		<?php esc_html_e( 'Two pages with the same address cannot both be reached: visitors and search engines only ever see the first one. Give the others their own friendly URL, or change the address patterns.', 'bs-store' ); ?>
		<a href="<?php echo esc_url( $bs_store['seo'] ); ?>"><?php esc_html_e( 'SEO & URLs', 'bs-store' ); ?></a>
	</p>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Addresses used more than once', 'bs-store' ); ?> <?php echo Badge::count( count( $bs_store['groups'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Badge escapes its markup. ?></h2>
		<?php if ( array() === $bs_store['groups'] ) : ?>
			<?php echo EmptyState::html( __( 'Every store page has its own address.', 'bs-store' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- EmptyState escapes its markup. ?>
		<?php else : ?>
			<div class="bs-store-scroll">
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Address', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Kind', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Name', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Shown to visitors', 'bs-store' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_store['groups'] as $bs_store_group ) : ?>
							<?php foreach ( $bs_store_group as $bs_store_index => $bs_store_page ) : ?>
								<?php $bs_store_edit = ( $bs_store['edit'] )( $bs_store_page['entity'], $bs_store_page['id'] ); ?>
								<tr>
									<?php if ( 0 === $bs_store_index ) : ?>
										<th scope="rowgroup" rowspan="<?php echo esc_attr( (string) count( $bs_store_group ) ); ?>">
											<code><?php echo esc_html( '/' . $bs_store['base'] . '/' . $bs_store_page['path'] ); ?></code>
										</th>
									<?php endif; ?>
									<td><?php echo esc_html( $bs_store['labels'][ $bs_store_page['entity'] ] ?? $bs_store_page['entity'] ); ?></td>
									<td>
										<?php if ( '' !== $bs_store_edit ) : ?>
											<a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php echo esc_html( wp_strip_all_tags( $bs_store_page['name'] ) ); ?></a>
											<?php if ( $bs_store_page['id'] > 0 ) : ?>
												<span class="description">#<?php echo esc_html( (string) $bs_store_page['id'] ); ?></span>
											<?php endif; ?>
										<?php else : ?>
											<?php echo esc_html( $bs_store_page['name'] ); ?>
										<?php endif; ?>
									</td>
									<td><?php echo 0 === $bs_store_index ? esc_html__( 'Yes', 'bs-store' ) : esc_html__( 'No, hidden', 'bs-store' ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
</div>
