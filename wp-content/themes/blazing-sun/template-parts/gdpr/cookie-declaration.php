<?php
/**
 * Template Part: cookie declaration ([bs_cookie_declaration] shortcode).
 * Lists every category with its cookies and scripts, for the cookie policy page.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\GdprSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="bs-ck-decl">
	<p><button type="button" class="bs-ck-btn" data-bs-consent-open><?php esc_html_e( 'Change your cookie choices', 'blazing-sun' ); ?></button></p>

	<?php foreach ( GdprSettings::categories() as $bs_ck_category ) : ?>
		<h3><?php echo esc_html( $bs_ck_category['label'] ); ?></h3>
		<p><?php echo esc_html( $bs_ck_category['description'] ); ?></p>
		<?php if ( array() === $bs_ck_category['services'] ) : ?>
			<p><?php esc_html_e( 'Nothing in this category is in use right now.', 'blazing-sun' ); ?></p>
			<?php continue; ?>
		<?php endif; ?>
		<div class="bs-ck-decl-w">
			<table>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Provider', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Purpose', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Cookies', 'blazing-sun' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Kept for', 'blazing-sun' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_ck_category['services'] as $bs_ck_service ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $bs_ck_service['name'] ); ?></th>
							<td><?php echo esc_html( $bs_ck_service['provider'] ); ?></td>
							<td><?php echo esc_html( $bs_ck_service['description'] ); ?></td>
							<td><?php echo esc_html( str_replace( ',', ', ', $bs_ck_service['cookies'] ) ); ?></td>
							<td><?php echo esc_html( $bs_ck_service['duration'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endforeach; ?>
</div>
