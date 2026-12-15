<?php
/**
 * PDF tax breakdown (left) and totals (right).
 *
 * Expects $bs_store: taxes (label, rate, base, tax), totals (label => amount). Plain text: escaped here.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<table cellpadding="0" cellspacing="0" width="100%">
	<tr>
		<td width="55%">
			<?php if ( array() !== $bs_store['taxes'] ) : ?>
				<table cellpadding="3" cellspacing="0" width="95%" border="0.2">
					<tr style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;font-weight:bold;color:#222222;">
						<td><?php esc_html_e( 'Tax detail', 'bs-store' ); ?></td>
						<td align="right"><?php esc_html_e( 'Tax rate', 'bs-store' ); ?></td>
						<td align="right"><?php esc_html_e( 'Base price', 'bs-store' ); ?></td>
						<td align="right"><?php esc_html_e( 'Total tax', 'bs-store' ); ?></td>
					</tr>
					<?php foreach ( $bs_store['taxes'] as $bs_store_tax ) : ?>
						<tr>
							<td><?php echo esc_html( $bs_store_tax['label'] ); ?></td>
							<td align="right"><?php echo esc_html( $bs_store_tax['rate'] ); ?></td>
							<td align="right"><?php echo esc_html( $bs_store_tax['base'] ); ?></td>
							<td align="right"><?php echo esc_html( $bs_store_tax['tax'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php else : ?>
				<?php esc_html_e( 'No tax', 'bs-store' ); ?>
			<?php endif; ?>
		</td>
		<td width="45%">
			<table cellpadding="3" cellspacing="0" width="100%" border="0.2">
				<?php $bs_store_last = array_key_last( $bs_store['totals'] ); ?>
				<?php foreach ( $bs_store['totals'] as $bs_store_label => $bs_store_amount ) : ?>
					<?php if ( $bs_store_label === $bs_store_last ) : ?>
						<tr style="font-weight:bold;font-size:11pt;">
							<td style="background-color:<?php echo esc_attr( $bs_store['accent'] ); ?>;color:#222222;"><?php echo esc_html( $bs_store_label ); ?></td>
							<td align="right" style="color:#222222;"><?php echo esc_html( $bs_store_amount ); ?></td>
						</tr>
					<?php else : ?>
						<tr>
							<td style="background-color:<?php echo esc_attr( $bs_store['tint'] ); ?>;"><?php echo esc_html( $bs_store_label ); ?></td>
							<td align="right"><?php echo esc_html( $bs_store_amount ); ?></td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
			</table>
		</td>
	</tr>
</table>
