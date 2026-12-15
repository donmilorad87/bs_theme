<?php
/**
 * Invoice PDF.
 *
 * Expects $bs_store from Pdf\InvoicePdf::data(). Plain text: escaped here.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
<table cellpadding="3" cellspacing="0" width="100%" border="0.2">
	<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
		<td width="<?php echo $bs_store['images'] ? '12%' : '14%'; ?>"><?php esc_html_e( 'Reference', 'bs-store' ); ?></td>
		<?php if ( $bs_store['images'] ) : ?>
			<td width="8%"></td>
		<?php endif; ?>
		<td width="<?php echo $bs_store['images'] ? '28%' : '34%'; ?>"><?php esc_html_e( 'Product', 'bs-store' ); ?></td>
		<td width="9%" align="right"><?php esc_html_e( 'Tax rate', 'bs-store' ); ?></td>
		<td width="12%" align="right"><?php esc_html_e( 'Base price (tax excl.)', 'bs-store' ); ?></td>
		<td width="12%" align="right"><?php esc_html_e( 'Unit price (tax excl.)', 'bs-store' ); ?></td>
		<td width="7%" align="right"><?php esc_html_e( 'Qty', 'bs-store' ); ?></td>
		<td width="12%" align="right"><?php esc_html_e( 'Total (tax excl.)', 'bs-store' ); ?></td>
	</tr>
	<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
		<tr>
			<td width="<?php echo $bs_store['images'] ? '12%' : '14%'; ?>"><?php echo esc_html( $bs_store_row['reference'] ); ?></td>
			<?php if ( $bs_store['images'] ) : ?>
				<td width="8%">
				<?php
				if ( '' !== $bs_store_row['image'] ) :
					?>
					<img src="<?php echo esc_attr( $bs_store_row['image'] ); ?>" width="30"><?php endif; ?></td>
			<?php endif; ?>
			<td width="<?php echo $bs_store['images'] ? '28%' : '34%'; ?>"><?php echo esc_html( $bs_store_row['name'] ); ?></td>
			<td width="9%" align="right"><?php echo esc_html( $bs_store_row['tax_rate'] ); ?></td>
			<td width="12%" align="right"><?php echo esc_html( $bs_store_row['base'] ); ?></td>
			<td width="12%" align="right"><?php echo esc_html( $bs_store_row['unit'] ); ?></td>
			<td width="7%" align="right"><?php echo esc_html( $bs_store_row['quantity'] ); ?></td>
			<td width="12%" align="right"><?php echo esc_html( $bs_store_row['total'] ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>
<br><br>
<?php require __DIR__ . '/totals.php'; ?>
<br><br>
<?php if ( array() !== $bs_store['payments'] ) : ?>
	<table cellpadding="3" cellspacing="0" width="55%" border="0.2">
		<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
			<td><?php esc_html_e( 'Payment method', 'bs-store' ); ?></td>
			<td><?php esc_html_e( 'Date', 'bs-store' ); ?></td>
			<td align="right"><?php esc_html_e( 'Amount', 'bs-store' ); ?></td>
		</tr>
		<?php foreach ( $bs_store['payments'] as $bs_store_payment ) : ?>
			<tr>
				<td><?php echo esc_html( $bs_store_payment['method'] ); ?></td>
				<td><?php echo esc_html( $bs_store_payment['date'] ); ?></td>
				<td align="right"><?php echo esc_html( $bs_store_payment['amount'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>
<?php else : ?>
	<p><?php esc_html_e( 'No payment received yet.', 'bs-store' ); ?></p>
<?php endif; ?>
<?php if ( '' !== trim( $bs_store['legal'] ) ) : ?>
	<br><br>
	<p style="font-size:8pt;"><?php echo nl2br( esc_html( $bs_store['legal'] ) ); ?></p>
<?php endif; ?>
