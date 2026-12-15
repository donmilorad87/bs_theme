<?php
/**
 * Preferences → Custom Code: where extra CSS and JavaScript go in WordPress, and the order confirmation code.
 *
 * Expects $bs_store: slug, code, can_edit (user may post unfiltered HTML), max_bytes, gdpr (theme's GDPR mode on),
 * links (css, gdpr), notice.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_variables = array( 'bought_products', 'total_products_tax_incl', 'total_products_tax_excl', 'total_shipping_tax_incl', 'total_shipping_tax_excl', 'total_discounts_tax_incl', 'total_discounts_tax_excl', 'total_paid_tax_incl', 'total_paid_tax_excl', 'id_customer', 'currency.iso_code' );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Custom Code', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Kept by WordPress and the theme', 'bs-store' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Extra CSS for every page', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['css'] ); ?>"><?php esc_html_e( 'Appearance → Customize → Additional CSS', 'bs-store' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'CSS or JavaScript for one page', 'bs-store' ); ?></th>
				<td><?php esc_html_e( 'Open the page in the block editor and use the theme\'s Custom CSS / JS panel (icon at the top right).', 'bs-store' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Tracking and analytics scripts for every page', 'bs-store' ); ?></th>
				<td>
					<?php esc_html_e( 'Add them as cookie services of the theme\'s GDPR settings, so they run only after the visitor agrees.', 'bs-store' ); ?>
					<a href="<?php echo esc_url( $bs_store['links']['gdpr'] ); ?>"><?php esc_html_e( 'Blazing Sun Theme → GDPR', 'bs-store' ); ?></a>
				</td>
			</tr>
		</table>
	</div>

	<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<h2><label for="bs-store-orderconf-js"><?php esc_html_e( 'Order confirmation page', 'bs-store' ); ?></label></h2>
		<p id="bs-store-orderconf-js-help">
			<?php esc_html_e( 'JavaScript run once on the "Thank you for your order" page, for example the conversion code of an advertising or analytics service. Write the code only, without <script> tags. These variables hold the order:', 'bs-store' ); ?>
			<code><?php echo esc_html( implode( ', ', $bs_store_variables ) ); ?></code>.
		</p>
		<?php if ( $bs_store['gdpr'] ) : ?>
			<div class="bs-admin-notice bs-admin-notice--info"><?php esc_html_e( 'GDPR mode is on: the code runs only for visitors who accepted statistics cookies.', 'bs-store' ); ?></div>
		<?php endif; ?>
		<input type="hidden" name="action" value="bs_store_custom_code_save">
		<?php wp_nonce_field( $bs_store['slug'] ); ?>
		<textarea id="bs-store-orderconf-js" name="code" class="large-text code" rows="12" spellcheck="false" maxlength="<?php echo esc_attr( (string) $bs_store['max_bytes'] ); ?>" aria-describedby="bs-store-orderconf-js-help"<?php echo $bs_store['can_edit'] ? '' : ' readonly'; ?>><?php echo esc_textarea( $bs_store['code'] ); ?></textarea>
		<?php if ( $bs_store['can_edit'] ) : ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Only an administrator allowed to add unfiltered HTML can change this code.', 'bs-store' ); ?></p>
		<?php endif; ?>
	</form>
</div>
