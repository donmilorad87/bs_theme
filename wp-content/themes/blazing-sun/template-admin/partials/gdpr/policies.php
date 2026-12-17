<?php
/**
 * GDPR admin view "Policies": versions of the privacy policy, terms and
 * cookie policy, and the form to publish a new one (optionally asking
 * every visitor and user to accept again).
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\Policies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_documents = array(
	'privacy' => __( 'Privacy policy', 'blazing-sun' ),
	'terms'   => __( 'Terms and conditions', 'blazing-sun' ),
	'cookies' => __( 'Cookie policy', 'blazing-sun' ),
);
$bs_gdpr_values    = (array) $bs_gdpr_form['values'];
$bs_gdpr_value     = static fn( string $key, string $fallback = '' ): string => (string) ( $bs_gdpr_values[ $key ] ?? $fallback );
?>
<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Policies', 'blazing-sun' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Each published version is kept, so every acceptance and consent record names the version the person saw.', 'blazing-sun' ); ?></p>
	<div class="bs-gdpr-log">
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Document', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Version', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Title', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What changed', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Published', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Asked everyone again', 'blazing-sun' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php $bs_gdpr_all = ( new Policies() )->all(); ?>
				<?php if ( array() === $bs_gdpr_all ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No version published yet.', 'blazing-sun' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_gdpr_all as $bs_gdpr_row ) : ?>
					<tr>
						<td><?php echo esc_html( $bs_gdpr_documents[ $bs_gdpr_row['document'] ] ?? $bs_gdpr_row['document'] ); ?></td>
						<td><?php echo esc_html( 'v' . (int) $bs_gdpr_row['version'] ); ?></td>
						<td>
							<?php if ( '' !== $bs_gdpr_row['url'] ) : ?>
								<a href="<?php echo esc_url( $bs_gdpr_row['url'] ); ?>"><?php echo esc_html( '' !== $bs_gdpr_row['title'] ? $bs_gdpr_row['title'] : $bs_gdpr_row['url'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $bs_gdpr_row['title'] ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo nl2br( esc_html( (string) $bs_gdpr_row['summary_of_changes'] ) ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_date( $bs_gdpr_row['published_at'] ) ); ?></td>
						<td><?php echo esc_html( '1' === (string) $bs_gdpr_row['requires_reconsent'] ? __( 'Yes', 'blazing-sun' ) : __( 'No', 'blazing-sun' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>

<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Publish a new version', 'blazing-sun' ); ?></h2>
	<?php $bs_gdpr_form_open( 'bs_admin_gdpr_policy' ); ?>
		<div class="bs-seo-field">
			<label for="bs_gdpr_p_doc"><?php esc_html_e( 'Document', 'blazing-sun' ); ?></label>
			<select id="bs_gdpr_p_doc" name="bs_record[document]" class="bs-seo-form__select">
				<?php foreach ( GdprSettings::DOCUMENTS as $bs_gdpr_doc ) : ?>
					<option value="<?php echo esc_attr( $bs_gdpr_doc ); ?>" <?php selected( $bs_gdpr_value( 'document' ), $bs_gdpr_doc ); ?>><?php echo esc_html( $bs_gdpr_documents[ $bs_gdpr_doc ] ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_p_title"><?php esc_html_e( 'Title', 'blazing-sun' ); ?></label>
			<input type="text" id="bs_gdpr_p_title" name="bs_record[title]" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_value( 'title' ) ); ?>">
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_p_url"><?php esc_html_e( 'Address of the page', 'blazing-sun' ); ?></label>
			<input type="url" id="bs_gdpr_p_url" name="bs_record[url]" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_value( 'url', (string) get_privacy_policy_url() ) ); ?>">
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_p_summary"><?php esc_html_e( 'What changed', 'blazing-sun' ); ?></label>
			<textarea id="bs_gdpr_p_summary" name="bs_record[summary]" rows="3" class="bs-seo-form__textarea"><?php echo esc_textarea( $bs_gdpr_value( 'summary' ) ); ?></textarea>
		</div>
		<label class="bs-gdpr-choice">
			<input type="checkbox" name="bs_record[requires_reconsent]" value="1">
			<span>
				<?php esc_html_e( 'Ask everyone again', 'blazing-sun' ); ?>
				<small><?php esc_html_e( 'Visitors see the cookie banner again and signed-in users must accept the new terms and privacy policy before they continue.', 'blazing-sun' ); ?></small>
			</span>
		</label>
		<div class="bs-seo-form__actions">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Publish version', 'blazing-sun' ); ?></button>
		</div>
	</form>
</section>
