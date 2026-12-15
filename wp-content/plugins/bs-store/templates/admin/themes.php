<?php
/**
 * Preferences → Themes: where WordPress keeps the theme, logo and site icon, and the store's own email logo and map marker.
 *
 * Expects $bs_store: slug, values (setting => media id), links (themes, identity, menus, documents, products), notice.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_pictures = array(
	'BS_LOGO_MAIL'   => array( __( 'Logo in store emails', 'bs-store' ), __( 'Shown at the top of order emails, on a dark band: a light or transparent logo works best. Leave empty to show the shop name.', 'bs-store' ) ),
	'BS_STORES_ICON' => array( __( 'Marker on the stores map', 'bs-store' ), __( 'Small picture (about 30 × 30 pixels, transparent PNG) marking each store on the Our stores map. Leave empty for Google\'s red pin.', 'bs-store' ) ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Themes', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Kept by WordPress', 'bs-store' ); ?></h2>
		<p><?php esc_html_e( 'The store is shown with your WordPress theme, so these settings live in WordPress and are not repeated here:', 'bs-store' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Theme', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['themes'] ); ?>"><?php esc_html_e( 'Appearance → Themes', 'bs-store' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Header logo and favicon (site icon)', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['identity'] ); ?>"><?php esc_html_e( 'Appearance → Customize → Site Identity', 'bs-store' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Menus and footer links', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['menus'] ); ?>"><?php esc_html_e( 'Appearance → Menus', 'bs-store' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Logo on invoices and other documents', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['documents'] ); ?>"><?php esc_html_e( 'Orders → Document options', 'bs-store' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Products per page', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['products'] ); ?>"><?php esc_html_e( 'Preferences → Products', 'bs-store' ); ?></a></td>
			</tr>
		</table>
	</div>

	<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<h2><?php esc_html_e( 'Store pictures', 'bs-store' ); ?></h2>
		<input type="hidden" name="action" value="bs_store_themes_save">
		<?php wp_nonce_field( $bs_store['slug'] ); ?>
		<table class="form-table" role="presentation">
			<?php foreach ( $bs_store_pictures as $bs_store_setting => $bs_store_text ) : ?>
				<?php $bs_store_id = 'bs-store-' . strtolower( str_replace( '_', '-', $bs_store_setting ) ); ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $bs_store_id ); ?>"><?php echo esc_html( $bs_store_text[0] ); ?></label></th>
					<td>
						<span data-bs-store-media>
							<input type="hidden" id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_setting ); ?>" value="<?php echo esc_attr( (string) $bs_store['values'][ $bs_store_setting ] ); ?>">
							<span data-bs-store-media-preview><?php echo wp_kses_post( $bs_store['values'][ $bs_store_setting ] > 0 ? wp_get_attachment_image( $bs_store['values'][ $bs_store_setting ], 'thumbnail', true ) : '' ); ?></span>
							<button type="button" class="button" data-bs-store-media-choose aria-describedby="<?php echo esc_attr( $bs_store_id ); ?>-help"><?php esc_html_e( 'Choose file', 'bs-store' ); ?></button>
							<button type="button" class="button button-link-delete" data-bs-store-media-remove><?php esc_html_e( 'Remove', 'bs-store' ); ?></button>
						</span>
						<p class="description" id="<?php echo esc_attr( $bs_store_id ); ?>-help"><?php echo esc_html( $bs_store_text[1] ); ?></p>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
	</form>
</div>
