<?php
/**
 * GDPR admin view "Processing register" (Art. 30): the list of processing
 * activities, one activity's form, CSV export.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\ProcessingRegister;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_register = new ProcessingRegister();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which record to edit.
$bs_gdpr_edit   = isset( $_GET['bs_edit'] ) ? sanitize_key( wp_unslash( $_GET['bs_edit'] ) ) : '';
$bs_gdpr_bases  = array(
	'consent'              => __( 'Consent', 'blazing-sun' ),
	'contract'             => __( 'Contract', 'blazing-sun' ),
	'legal_obligation'     => __( 'Legal obligation', 'blazing-sun' ),
	'vital_interests'      => __( 'Vital interests', 'blazing-sun' ),
	'public_task'          => __( 'Public task', 'blazing-sun' ),
	'legitimate_interests' => __( 'Legitimate interests', 'blazing-sun' ),
);
$bs_gdpr_labels = array(
	'name'                    => __( 'Name', 'blazing-sun' ),
	'purpose'                 => __( 'Purpose', 'blazing-sun' ),
	'legitimate_interest'     => __( 'Legitimate interest (when that is the basis)', 'blazing-sun' ),
	'data_subjects'           => __( 'People concerned', 'blazing-sun' ),
	'data_categories'         => __( 'Kinds of data', 'blazing-sun' ),
	'special_categories_note' => __( 'Special categories: which and why', 'blazing-sun' ),
	'recipients'              => __( 'Recipients', 'blazing-sun' ),
	'third_country_transfers' => __( 'Transfers outside the EU/EEA', 'blazing-sun' ),
	'safeguards'              => __( 'Safeguards for those transfers', 'blazing-sun' ),
	'retention'               => __( 'How long it is kept', 'blazing-sun' ),
	'security_measures'       => __( 'Security measures', 'blazing-sun' ),
);

if ( '' !== $bs_gdpr_edit ) :
	$bs_gdpr_id     = 'new' === $bs_gdpr_edit ? 0 : absint( $bs_gdpr_edit );
	$bs_gdpr_record = array() !== (array) $bs_gdpr_form['values'] ? (array) $bs_gdpr_form['values'] : (array) ( $bs_gdpr_id > 0 ? $bs_gdpr_register->find( $bs_gdpr_id ) : array() );
	$bs_gdpr_value  = static fn( string $key ): string => (string) ( $bs_gdpr_record[ $key ] ?? '' );
	?>
	<section class="bs-admin-section bs-gdpr">
		<p><a href="<?php echo esc_url( $bs_gdpr_url( 'register' ) ); ?>">&larr; <?php esc_html_e( 'Processing register', 'blazing-sun' ); ?></a></p>
		<h2><?php echo esc_html( $bs_gdpr_id > 0 ? __( 'Edit processing activity', 'blazing-sun' ) : __( 'New processing activity', 'blazing-sun' ) ); ?></h2>
		<?php $bs_gdpr_form_open( 'bs_admin_gdpr_processing' ); ?>
			<input type="hidden" name="record_id" value="<?php echo esc_attr( (string) $bs_gdpr_id ); ?>">
			<?php foreach ( $bs_gdpr_labels as $bs_gdpr_key => $bs_gdpr_label ) : ?>
				<div class="bs-seo-field">
					<label for="<?php echo esc_attr( 'bs_gdpr_r_' . $bs_gdpr_key ); ?>"><?php echo esc_html( $bs_gdpr_label ); ?></label>
					<?php if ( 'name' === $bs_gdpr_key ) : ?>
						<input type="text" id="bs_gdpr_r_name" name="bs_record[name]" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_value( 'name' ) ); ?>" required>
					<?php else : ?>
						<textarea id="<?php echo esc_attr( 'bs_gdpr_r_' . $bs_gdpr_key ); ?>" name="bs_record[<?php echo esc_attr( $bs_gdpr_key ); ?>]" rows="2" class="bs-seo-form__textarea"><?php echo esc_textarea( $bs_gdpr_value( $bs_gdpr_key ) ); ?></textarea>
					<?php endif; ?>
				</div>
				<?php if ( 'purpose' === $bs_gdpr_key ) : ?>
					<div class="bs-seo-field">
						<label for="bs_gdpr_r_basis"><?php esc_html_e( 'Legal basis (Art. 6)', 'blazing-sun' ); ?></label>
						<select id="bs_gdpr_r_basis" name="bs_record[legal_basis]" class="bs-seo-form__select">
							<?php foreach ( $bs_gdpr_bases as $bs_gdpr_basis => $bs_gdpr_basis_label ) : ?>
								<option value="<?php echo esc_attr( $bs_gdpr_basis ); ?>" <?php selected( $bs_gdpr_value( 'legal_basis' ), $bs_gdpr_basis ); ?>><?php echo esc_html( $bs_gdpr_basis_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>
				<?php if ( 'data_categories' === $bs_gdpr_key ) : ?>
					<label class="bs-gdpr-choice">
						<input type="checkbox" name="bs_record[special_categories]" value="1" <?php checked( '1' === $bs_gdpr_value( 'special_categories' ) ); ?>>
						<span><?php esc_html_e( 'Includes special categories (health, religion, ethnicity, biometrics…, Art. 9)', 'blazing-sun' ); ?></span>
					</label>
				<?php endif; ?>
			<?php endforeach; ?>
			<div class="bs-seo-field">
				<label for="bs_gdpr_r_role"><?php esc_html_e( 'This site acts as', 'blazing-sun' ); ?></label>
				<select id="bs_gdpr_r_role" name="bs_record[role]" class="bs-seo-form__select">
					<option value="controller" <?php selected( $bs_gdpr_value( 'role' ), 'controller' ); ?>><?php esc_html_e( 'Controller', 'blazing-sun' ); ?></option>
					<option value="processor" <?php selected( $bs_gdpr_value( 'role' ), 'processor' ); ?>><?php esc_html_e( 'Processor', 'blazing-sun' ); ?></option>
				</select>
			</div>
			<div class="bs-seo-form__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'blazing-sun' ); ?></button>
			</div>
		</form>

		<?php if ( $bs_gdpr_id > 0 ) : ?>
			<?php $bs_gdpr_form_open( 'bs_admin_gdpr_processing', 'bs-gdpr-action' ); ?>
				<input type="hidden" name="record_id" value="<?php echo esc_attr( (string) $bs_gdpr_id ); ?>">
				<input type="hidden" name="op" value="delete">
				<label class="bs-gdpr-choice"><input type="checkbox" required><span><?php esc_html_e( 'Delete this activity from the register', 'blazing-sun' ); ?></span></label>
				<button type="submit" class="button"><?php esc_html_e( 'Delete', 'blazing-sun' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
	<?php
	return;
endif;
?>
<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Processing register', 'blazing-sun' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Records of processing activities (Art. 30): what personal data the site processes, why, on which legal basis and for how long.', 'blazing-sun' ); ?>
		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bs_admin_gdpr_processing_csv' ), 'bs_admin_gdpr_processing_csv' ) ); ?>"><?php esc_html_e( 'Download as CSV', 'blazing-sun' ); ?></a>
	</p>
	<p><a class="button" href="<?php echo esc_url( $bs_gdpr_url( 'register', array( 'bs_edit' => 'new' ) ) ); ?>"><?php esc_html_e( '+ Add activity', 'blazing-sun' ); ?></a></p>
	<div class="bs-gdpr-log">
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Purpose', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Legal basis', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Kept', 'blazing-sun' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php $bs_gdpr_all = $bs_gdpr_register->all(); ?>
				<?php if ( array() === $bs_gdpr_all ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'The register is empty.', 'blazing-sun' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_gdpr_all as $bs_gdpr_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( $bs_gdpr_url( 'register', array( 'bs_edit' => (int) $bs_gdpr_row['id'] ) ) ); ?>"><?php echo esc_html( (string) $bs_gdpr_row['name'] ); ?></a></td>
						<td><?php echo esc_html( (string) $bs_gdpr_row['purpose'] ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_bases[ $bs_gdpr_row['legal_basis'] ] ?? (string) $bs_gdpr_row['legal_basis'] ); ?></td>
						<td><?php echo esc_html( (string) $bs_gdpr_row['retention'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
