<?php
/**
 * Blazing Sun Theme → Add-ons → BS Related Pages.
 *
 * Expects $bs_related_pages: settings (Settings::get()), post_types (WP_Post_Type[]).
 *
 * @package BlazingSun\RelatedPages
 */

use BlazingSun\RelatedPages\Controller\SettingsController;
use BlazingSun\RelatedPages\Service\Settings;

defined( 'ABSPATH' ) || exit;

$bs_related_pages_settings = $bs_related_pages['settings'];
$bs_related_pages_name     = static fn( string $field ): string => Settings::OPTION . '[' . $field . ']';
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Related Pages', 'bs-related-pages' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'How it works', 'bs-related-pages' ); ?></h2>
		<p><?php esc_html_e( 'Every page has its own related pages. They are chosen in the "BS Related Pages" box on the page\'s edit screen; a page that chooses nothing lists its child pages (or, without children, the pages next to it), and a post lists the newest posts of its categories.', 'bs-related-pages' ); ?></p>
		<p><?php esc_html_e( 'To show the list, add the "BS Related Pages" block to a page or to a template.', 'bs-related-pages' ); ?></p>
	</div>

	<form method="post" action="options.php">
		<?php settings_fields( SettingsController::GROUP ); ?>

		<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Settings', 'bs-related-pages' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Content types', 'bs-related-pages' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'bs-related-pages' ); ?></legend>
						<?php // Empty value: the list is submitted even when nothing is ticked. ?>
						<input type="hidden" name="<?php echo esc_attr( $bs_related_pages_name( 'post_types' ) ); ?>[]" value="">
						<?php foreach ( $bs_related_pages['post_types'] as $bs_related_pages_type ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $bs_related_pages_name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $bs_related_pages_type->name ); ?>" <?php checked( in_array( $bs_related_pages_type->name, $bs_related_pages_settings['post_types'], true ) ); ?>>
								<?php echo esc_html( $bs_related_pages_type->labels->name ); ?>
							</label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Items of the ticked types get the "BS Related Pages" box, can be chosen as a related page, and show the block.', 'bs-related-pages' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-related-pages-heading"><?php esc_html_e( 'Heading above the list', 'bs-related-pages' ); ?></label></th>
				<td>
					<input type="text" id="bs-related-pages-heading" class="regular-text" maxlength="100" name="<?php echo esc_attr( $bs_related_pages_name( 'heading' ) ); ?>" value="<?php echo esc_attr( $bs_related_pages_settings['heading'] ); ?>" placeholder="<?php esc_attr_e( 'Related Pages', 'bs-related-pages' ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty to use "Related Pages" in the language of the site. A block can still have its own heading.', 'bs-related-pages' ); ?></p>
				</td>
			</tr>
		</table>
		</div>

		<?php submit_button(); ?>
	</form>
</div>
