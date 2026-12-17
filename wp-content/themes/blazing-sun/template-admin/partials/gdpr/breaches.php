<?php
/**
 * GDPR admin view "Breaches" (Art. 33/34): the breach log with the
 * 72-hour countdown, one breach's form, and the notice to the people affected.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\BreachLog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_breaches = new BreachLog();
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which breach to edit, how many notices were sent.
$bs_gdpr_edit = isset( $_GET['bs_edit'] ) ? sanitize_key( wp_unslash( $_GET['bs_edit'] ) ) : '';
$bs_gdpr_sent = isset( $_GET['bs_sent'] ) ? absint( $_GET['bs_sent'] ) : null;
// phpcs:enable
$bs_gdpr_risks    = array(
	'none' => __( 'No risk', 'blazing-sun' ),
	'low'  => __( 'Low', 'blazing-sun' ),
	'risk' => __( 'Risk', 'blazing-sun' ),
	'high' => __( 'High risk', 'blazing-sun' ),
);
$bs_gdpr_statuses = array(
	'open'      => __( 'Open', 'blazing-sun' ),
	'contained' => __( 'Contained', 'blazing-sun' ),
	'closed'    => __( 'Closed', 'blazing-sun' ),
);

/** The authority deadline as text: hours left, late, or done. */
$bs_gdpr_countdown = static function ( array $breach ): string {
	$hours = BreachLog::hours_left( $breach, time() );
	if ( null === $hours ) {
		return empty( $breach['authority_notified_at'] ) ? __( 'Not required', 'blazing-sun' ) : __( 'Authority notified', 'blazing-sun' );
	}

	return $hours < 0
		/* translators: %s: hours */
		? sprintf( __( 'Late by %s hours', 'blazing-sun' ), number_format_i18n( abs( $hours ), 1 ) )
		/* translators: %s: hours */
		: sprintf( __( '%s hours left', 'blazing-sun' ), number_format_i18n( $hours, 1 ) );
};

