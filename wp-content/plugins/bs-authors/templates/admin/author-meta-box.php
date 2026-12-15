<?php
/**
 * Author edit screen: the profile box.
 *
 * Expects $bs_authors: profile (Author::sanitize_profile()), field, nonce_action, nonce_field.
 *
 * @package BlazingSun\Authors
 */

use BlazingSun\Authors\Model\Author;

defined( 'ABSPATH' ) || exit;

$bs_authors_profile = $bs_authors['profile'];
$bs_authors_field   = $bs_authors['field'];
$bs_authors_roles   = array(
	Author::ROLE_AUTHOR       => __( 'Author', 'bs-authors' ),
	Author::ROLE_FACT_CHECKER => __( 'Fact checker', 'bs-authors' ),
);

wp_nonce_field( $bs_authors['nonce_action'], $bs_authors['nonce_field'] );
?>
<p class="description"><?php esc_html_e( 'The title above is the name, the text below it the full biography shown on the author\'s own page, and the featured image the photo.', 'bs-authors' ); ?></p>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e( 'Can be chosen as', 'bs-authors' ); ?></th>
		<td>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Can be chosen as', 'bs-authors' ); ?></legend>
				<?php foreach ( $bs_authors_roles as $bs_authors_role => $bs_authors_label ) : ?>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $bs_authors_field ); ?>[roles][]" value="<?php echo esc_attr( $bs_authors_role ); ?>" <?php checked( in_array( $bs_authors_role, $bs_authors_profile['roles'], true ) ); ?>>
						<?php echo esc_html( $bs_authors_label ); ?>
					</label><br>
				<?php endforeach; ?>
			</fieldset>
			<p class="description"><?php esc_html_e( 'One person can be both. With nothing ticked the person is an author.', 'bs-authors' ); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="bs-authors-job-title"><?php esc_html_e( 'Job title', 'bs-authors' ); ?></label></th>
		<td><input type="text" id="bs-authors-job-title" class="regular-text" maxlength="150" name="<?php echo esc_attr( $bs_authors_field ); ?>[job_title]" value="<?php echo esc_attr( $bs_authors_profile['job_title'] ); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><label for="bs-authors-description"><?php esc_html_e( 'Short biography', 'bs-authors' ); ?></label></th>
		<td>
			<textarea id="bs-authors-description" class="large-text" rows="4" maxlength="1000" name="<?php echo esc_attr( $bs_authors_field ); ?>[description]"><?php echo esc_textarea( $bs_authors_profile['description'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Shown in the author card under an article. Plain text.', 'bs-authors' ); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="bs-authors-expertise"><?php esc_html_e( 'Knows about', 'bs-authors' ); ?></label></th>
		<td>
			<textarea id="bs-authors-expertise" class="large-text" rows="3" name="<?php echo esc_attr( $bs_authors_field ); ?>[expertise]"><?php echo esc_textarea( implode( "\n", $bs_authors_profile['expertise'] ) ); ?></textarea>
			<p class="description"><?php esc_html_e( 'One topic per line. Used for search engines only.', 'bs-authors' ); ?></p>
		</td>
	</tr>
	<?php foreach ( Author::SOCIALS as $bs_authors_key => $bs_authors_label ) : ?>
		<tr>
			<th scope="row"><label for="bs-authors-social-<?php echo esc_attr( $bs_authors_key ); ?>"><?php echo esc_html( $bs_authors_label ); ?></label></th>
			<td><input type="url" id="bs-authors-social-<?php echo esc_attr( $bs_authors_key ); ?>" class="regular-text" placeholder="https://" name="<?php echo esc_attr( $bs_authors_field ); ?>[socials][<?php echo esc_attr( $bs_authors_key ); ?>]" value="<?php echo esc_url( $bs_authors_profile['socials'][ $bs_authors_key ] ?? '' ); ?>"></td>
		</tr>
	<?php endforeach; ?>
</table>
