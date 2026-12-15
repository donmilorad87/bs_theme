<?php
/**
 * Credit slip PDF.
 *
 * Expects $bs_store from Pdf\CreditSlipPdf::data(). Plain text: escaped here.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
<table cellpadding="3" cellspacing="0" width="100%" border="0.2">
	<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
		<td width="15%"><?php esc_html_e( 'Reference', 'bs-store' ); ?></td>
		<td width="37%"><?php esc_html_e( 'Product', 'bs-store' ); ?></td>
		<td width="10%" align="right"><?php esc_html_e( 'Tax rate', 'bs-store' ); ?></td>
		<td width="14%" align="right"><?php esc_html_e( 'Unit price (tax excl.)', 'bs-store' ); ?></td>
		<td width="9%" align="right"><?php esc_html_e( 'Qty', 'bs-store' ); ?></td>
		<td width="15%" align="right"><?php esc_html_e( 'Total (tax excl.)', 'bs-store' ); ?></td>
	</tr>
	<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
		<tr>
			<td width="15%"><?php echo esc_html( $bs_store_row['reference'] ); ?></td>
			<td width="37%"><?php echo esc_html( $bs_store_row['name'] ); ?></td>
			<td width="10%" align="right"><?php echo esc_html( $bs_store_row['tax_rate'] ); ?></td>
			<td width="14%" align="right"><?php echo esc_html( $bs_store_row['unit'] ); ?></td>
			<td width="9%" align="right"><?php echo esc_html( $bs_store_row['quantity'] ); ?></td>
			<td width="15%" align="right"><?php echo esc_html( $bs_store_row['total'] ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>
<br><br>
<?php
require __DIR__ . '/totals.php';