if ( '' !== $bs_gdpr_edit ) :
	$bs_gdpr_id      = 'new' === $bs_gdpr_edit ? 0 : absint( $bs_gdpr_edit );
	$bs_gdpr_stored  = $bs_gdpr_id > 0 ? (array) $bs_gdpr_breaches->find( $bs_gdpr_id ) : array();
	$bs_gdpr_entered = (array) $bs_gdpr_form['values'];
	$bs_gdpr_value   = static fn( string $key ): string => (string) ( array() !== $bs_gdpr_entered ? ( $bs_gdpr_entered[ $key ] ?? '' ) : ( $bs_gdpr_stored[ $key ] ?? '' ) );
	// Stored dates are UTC; the form shows and sends site time.
	$bs_gdpr_when     = static fn( string $key ): string => array() !== $bs_gdpr_entered ? (string) ( $bs_gdpr_entered[ $key ] ?? '' ) : ( empty( $bs_gdpr_stored[ $key ] ) ? '' : get_date_from_gmt( (string) $bs_gdpr_stored[ $key ], 'Y-m-d\TH:i' ) );
	$bs_gdpr_text     = static function ( string $key, string $label, bool $multiline = true ) use ( $bs_gdpr_value ): void {
		$id = 'bs_gdpr_b_' . $key;
		echo '<div class="bs-seo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( $multiline ) {
			echo '<textarea id="' . esc_attr( $id ) . '" name="bs_record[' . esc_attr( $key ) . ']" rows="2" class="bs-seo-form__textarea">' . esc_textarea( $bs_gdpr_value( $key ) ) . '</textarea></div>';
			return;
		}
		echo '<input type="text" id="' . esc_attr( $id ) . '" name="bs_record[' . esc_attr( $key ) . ']" class="bs-seo-form__input" value="' . esc_attr( $bs_gdpr_value( $key ) ) . '"></div>';
	};
	$bs_gdpr_datetime = static function ( string $key, string $label, bool $required = false ) use ( $bs_gdpr_when ): void {
		$id = 'bs_gdpr_b_' . $key;
		echo '<div class="bs-seo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="datetime-local" id="' . esc_attr( $id ) . '" name="bs_record[' . esc_attr( $key ) . ']" class="bs-seo-form__input" value="' . esc_attr( $bs_gdpr_when( $key ) ) . '"' . ( $required ? ' required' : '' ) . '></div>';
	};
	$bs_gdpr_select   = static function ( string $key, string $label, array $options ) use ( $bs_gdpr_value ): void {
		echo '<div class="bs-seo-field"><label for="' . esc_attr( 'bs_gdpr_b_' . $key ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( 'bs_gdpr_b_' . $key ) . '" name="bs_record[' . esc_attr( $key ) . ']" class="bs-seo-form__select">';
		foreach ( $options as $option => $option_label ) {
			echo '<option value="' . esc_attr( $option ) . '"' . selected( $bs_gdpr_value( $key ), $option, false ) . '>' . esc_html( $option_label ) . '</option>';
		}
		echo '</select></div>';
	};
	?>
	<section class="bs-admin-section bs-gdpr">
		<p><a href="<?php echo esc_url( $bs_gdpr_url( 'breaches' ) ); ?>">&larr; <?php esc_html_e( 'Breaches', 'blazing-sun' ); ?></a></p>
		<h2><?php echo esc_html( $bs_gdpr_id > 0 ? __( 'Breach', 'blazing-sun' ) : __( 'Record a breach', 'blazing-sun' ) ); ?></h2>
		<?php if ( array() !== $bs_gdpr_stored ) : ?>
			<p><strong><?php esc_html_e( 'Notify the supervisory authority:', 'blazing-sun' ); ?></strong> <?php echo esc_html( $bs_gdpr_countdown( $bs_gdpr_stored ) ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Times are in the site time zone. The authority must be notified within 72 hours of detection unless the breach is unlikely to result in a risk (Art. 33); people affected by a high-risk breach must be told without undue delay (Art. 34).', 'blazing-sun' ); ?></p>
		<?php $bs_gdpr_form_open( 'bs_admin_gdpr_breach' ); ?>
			<input type="hidden" name="record_id" value="<?php echo esc_attr( (string) $bs_gdpr_id ); ?>">
			<?php
			$bs_gdpr_text( 'title', __( 'Title', 'blazing-sun' ), false );
			$bs_gdpr_datetime( 'detected_at', __( 'Detected', 'blazing-sun' ), true );
			$bs_gdpr_datetime( 'occurred_at', __( 'Happened (if known)', 'blazing-sun' ) );
			$bs_gdpr_text( 'description', __( 'What happened', 'blazing-sun' ) );
			$bs_gdpr_text( 'data_categories', __( 'Kinds of data affected', 'blazing-sun' ) );
			$bs_gdpr_text( 'subjects_count', __( 'People affected (approx.)', 'blazing-sun' ), false );
			$bs_gdpr_text( 'records_count', __( 'Records affected (approx.)', 'blazing-sun' ), false );
			$bs_gdpr_text( 'consequences', __( 'Likely consequences', 'blazing-sun' ) );
			$bs_gdpr_text( 'measures', __( 'Measures taken or proposed', 'blazing-sun' ) );
			$bs_gdpr_select( 'risk', __( 'Risk to people', 'blazing-sun' ), $bs_gdpr_risks );
			$bs_gdpr_datetime( 'authority_notified_at', __( 'Authority notified', 'blazing-sun' ) );
			$bs_gdpr_text( 'authority_reference', __( 'Authority reference', 'blazing-sun' ), false );
			$bs_gdpr_text( 'delay_reason', __( 'Reason for a notice after 72 hours', 'blazing-sun' ) );
			$bs_gdpr_datetime( 'subjects_notified_at', __( 'People affected notified', 'blazing-sun' ) );
			$bs_gdpr_select( 'status', __( 'Status', 'blazing-sun' ), $bs_gdpr_statuses );
			?>
			<div class="bs-seo-form__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'blazing-sun' ); ?></button>
			</div>
		</form>
	</section>

	<?php if ( $bs_gdpr_id > 0 ) : ?>
		<section class="bs-admin-section bs-gdpr">
			<h2><?php esc_html_e( 'Notify the people affected', 'blazing-sun' ); ?></h2>
			<?php if ( null !== $bs_gdpr_sent ) : ?>
				<div class="bs-admin-notice bs-admin-notice--success" role="status">
					<?php
					/* translators: %d: number of emails */
					echo esc_html( sprintf( _n( '%d email sent.', '%d emails sent.', $bs_gdpr_sent, 'blazing-sun' ), $bs_gdpr_sent ) );
					?>
				</div>
			<?php endif; ?>
			<?php $bs_gdpr_form_open( 'bs_admin_gdpr_breach_notify' ); ?>
				<input type="hidden" name="record_id" value="<?php echo esc_attr( (string) $bs_gdpr_id ); ?>">
				<div class="bs-seo-field">
					<label for="bs_gdpr_n_subject"><?php esc_html_e( 'Subject', 'blazing-sun' ); ?></label>
					<input type="text" id="bs_gdpr_n_subject" name="subject" class="bs-seo-form__input" required value="<?php esc_attr_e( 'Important notice about your personal data', 'blazing-sun' ); ?>">
				</div>
				<div class="bs-seo-field">
					<label for="bs_gdpr_n_message"><?php esc_html_e( 'Message', 'blazing-sun' ); ?></label>
					<textarea id="bs_gdpr_n_message" name="message" rows="6" class="bs-seo-form__textarea" required></textarea>
					<p class="bs-seo-field__hint"><?php esc_html_e( 'Describe in clear language what happened, the likely consequences, what you did about it, what people can do, and who to contact (Art. 34(2)).', 'blazing-sun' ); ?></p>
				</div>
				<div class="bs-seo-field">
					<label for="bs_gdpr_n_to"><?php esc_html_e( 'Send to (user ids or email addresses, one per line; at most 500)', 'blazing-sun' ); ?></label>
					<textarea id="bs_gdpr_n_to" name="recipients" rows="4" class="bs-seo-form__textarea code" required></textarea>
				</div>
				<div class="bs-seo-form__actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Send notice', 'blazing-sun' ); ?></button>
				</div>
			</form>

			<?php $bs_gdpr_form_open( 'bs_admin_gdpr_breach', 'bs-gdpr-action' ); ?>
				<input type="hidden" name="record_id" value="<?php echo esc_attr( (string) $bs_gdpr_id ); ?>">
				<input type="hidden" name="op" value="delete">
				<label class="bs-gdpr-choice"><input type="checkbox" required><span><?php esc_html_e( 'Delete this breach record (only for one entered by mistake)', 'blazing-sun' ); ?></span></label>
				<button type="submit" class="button"><?php esc_html_e( 'Delete', 'blazing-sun' ); ?></button>
			</form>
		</section>
	<?php endif; ?>
	<?php
	return;
endif;
?>
<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Breaches', 'blazing-sun' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Record every personal data breach, even one you do not have to report (Art. 33(5)).', 'blazing-sun' ); ?></p>
	<p><a class="button" href="<?php echo esc_url( $bs_gdpr_url( 'breaches', array( 'bs_edit' => 'new' ) ) ); ?>"><?php esc_html_e( '+ Record a breach', 'blazing-sun' ); ?></a></p>
	<div class="bs-gdpr-log">
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Title', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Detected', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Risk', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Authority (72 hours)', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'People notified', 'blazing-sun' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php $bs_gdpr_all = $bs_gdpr_breaches->all(); ?>
				<?php if ( array() === $bs_gdpr_all ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No breaches recorded.', 'blazing-sun' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_gdpr_all as $bs_gdpr_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( $bs_gdpr_url( 'breaches', array( 'bs_edit' => (int) $bs_gdpr_row['id'] ) ) ); ?>"><?php echo esc_html( (string) $bs_gdpr_row['title'] ); ?></a></td>
						<td><?php echo esc_html( $bs_gdpr_date( $bs_gdpr_row['detected_at'] ) ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_risks[ $bs_gdpr_row['risk'] ] ?? (string) $bs_gdpr_row['risk'] ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_statuses[ $bs_gdpr_row['status'] ] ?? (string) $bs_gdpr_row['status'] ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_countdown( $bs_gdpr_row ) ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_date( $bs_gdpr_row['subjects_notified_at'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
