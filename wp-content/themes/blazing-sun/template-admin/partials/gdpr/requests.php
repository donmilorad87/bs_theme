<?php
/**
 * GDPR admin view "Requests": data-subject requests with filters, and one
 * request with its timeline and the actions on it (Art. 12, 15–22).
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\Admin\GdprAdminData;
use BlazingSun\Gdpr\GdprMailer;
use BlazingSun\Gdpr\RequestService;
use BlazingSun\Gdpr\RequestStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_store    = new RequestStore();
$bs_gdpr_statuses = array(
	'unverified'  => __( 'Email not confirmed', 'blazing-sun' ),
	'received'    => __( 'Received', 'blazing-sun' ),
	'in_progress' => __( 'In progress', 'blazing-sun' ),
	'extended'    => __( 'Extended', 'blazing-sun' ),
	'completed'   => __( 'Completed', 'blazing-sun' ),
	'rejected'    => __( 'Refused', 'blazing-sun' ),
);
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
$bs_gdpr_request_id = isset( $_GET['bs_request'] ) ? absint( $_GET['bs_request'] ) : 0;
$bs_gdpr_filters    = array(
	'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
	'type'   => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '',
);
$bs_gdpr_overdue    = ! empty( $_GET['bs_overdue'] );
// phpcs:enable
$bs_gdpr_filters['status'] = isset( $bs_gdpr_statuses[ $bs_gdpr_filters['status'] ] ) ? $bs_gdpr_filters['status'] : '';
$bs_gdpr_filters['type']   = in_array( $bs_gdpr_filters['type'], RequestService::TYPES, true ) ? $bs_gdpr_filters['type'] : '';

/** Status text, with "overdue" written out (not shown by colour only). */
$bs_gdpr_status = static function ( array $request ) use ( $bs_gdpr_statuses ): string {
	$label = $bs_gdpr_statuses[ $request['status'] ] ?? (string) $request['status'];

	/* translators: %s: request status */
	return RequestService::is_overdue( $request, time() ) ? sprintf( __( '%s — overdue', 'blazing-sun' ), $label ) : $label;
};

$bs_gdpr_request = $bs_gdpr_request_id > 0 ? $bs_gdpr_store->find( $bs_gdpr_request_id ) : null;

