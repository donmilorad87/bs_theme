<?php
/**
 * Delivery slip PDF.
 *
 * Expects $bs_store from Pdf\DeliverySlipPdf::data(). Plain text: escaped here.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
<table cellpadding="3" cellspacing="0" width="100%" border="0.2">
	<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
		<td width="20%"><?php esc_html_e( 'Reference', 'bs-store' ); ?></td>
		<?php if ( $bs_store['images'] ) : ?>
			<td width="10%"></td>
		<?php endif; ?>
		<td width="<?php echo $bs_store['images'] ? '55%' : '65%'; ?>"><?php esc_html_e( 'Product', 'bs-store' ); ?></td>
		<td width="15%" align="right"><?php esc_html_e( 'Qty', 'bs-store' ); ?></td>
	</tr>
	<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
		<tr>
			<td width="20%"><?php echo esc_html( $bs_store_row['reference'] ); ?></td>
			<?php if ( $bs_store['images'] ) : ?>
				<td width="10%">
				<?php
				if ( '' !== $bs_store_row['image'] ) :
					?>
					<img src="<?php echo esc_attr( $bs_store_row['image'] ); ?>" width="30"><?php endif; ?></td>
			<?php endif; ?>
			<td width="<?php echo $bs_store['images'] ? '55%' : '65%'; ?>"><?php echo esc_html( $bs_store_row['name'] ); ?></td>
			<td width="15%" align="right"><?php echo esc_html( $bs_store_row['quantity'] ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>
