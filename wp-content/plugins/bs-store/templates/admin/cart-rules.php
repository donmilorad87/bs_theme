<?php
/**
 * Cart rule list.
 *
 * Expects $bs_store: rules (Model\CartRule[]), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartRulesPage;
use BlazingSun\Store\Admin\Ui\StatusIcon;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Cart Rules', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button button-primary" href="<?php echo esc_url( CartRulesPage::url( array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add new cart rule', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'A cart rule takes money off the cart: a voucher customers type in (it has a code), or a discount the cart gets by itself when its conditions are met (no code). Rules with a lower priority number are applied first.', 'bs-store' ); ?></p>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" class="column-primary"><?php esc_html_e( 'Name', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'ID', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Priority', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Code', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity left', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Expires', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rules'] ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'Nothing here yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rules'] as $bs_store_rule ) : ?>
				<?php
				$bs_store_edit   = CartRulesPage::url(
					array(
						'action' => 'edit',
						'id'     => $bs_store_rule->id(),
					)
				);
				$bs_store_to     = (string) $bs_store_rule->get( 'date_to' );
				$bs_store_active = 1 === (int) $bs_store_rule->get( 'active' );
				?>
				<tr>
					<td class="column-primary">
						<strong><a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php echo esc_html( (string) $bs_store_rule->get( 'name' ) ); ?></a></strong>
						<div class="row-actions">
							<span class="edit"><a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a> | </span>
							<span class="delete"><a class="submitdelete" href="<?php echo esc_url( CartRulesPage::action_url( 'delete', $bs_store_rule->id() ) ); ?>" data-bs-store-confirm="<?php esc_attr_e( 'Delete this cart rule? It is also taken out of the carts that hold it.', 'bs-store' ); ?>"><?php esc_html_e( 'Delete', 'bs-store' ); ?></a></span>
						</div>
					</td>
					<td><?php echo esc_html( (string) $bs_store_rule->id() ); ?></td>
					<td><?php echo esc_html( (string) $bs_store_rule->get( 'priority' ) ); ?></td>
					<td><code><?php echo esc_html( (string) $bs_store_rule->get( 'code' ) ); ?></code></td>
					<td><?php echo esc_html( (string) $bs_store_rule->get( 'quantity' ) ); ?></td>
					<td><?php echo esc_html( '' === $bs_store_to || str_starts_with( $bs_store_to, '0000' ) ? '…' : substr( $bs_store_to, 0, 16 ) ); ?></td>
					<td>
						<?php echo StatusIcon::html( $bs_store_active, CartRulesPage::action_url( 'toggle', $bs_store_rule->id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in StatusIcon. ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
