<?php
/**
 * PDF header shared by every document: logo, shop address, title, number and date, addresses, order facts.
 *
 * Expects $bs_store: logo, shop, title, number, date, delivery_address, invoice_address, meta. Plain text: escaped here.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<table cellpadding="0" cellspacing="0" width="100%">
	<tr>
		<td width="60%">
			<?php if ( '' !== $bs_store['logo'] ) : ?>
				<img src="<?php echo esc_attr( $bs_store['logo'] ); ?>" height="42"><br>
			<?php endif; ?>
			<span style="font-size:14pt;font-weight:bold;color:#222222;"><?php echo esc_html( $bs_store['brand'] ); ?></span><br>
			<span style="font-size:8pt;color:#555555;"><?php echo implode( '<br>', array_map( 'esc_html', array_diff( $bs_store['shop'], array( $bs_store['brand'] ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped. ?></span>
		</td>
		<td width="40%" align="right">
			<span style="font-size:18pt;font-weight:bold;color:<?php echo esc_attr( $bs_store['accent'] ); ?>;"><?php echo esc_html( $bs_store['title'] ); ?></span><br>
			<span style="font-size:10pt;font-weight:bold;color:#222222;"><?php echo esc_html( $bs_store['number'] ); ?></span><br>
			<span style="font-size:9pt;color:#555555;"><?php echo esc_html( $bs_store['date'] ); ?></span>
		</td>
	</tr>
</table>
<table cellpadding="0" cellspacing="0" width="100%"><tr><td style="border-bottom:1.2pt solid <?php echo esc_attr( $bs_store['accent'] ); ?>;font-size:4pt;">&nbsp;</td></tr></table>
<br><br>
<table cellpadding="4" cellspacing="0" width="100%">
	<tr>
		<td width="50%"><strong><?php esc_html_e( 'Delivery address', 'bs-store' ); ?></strong><br><?php echo implode( '<br>', array_map( 'esc_html', $bs_store['delivery_address'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped. ?></td>
		<td width="50%"><strong><?php esc_html_e( 'Invoice address', 'bs-store' ); ?></strong><br><?php echo implode( '<br>', array_map( 'esc_html', $bs_store['invoice_address'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped. ?></td>
	</tr>
</table>
<br>
<table cellpadding="4" cellspacing="0" width="100%" border="0.2">
	<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
		<?php foreach ( array_keys( $bs_store['meta'] ) as $bs_store_label ) : ?>
			<td><?php echo esc_html( $bs_store_label ); ?></td>
		<?php endforeach; ?>
	</tr>
	<tr>
		<?php foreach ( $bs_store['meta'] as $bs_store_value ) : ?>
			<td><?php echo esc_html( $bs_store_value ); ?></td>
		<?php endforeach; ?>
	</tr>
</table>
<br><br>
