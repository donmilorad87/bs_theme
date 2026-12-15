<?php
/**
 * Merchandise return form PDF.
 *
 * Expects $bs_store from Pdf\OrderReturnPdf::data(). Plain text: escaped here.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
<p>
	<?php
	/* translators: %d: number of days. */
	echo esc_html( sprintf( __( 'We have logged your return request. Your package must be returned to us within %d days of receiving your order.', 'bs-store' ), $bs_store['days'] ) );
	?>
</p>
<table cellpadding="3" cellspacing="0" width="100%" border="0.2">
	<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
		<td width="20%"><?php esc_html_e( 'Reference', 'bs-store' ); ?></td>
		<td width="65%"><?php esc_html_e( 'Product', 'bs-store' ); ?></td>
		<td width="15%" align="right"><?php esc_html_e( 'Qty', 'bs-store' ); ?></td>
	</tr>
	<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
		<tr>
			<td width="20%"><?php echo esc_html( $bs_store_row['reference'] ); ?></td>
			<td width="65%"><?php echo esc_html( $bs_store_row['name'] ); ?></td>
			<td width="15%" align="right"><?php echo esc_html( $bs_store_row['quantity'] ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>
<?php if ( '' !== trim( $bs_store['question'] ) ) : ?>
	<p><strong><?php esc_html_e( 'Reason', 'bs-store' ); ?>:</strong> <?php echo nl2br( esc_html( $bs_store['question'] ) ); ?></p>
<?php endif; ?>
<br>
<p><?php esc_html_e( 'If the following conditions are not met, we may refuse your package or your refund:', 'bs-store' ); ?></p>
<ol>
	<li><?php esc_html_e( 'Every product must be returned in its original package and condition, unused and undamaged.', 'bs-store' ); ?></li>
	<li><?php esc_html_e( 'Print this document and put it in your package.', 'bs-store' ); ?></li>
	<li><?php esc_html_e( 'Send the package to this address:', 'bs-store' ); ?></li>
</ol>
<p><strong><?php echo implode( '<br>', array_map( 'esc_html', $bs_store['return'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped. ?></strong></p>
<p><?php esc_html_e( 'When we receive your package, we will tell you by email and refund you.', 'bs-store' ); ?></p>
