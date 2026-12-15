<?php
/**
 * Carrier list.
 *
 * Expects $bs_store: carriers (Model\Carrier[] in position order), default (id of the default carrier), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CarrierPage;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\RowMenu;
use BlazingSun\Store\Admin\Ui\StatusIcon;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Service\ShippingCalculator;

defined( 'ABSPATH' ) || exit;

$bs_store_billing = array(
	ShippingCalculator::METHOD_WEIGHT => __( 'By weight', 'bs-store' ),
	ShippingCalculator::METHOD_PRICE  => __( 'By price', 'bs-store' ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Carriers', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Add new carrier', 'bs-store' ), CarrierPage::url( array( 'action' => 'new' ) ), 'plus-alt2', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<section class="bs-admin-section" aria-labelledby="bs-store-carriers-title">
		<h2 class="bs-store-list__title" id="bs-store-carriers-title"><?php esc_html_e( 'Carriers', 'bs-store' ); ?> <?php echo Badge::count( count( $bs_store['carriers'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<div class="bs-store-scroll">
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'ID', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Logo', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Carrier', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Transit time', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Free shipping', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Position', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Enabled', 'bs-store' ); ?></th>
					<th scope="col" class="column-bs_actions"><?php esc_html_e( 'Actions', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['carriers'] ) : ?>
					<tr><td colspan="9"><?php echo EmptyState::html( __( 'No carrier yet: customers cannot choose a delivery.', 'bs-store' ), Toolbar::button( __( 'Add new carrier', 'bs-store' ), CarrierPage::url( array( 'action' => 'new' ) ), 'plus-alt2', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState and Toolbar. ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['carriers'] as $bs_store_carrier ) : ?>
					<?php
					$bs_store_edit = CarrierPage::url(
						array(
							'action' => 'edit',
							'id'     => $bs_store_carrier->id(),
						)
					);
					$bs_store_name = (string) $bs_store_carrier->get( 'name' );
					$bs_store_free = 1 === $bs_store_carrier->get( 'is_free' );
					?>
					<tr>
						<td><?php echo esc_html( (string) $bs_store_carrier->id() ); ?></td>
						<td><?php echo wp_kses_post( (int) $bs_store_carrier->get( 'logo' ) > 0 ? wp_get_attachment_image( (int) $bs_store_carrier->get( 'logo' ), array( 48, 48 ), false, array( 'class' => 'bs-store-thumb' ) ) : '—' ); ?></td>
						<td>
							<a class="row-title" href="<?php echo esc_url( $bs_store_edit ); ?>"><?php echo esc_html( $bs_store_name ); ?></a>
							<?php if ( $bs_store_carrier->id() === $bs_store['default'] ) : ?>
								<span class="bs-admin-pill bs-admin-pill--primary"><?php esc_html_e( 'Default', 'bs-store' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $bs_store_carrier->get( 'delay' ) ); ?></td>
						<td><?php echo esc_html( $bs_store_free ? __( 'Free', 'bs-store' ) : ( $bs_store_billing[ $bs_store_carrier->get( 'shipping_method' ) ] ?? $bs_store_billing[ ShippingCalculator::METHOD_PRICE ] ) ); ?></td>
						<td><?php echo StatusIcon::html( $bs_store_free ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in StatusIcon. ?></td>
						<td><?php echo esc_html( (string) $bs_store_carrier->get( 'position' ) ); ?></td>
						<td><?php echo StatusIcon::html( 1 === $bs_store_carrier->get( 'active' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in StatusIcon. ?></td>
						<td class="column-bs_actions">
							<?php
							$bs_store_menu = RowMenu::html(
								$bs_store_edit,
								array(
									'delete' => sprintf(
										'<a class="submitdelete" href="%s" data-bs-store-confirm="%s">%s</a>',
										esc_url( CarrierPage::delete_url( $bs_store_carrier->id() ) ),
										esc_attr__( 'Delete this carrier?', 'bs-store' ),
										esc_html__( 'Delete', 'bs-store' )
									),
								),
								$bs_store_name
							);
							echo $bs_store_menu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in RowMenu.
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	</section>
</div>
