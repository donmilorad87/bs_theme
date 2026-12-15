<?php
/**
 * Catalog price rule list.
 *
 * Expects $bs_store: rules (Model\SpecificPriceRule[]), fields (editor field specs, for the labels of ids), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CatalogPriceRulesPage;
use BlazingSun\Store\Admin\Screens;

defined( 'ABSPATH' ) || exit;

$bs_store_labels = array();
foreach ( array( 'id_currency', 'id_country', 'id_group' ) as $bs_store_field ) {
	$bs_store_labels[ $bs_store_field ] = Screens::options( $bs_store['fields'][ $bs_store_field ] );
}
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Catalog Price Rules', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button button-primary" href="<?php echo esc_url( CatalogPriceRulesPage::url( array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add new catalog price rule', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'A catalog price rule lowers the price of many products at once, for example 10 % off one brand for one customer group. A price set on a product itself wins over a rule.', 'bs-store' ); ?></p>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Name', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Currency', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Country', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Customer group', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'From quantity', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Discount', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Dates', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rules'] ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'Nothing here yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rules'] as $bs_store_rule ) : ?>
				<?php
				$bs_store_edit  = CatalogPriceRulesPage::url(
					array(
						'action' => 'edit',
						'id'     => $bs_store_rule->id(),
					)
				);
				$bs_store_dates = array();
				foreach ( array( 'from', 'to' ) as $bs_store_field ) {
					$bs_store_date                     = (string) $bs_store_rule->get( $bs_store_field );
					$bs_store_dates[ $bs_store_field ] = '' === $bs_store_date || str_starts_with( $bs_store_date, '0000' ) ? '…' : substr( $bs_store_date, 0, 16 );
				}
				$bs_store_discount = 'percentage' === $bs_store_rule->get( 'reduction_type' )
					? (float) $bs_store_rule->get( 'reduction' ) . ' %'
					: (string) (float) $bs_store_rule->get( 'reduction' );
				?>
				<tr>
					<td>
						<strong><a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php echo esc_html( (string) $bs_store_rule->get( 'name' ) ); ?></a></strong>
						<div class="row-actions">
							<span class="edit"><a href="<?php echo esc_url( $bs_store_edit ); ?>"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a> | </span>
							<span class="delete"><a class="submitdelete" href="<?php echo esc_url( CatalogPriceRulesPage::delete_url( $bs_store_rule->id() ) ); ?>" data-bs-store-confirm="<?php esc_attr_e( 'Delete this rule and the prices it gave?', 'bs-store' ); ?>"><?php esc_html_e( 'Delete', 'bs-store' ); ?></a></span>
						</div>
					</td>
					<?php foreach ( $bs_store_labels as $bs_store_field => $bs_store_options ) : ?>
						<td><?php echo esc_html( $bs_store_options[ (int) $bs_store_rule->get( $bs_store_field ) ] ?? '' ); ?></td>
					<?php endforeach; ?>
					<td><?php echo esc_html( (string) $bs_store_rule->get( 'from_quantity' ) ); ?></td>
					<td>
						<?php echo esc_html( $bs_store_discount ); ?>
						<?php if ( (float) $bs_store_rule->get( 'price' ) >= 0 ) : ?>
							<br><?php /* translators: %s: fixed price. */ echo esc_html( sprintf( __( 'Fixed price %s', 'bs-store' ), (string) (float) $bs_store_rule->get( 'price' ) ) ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $bs_store_dates['from'] . ' – ' . $bs_store_dates['to'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
