<?php
/**
 * HTML of every store email: heading, paragraphs, a details table, an optional button and the order summary.
 * Tables with inline styles only, as email programs need. Every value is escaped here.
 *
 * Expects $bs_store: shop, logo (URL, '' for none), heading, paragraphs (string[]), details (label => value), link (url, label) or null,
 * order (OrderPresenter::present()) or null.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_cell  = 'padding:8px 10px;border-bottom:1px solid #e5e5e5;font-size:14px;color:#222;vertical-align:top;';
$bs_store_head  = 'padding:8px 10px;border-bottom:2px solid #222;font-size:13px;color:#555;text-align:left;';
$bs_store_order = $bs_store['order'];
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $bs_store['heading'] ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f4f4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;">
	<tr><td style="padding:20px 24px;background:#222;color:#fff;font-size:18px;font-weight:bold;">
		<?php if ( isset( $bs_store['logo'] ) && '' !== $bs_store['logo'] ) : ?>
			<img src="<?php echo esc_url( $bs_store['logo'] ); ?>" alt="<?php echo esc_attr( $bs_store['shop'] ); ?>" style="display:block;max-width:240px;max-height:60px;height:auto;border:0;">
		<?php else : ?>
			<?php echo esc_html( $bs_store['shop'] ); ?>
		<?php endif; ?>
	</td></tr>
	<tr><td style="padding:24px;">
		<h1 style="margin:0 0 16px;font-size:22px;color:#222;"><?php echo esc_html( $bs_store['heading'] ); ?></h1>
		<?php foreach ( $bs_store['paragraphs'] as $bs_store_text ) : ?>
			<p style="margin:0 0 12px;font-size:15px;line-height:1.5;color:#222;"><?php echo nl2br( esc_html( $bs_store_text ) ); ?></p>
		<?php endforeach; ?>

		<?php if ( isset( $bs_store['html'] ) && '' !== $bs_store['html'] ) : ?>
			<div style="font-size:15px;line-height:1.5;color:#222;"><?php echo wp_kses_post( $bs_store['html'] ); ?></div>
		<?php endif; ?>

		<?php if ( array() !== $bs_store['details'] ) : ?>
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 16px;border:1px solid #e5e5e5;">
				<?php foreach ( $bs_store['details'] as $bs_store_label => $bs_store_value ) : ?>
					<tr>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>width:40%;font-weight:bold;"><?php echo esc_html( (string) $bs_store_label ); ?></td>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>"><?php echo nl2br( esc_html( (string) $bs_store_value ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php endif; ?>

		<?php if ( null !== $bs_store['link'] ) : ?>
			<p style="margin:16px 0;"><a href="<?php echo esc_url( $bs_store['link']['url'] ); ?>" style="display:inline-block;padding:10px 18px;background:#222;color:#fff;text-decoration:none;font-size:15px;"><?php echo esc_html( $bs_store['link']['label'] ); ?></a></p>
		<?php endif; ?>

		<?php if ( null !== $bs_store_order ) : ?>
			<h2 style="margin:24px 0 8px;font-size:17px;color:#222;">
				<?php
				/* translators: 1: order reference, 2: order date. */
				echo esc_html( sprintf( __( 'Order %1$s of %2$s', 'bs-store' ), $bs_store_order['reference'], $bs_store_order['date'] ) );
				?>
			</h2>
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<th scope="col" style="<?php echo esc_attr( $bs_store_head ); ?>"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
					<th scope="col" style="<?php echo esc_attr( $bs_store_head ); ?>text-align:right;"><?php esc_html_e( 'Unit price', 'bs-store' ); ?></th>
					<th scope="col" style="<?php echo esc_attr( $bs_store_head ); ?>text-align:right;"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
					<th scope="col" style="<?php echo esc_attr( $bs_store_head ); ?>text-align:right;"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
				</tr>
				<?php foreach ( $bs_store_order['lines'] as $bs_store_line ) : ?>
					<tr>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>">
							<?php echo esc_html( $bs_store_line['name'] ); ?>
							<?php if ( '' !== $bs_store_line['reference'] ) : ?>
								<br><span style="font-size:12px;color:#666;"><?php echo esc_html( $bs_store_line['reference'] ); ?></span>
							<?php endif; ?>
						</td>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>text-align:right;white-space:nowrap;"><?php echo esc_html( $bs_store_line['unit'] ); ?></td>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>text-align:right;"><?php echo esc_html( $bs_store_line['quantity'] ); ?></td>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>text-align:right;white-space:nowrap;"><?php echo esc_html( $bs_store_line['total'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $bs_store_order['totals'] as $bs_store_label => $bs_store_value ) : ?>
					<tr>
						<td colspan="3" style="<?php echo esc_attr( $bs_store_cell ); ?>text-align:right;"><?php echo esc_html( (string) $bs_store_label ); ?></td>
						<td style="<?php echo esc_attr( $bs_store_cell ); ?>text-align:right;white-space:nowrap;font-weight:bold;"><?php echo esc_html( $bs_store_value ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>

			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:16px;">
				<tr>
					<td width="50%" style="padding:8px 10px 8px 0;font-size:14px;color:#222;vertical-align:top;">
						<strong><?php esc_html_e( 'Delivery address', 'bs-store' ); ?></strong><br>
						<?php echo implode( '<br>', array_map( 'esc_html', $bs_store_order['delivery_address'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line is escaped by esc_html. ?>
					</td>
					<td width="50%" style="padding:8px 0 8px 10px;font-size:14px;color:#222;vertical-align:top;">
						<strong><?php esc_html_e( 'Invoice address', 'bs-store' ); ?></strong><br>
						<?php echo implode( '<br>', array_map( 'esc_html', $bs_store_order['invoice_address'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line is escaped by esc_html. ?>
					</td>
				</tr>
				<tr>
					<td colspan="2" style="padding:8px 0;font-size:14px;color:#222;">
						<?php if ( '' !== $bs_store_order['carrier'] ) : ?>
							<strong><?php esc_html_e( 'Carrier', 'bs-store' ); ?>:</strong> <?php echo esc_html( $bs_store_order['carrier'] ); ?><br>
						<?php endif; ?>
						<strong><?php esc_html_e( 'Payment', 'bs-store' ); ?>:</strong> <?php echo esc_html( $bs_store_order['payment'] ); ?>
					</td>
				</tr>
			</table>
		<?php endif; ?>
	</td></tr>
	<?php if ( isset( $bs_store['unsubscribe'] ) && '' !== $bs_store['unsubscribe'] ) : ?>
		<tr><td style="padding:12px 24px;border-top:1px solid #e5e5e5;font-size:12px;color:#666;">
			<?php esc_html_e( 'Do not want these emails any more?', 'bs-store' ); ?>
			<a href="<?php echo esc_url( $bs_store['unsubscribe'] ); ?>" style="color:#666;"><?php esc_html_e( 'Unsubscribe', 'bs-store' ); ?></a>
		</td></tr>
	<?php endif; ?>
</table>
</td></tr>
</table>
</body>
</html>
