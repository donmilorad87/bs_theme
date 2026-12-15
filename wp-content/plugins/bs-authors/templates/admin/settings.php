<?php
/**
 * BS Authors page, Settings tab (required by page.php).
 *
 * Expects $bs_authors: settings (Settings::get()), post_types (WP_Post_Type[]), authors (Author[]), fact_checkers (Author[]).
 *
 * @package BlazingSun\Authors
 */

use BlazingSun\Authors\Controller\SettingsController;
use BlazingSun\Authors\Service\Settings;

defined( 'ABSPATH' ) || exit;

$bs_authors_settings = $bs_authors['settings'];
$bs_authors_name     = static fn( string $field ): string => Settings::OPTION . '[' . $field . ']';
$bs_authors_defaults = array(
	'default_author'       => array( __( 'Default author', 'bs-authors' ), $bs_authors['authors'], __( 'The author of every page that has not chosen its own.', 'bs-authors' ) ),
	'default_fact_checker' => array( __( 'Default fact checker', 'bs-authors' ), $bs_authors['fact_checkers'], __( 'The fact checker of every page that has not chosen its own.', 'bs-authors' ) ),
);
?>
	<form method="post" action="options.php">
		<?php settings_fields( SettingsController::GROUP ); ?>

		<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Defaults', 'bs-authors' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'A page shows these people unless another author or fact checker is chosen in its "BS Authors" box on the edit screen. Whoever is logged in while writing plays no part.', 'bs-authors' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<?php foreach ( $bs_authors_defaults as $bs_authors_key => list( $bs_authors_label, $bs_authors_people, $bs_authors_help ) ) : ?>
				<tr>
					<th scope="row"><label for="bs-authors-<?php echo esc_attr( $bs_authors_key ); ?>"><?php echo esc_html( $bs_authors_label ); ?></label></th>
					<td>
						<select id="bs-authors-<?php echo esc_attr( $bs_authors_key ); ?>" name="<?php echo esc_attr( $bs_authors_name( $bs_authors_key ) ); ?>">
							<option value="0"><?php esc_html_e( '— none —', 'bs-authors' ); ?></option>
							<?php foreach ( $bs_authors_people as $bs_authors_person ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_authors_person->get_id() ); ?>" <?php selected( $bs_authors_settings[ $bs_authors_key ], $bs_authors_person->get_id() ); ?>><?php echo esc_html( $bs_authors_person->get_name() ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html( $bs_authors_help ); ?></p>
					</td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Fact checkers', 'bs-authors' ); ?></th>
				<td>
					<?php // "0" is submitted when the box is not ticked. ?>
					<input type="hidden" name="<?php echo esc_attr( $bs_authors_name( 'show_fact_checker' ) ); ?>" value="0">
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $bs_authors_name( 'show_fact_checker' ) ); ?>" value="1" <?php checked( $bs_authors_settings['show_fact_checker'] ); ?>>
						<?php esc_html_e( 'Show fact checkers on the site', 'bs-authors' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Not ticked: no page shows a fact checker, in its blocks or in its data for search engines. The author is always shown.', 'bs-authors' ); ?></p>
				</td>
			</tr>
		</table>
		</div>

		<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Where authors apply', 'bs-authors' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Content types', 'bs-authors' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'bs-authors' ); ?></legend>
						<?php // Empty value: the list is submitted even when nothing is ticked. ?>
						<input type="hidden" name="<?php echo esc_attr( $bs_authors_name( 'post_types' ) ); ?>[]" value="">
						<?php foreach ( $bs_authors['post_types'] as $bs_authors_type ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $bs_authors_name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $bs_authors_type->name ); ?>" <?php checked( in_array( $bs_authors_type->name, $bs_authors_settings['post_types'], true ) ); ?>>
								<?php echo esc_html( $bs_authors_type->labels->name ); ?>
							</label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Items of the ticked types get an author and a fact checker: the "BS Author Info" and "BS Author Section" blocks show them, and they are named in the page\'s data for search engines. Put the blocks in the templates of these types, or in a single page.', 'bs-authors' ); ?></p>
				</td>
			</tr>
		</table>
		</div>

		<?php submit_button(); ?>
	</form>