if ( null !== $bs_gdpr_request ) :
	$bs_gdpr_open = in_array( $bs_gdpr_request['status'], RequestService::OPEN, true );
	$bs_gdpr_rows = array(
		__( 'Reference', 'blazing-sun' )            => $bs_gdpr_request['uuid'],
		__( 'Type', 'blazing-sun' )                 => GdprMailer::type_label( (string) $bs_gdpr_request['type'] ),
		__( 'Status', 'blazing-sun' )               => $bs_gdpr_status( $bs_gdpr_request ),
		__( 'Email', 'blazing-sun' )                => $bs_gdpr_request['email'],
		__( 'Name', 'blazing-sun' )                 => $bs_gdpr_request['name'],
		__( 'Account', 'blazing-sun' )              => empty( $bs_gdpr_request['user_id'] ) ? '—' : '#' . (int) $bs_gdpr_request['user_id'],
		__( 'Details', 'blazing-sun' )              => $bs_gdpr_request['details'],
		__( 'Received', 'blazing-sun' )             => $bs_gdpr_date( $bs_gdpr_request['received_at'] ),
		__( 'Answer due', 'blazing-sun' )           => $bs_gdpr_date( RequestService::deadline( $bs_gdpr_request ) ),
		__( 'Reason for extension', 'blazing-sun' ) => $bs_gdpr_request['extension_reason'],
		__( 'Response', 'blazing-sun' )             => $bs_gdpr_request['response'],
	);
	?>
	<section class="bs-admin-section bs-gdpr">
		<p><a href="<?php echo esc_url( $bs_gdpr_url( 'requests' ) ); ?>">&larr; <?php esc_html_e( 'All requests', 'blazing-sun' ); ?></a></p>
		<h2><?php esc_html_e( 'Request', 'blazing-sun' ); ?></h2>
		<table class="wp-list-table widefat striped bs-gdpr-props">
			<tbody>
				<?php foreach ( $bs_gdpr_rows as $bs_gdpr_label => $bs_gdpr_value ) : ?>
					<tr><th scope="row"><?php echo esc_html( $bs_gdpr_label ); ?></th><td><?php echo nl2br( esc_html( (string) ( $bs_gdpr_value ?? '' ) ) ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h3><?php esc_html_e( 'Timeline', 'blazing-sun' ); ?></h3>
		<ol class="bs-gdpr-timeline">
			<?php foreach ( $bs_gdpr_store->events( (int) $bs_gdpr_request['id'] ) as $bs_gdpr_event ) : ?>
				<li>
					<time><?php echo esc_html( $bs_gdpr_date( $bs_gdpr_event['created_at'] ) ); ?></time>
					<strong><?php echo esc_html( $bs_gdpr_event['event'] ); ?></strong>
					<?php
					$bs_gdpr_actor = ctype_digit( (string) $bs_gdpr_event['actor'] ) ? get_userdata( (int) $bs_gdpr_event['actor'] ) : false;
					echo esc_html( '(' . ( $bs_gdpr_actor ? $bs_gdpr_actor->display_name : $bs_gdpr_event['actor'] ) . ')' );
					?>
					<?php if ( '' !== (string) $bs_gdpr_event['note'] ) : ?>
						<p><?php echo nl2br( esc_html( (string) $bs_gdpr_event['note'] ) ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>

		<h3><?php esc_html_e( 'Actions', 'blazing-sun' ); ?></h3>
		<div class="bs-gdpr-actions">
			<?php
			$bs_gdpr_action_form = static function ( string $op, string $label, string $text_label, bool $days ) use ( $bs_gdpr_form_open, $bs_gdpr_request ): void {
				$bs_gdpr_form_open( 'bs_admin_gdpr_request', 'bs-gdpr-action' );
				$id = 'bs_gdpr_' . $op . '_text';
				echo '<input type="hidden" name="request_id" value="' . esc_attr( (string) $bs_gdpr_request['id'] ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
				if ( '' !== $text_label ) {
					echo '<div class="bs-seo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $text_label ) . '</label><textarea id="' . esc_attr( $id ) . '" name="text" rows="3" class="bs-seo-form__textarea" required></textarea></div>';
				}
				if ( $days ) {
					echo '<div class="bs-seo-field"><label for="bs_gdpr_days">' . esc_html__( 'Extra days (1–60, at most 90 days after receipt)', 'blazing-sun' ) . '</label><input type="number" id="bs_gdpr_days" name="days" min="1" max="60" value="30" class="bs-seo-form__input bs-seo-form__input--small" required></div>';
				}
				echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
			};
	if ( $bs_gdpr_open ) {
		if ( 'received' === $bs_gdpr_request['status'] ) {
			$bs_gdpr_action_form( 'start', __( 'Start working on it', 'blazing-sun' ), '', false );
		}
		if ( 'extended' !== $bs_gdpr_request['status'] ) {
			$bs_gdpr_action_form( 'extend', __( 'Extend the deadline', 'blazing-sun' ), __( 'Reason (sent to the person)', 'blazing-sun' ), true );
		}
		$bs_gdpr_action_form( 'complete', __( 'Complete', 'blazing-sun' ), __( 'Response (sent to the person)', 'blazing-sun' ), false );
		$bs_gdpr_action_form( 'reject', __( 'Refuse', 'blazing-sun' ), __( 'Reason for refusing (sent to the person)', 'blazing-sun' ), false );
	}
			$bs_gdpr_action_form( 'note', __( 'Add note', 'blazing-sun' ), __( 'Internal note', 'blazing-sun' ), false );
	?>

			<?php $bs_gdpr_form_open( 'bs_admin_gdpr_request_export', 'bs-gdpr-action' ); ?>
				<input type="hidden" name="request_id" value="<?php echo esc_attr( (string) $bs_gdpr_request['id'] ); ?>">
				<p class="description"><?php esc_html_e( 'Runs every exporter for this email address and downloads a ZIP (JSON + HTML).', 'blazing-sun' ); ?></p>
				<button type="submit" class="button"><?php esc_html_e( 'Export data for this person', 'blazing-sun' ); ?></button>
			</form>

			<?php $bs_gdpr_form_open( 'bs_admin_gdpr_request_erase', 'bs-gdpr-action' ); ?>
				<input type="hidden" name="request_id" value="<?php echo esc_attr( (string) $bs_gdpr_request['id'] ); ?>">
				<label class="bs-gdpr-choice">
					<input type="checkbox" name="confirm" value="1" required>
					<span><?php esc_html_e( 'Delete everything the site stores about this email address. Consent proof is kept anonymised. This cannot be undone.', 'blazing-sun' ); ?></span>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Run erasure', 'blazing-sun' ); ?></button>
			</form>
		</div>
	</section>
	<?php
	return;
endif;

$bs_gdpr_list = $bs_gdpr_store->list( array_filter( $bs_gdpr_filters ) );
if ( $bs_gdpr_overdue ) {
	$bs_gdpr_list = GdprAdminData::overdue_only( $bs_gdpr_list, time() );
}
?>
<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Requests', 'blazing-sun' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Answer within one month of receipt; once, you may extend by up to two more months when the request is complex (Art. 12(3)). Dates are in the site time zone.', 'blazing-sun' ); ?></p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bs-gdpr-filters">
		<input type="hidden" name="page" value="bs-gdpr">
		<input type="hidden" name="bs_view" value="requests">
		<div class="bs-seo-field">
			<label for="bs_gdpr_f_status"><?php esc_html_e( 'Status', 'blazing-sun' ); ?></label>
			<select id="bs_gdpr_f_status" name="status" class="bs-seo-form__select">
				<option value=""><?php esc_html_e( 'All', 'blazing-sun' ); ?></option>
				<?php foreach ( $bs_gdpr_statuses as $bs_gdpr_key => $bs_gdpr_label ) : ?>
					<option value="<?php echo esc_attr( $bs_gdpr_key ); ?>" <?php selected( $bs_gdpr_filters['status'], $bs_gdpr_key ); ?>><?php echo esc_html( $bs_gdpr_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_f_type"><?php esc_html_e( 'Type', 'blazing-sun' ); ?></label>
			<select id="bs_gdpr_f_type" name="type" class="bs-seo-form__select">
				<option value=""><?php esc_html_e( 'All', 'blazing-sun' ); ?></option>
				<?php foreach ( RequestService::TYPES as $bs_gdpr_key ) : ?>
					<option value="<?php echo esc_attr( $bs_gdpr_key ); ?>" <?php selected( $bs_gdpr_filters['type'], $bs_gdpr_key ); ?>><?php echo esc_html( GdprMailer::type_label( $bs_gdpr_key ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<label class="bs-gdpr-choice"><input type="checkbox" name="bs_overdue" value="1" <?php checked( $bs_gdpr_overdue ); ?>><span><?php esc_html_e( 'Overdue only', 'blazing-sun' ); ?></span></label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'blazing-sun' ); ?></button>
	</form>

	<div class="bs-gdpr-log">
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Reference', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Email', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Received', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Answer due', 'blazing-sun' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_gdpr_list ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No requests.', 'blazing-sun' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_gdpr_list as $bs_gdpr_row ) : ?>
					<tr<?php echo RequestService::is_overdue( $bs_gdpr_row, time() ) ? ' class="bs-gdpr-overdue"' : ''; ?>>
						<td><a href="<?php echo esc_url( $bs_gdpr_url( 'requests', array( 'bs_request' => (int) $bs_gdpr_row['id'] ) ) ); ?>"><code><?php echo esc_html( substr( (string) $bs_gdpr_row['uuid'], 0, 8 ) ); ?></code></a></td>
						<td><?php echo esc_html( GdprMailer::type_label( (string) $bs_gdpr_row['type'] ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_gdpr_row['email'] ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_status( $bs_gdpr_row ) ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_date( $bs_gdpr_row['received_at'] ) ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_date( RequestService::deadline( $bs_gdpr_row ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
