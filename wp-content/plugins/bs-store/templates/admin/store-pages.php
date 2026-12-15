<?php
/**
 * Preferences → Store Pages.
 *
 * Expects $bs_store: slug, definitions (page => title, status), chosen (page => id saved), live (page => id in use),
 * choices (WP_Post pages), notice.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Store Pages', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<p><?php esc_html_e( 'Each store page is a WordPress page made of BS Store blocks: open it in the block editor to move, add or style blocks. Visitors keep using the store addresses (/shop/…); a page\'s own address sends them there. The category and product templates are private pages used for every category and every product. With no page chosen, or when the page is deleted, the store shows its built-in layout.', 'bs-store' ); ?></p>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Pages', 'bs-store' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_pages_save">
			<?php wp_nonce_field( $bs_store['slug'] ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $bs_store['definitions'] as $bs_store_key => $bs_store_page ) : ?>
					<?php $bs_store_id = 'bs-store-page-' . $bs_store_key; ?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $bs_store_id ); ?>"><?php echo esc_html( $bs_store_page['title'] ); ?></label></th>
						<td>
							<select id="<?php echo esc_attr( $bs_store_id ); ?>" name="page[<?php echo esc_attr( $bs_store_key ); ?>]">
								<option value="0"><?php esc_html_e( '— Built-in layout —', 'bs-store' ); ?></option>
								<?php foreach ( $bs_store['choices'] as $bs_store_post ) : ?>
									<option value="<?php echo esc_attr( (string) $bs_store_post->ID ); ?>"<?php selected( $bs_store['chosen'][ $bs_store_key ], $bs_store_post->ID ); ?>><?php echo esc_html( get_the_title( $bs_store_post ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( isset( $bs_store['live'][ $bs_store_key ] ) ) : ?>
								<a class="button button-small" href="<?php echo esc_url( (string) get_edit_post_link( $bs_store['live'][ $bs_store_key ] ) ); ?>"><?php esc_html_e( 'Edit blocks', 'bs-store' ); ?></a>
							<?php elseif ( $bs_store['chosen'][ $bs_store_key ] > 0 ) : ?>
								<p class="description"><?php esc_html_e( 'This page is in the bin or deleted: the built-in layout is used.', 'bs-store' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
		</form>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Create missing pages', 'bs-store' ); ?></h2>
		<p><?php esc_html_e( 'Makes a new page with the default blocks for each store page that has none (or whose page was deleted). Pages in use are left as they are.', 'bs-store' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_pages_create">
			<?php wp_nonce_field( $bs_store['slug'] ); ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Create missing pages', 'bs-store' ); ?></button></p>
		</form>
	</div>
</div>
