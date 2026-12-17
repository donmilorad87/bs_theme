<?php
/**
 * GDPR admin view "Consent log": search the proof of consent by consent
 * id, user, email and date; one record with everything stored; CSV export.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\Admin\GdprAdminController;
use BlazingSun\Gdpr\Admin\GdprAdminData;
use BlazingSun\Gdpr\ConsentLog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_log = new ConsentLog();
// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only search; each filter is validated in consent_filters().
$bs_gdpr_query   = wp_unslash( $_GET );
$bs_gdpr_consent = isset( $_GET['bs_consent'] ) ? absint( $_GET['bs_consent'] ) : 0;
// phpcs:enable
$bs_gdpr_filters = GdprAdminData::consent_filters( $bs_gdpr_query );
$bs_gdpr_record  = $bs_gdpr_consent > 0 ? $bs_gdpr_log->find( $bs_gdpr_consent ) : null;
$bs_gdpr_field   = static fn( string $name ): string => sanitize_text_field( (string) ( $bs_gdpr_query[ $name ] ?? '' ) );

if ( null !== $bs_gdpr_record ) :
	$bs_gdpr_labels = array(
		'created_at'     => __( 'Date (UTC)', 'blazing-sun' ),
		'consent_id'     => __( 'Consent ID', 'blazing-sun' ),
		'user_id'        => __( 'User', 'blazing-sun' ),
		'action'         => __( 'Action', 'blazing-sun' ),
		'categories'     => __( 'Categories allowed as a whole', 'blazing-sun' ),
		'choices'        => __( 'Services allowed', 'blazing-sun' ),
		'version'        => __( 'Consent version', 'blazing-sun' ),
		'policy_version' => __( 'Privacy policy version', 'blazing-sun' ),
		'banner_hash'    => __( 'Banner text hash (SHA-256)', 'blazing-sun' ),
		'locale'         => __( 'Language', 'blazing-sun' ),
		'page'           => __( 'Page', 'blazing-sun' ),
		'ip'             => __( 'IP (shortened)', 'blazing-sun' ),
		'user_agent'     => __( 'Browser', 'blazing-sun' ),
	);
	?>
	<section class="bs-admin-section bs-gdpr">
		<p><a href="<?php echo esc_url( $bs_gdpr_url( 'log' ) ); ?>">&larr; <?php esc_html_e( 'Consent log', 'blazing-sun' ); ?></a></p>
		<h2><?php esc_html_e( 'Proof of consent', 'blazing-sun' ); ?></h2>
		<table class="wp-list-table widefat striped bs-gdpr-props">
			<tbody>
				<?php foreach ( $bs_gdpr_labels as $bs_gdpr_key => $bs_gdpr_label ) : ?>
					<tr><th scope="row"><?php echo esc_html( $bs_gdpr_label ); ?></th><td><code><?php echo esc_html( (string) ( $bs_gdpr_record[ $bs_gdpr_key ] ?? '' ) ); ?></code></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'An empty user and IP mean the person asked for their data to be erased; the record is kept anonymised as proof.', 'blazing-sun' ); ?></p>
	</section>
	<?php
	return;
endif;

$bs_gdpr_rows   = $bs_gdpr_log->search( $bs_gdpr_filters, 100 );
$bs_gdpr_export = wp_nonce_url( admin_url( 'admin-post.php?' . http_build_query( array( 'action' => GdprAdminController::EXPORT_ACTION ) + array_intersect_key( $bs_gdpr_query, array_flip( array( 'consent_id', 'user', 'from', 'to' ) ) ) ) ), GdprAdminController::EXPORT_ACTION );
?>
<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Consent log', 'blazing-sun' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Every choice a visitor saves is recorded as proof of consent. The latest 100 matches are shown; the CSV holds up to 5000.', 'blazing-sun' ); ?>
		<a href="<?php echo esc_url( $bs_gdpr_export ); ?>"><?php esc_html_e( 'Download as CSV', 'blazing-sun' ); ?></a>
	</p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bs-gdpr-filters">
		<input type="hidden" name="page" value="bs-gdpr">
		<input type="hidden" name="bs_view" value="log">
		<div class="bs-seo-field">
			<label for="bs_gdpr_f_id"><?php esc_html_e( 'Consent ID', 'blazing-sun' ); ?></label>
			<input type="text" id="bs_gdpr_f_id" name="consent_id" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_field( 'consent_id' ) ); ?>">
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_f_user"><?php esc_html_e( 'User id or email', 'blazing-sun' ); ?></label>
			<input type="text" id="bs_gdpr_f_user" name="user" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_field( 'user' ) ); ?>">
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_f_from"><?php esc_html_e( 'From', 'blazing-sun' ); ?></label>
			<input type="date" id="bs_gdpr_f_from" name="from" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_field( 'from' ) ); ?>">
		</div>
		<div class="bs-seo-field">
			<label for="bs_gdpr_f_to"><?php esc_html_e( 'To', 'blazing-sun' ); ?></label>
			<input type="date" id="bs_gdpr_f_to" name="to" class="bs-seo-form__input" value="<?php echo esc_attr( $bs_gdpr_field( 'to' ) ); ?>">
		</div>
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'blazing-sun' ); ?></button>
	</form>

	<div class="bs-gdpr-log">
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date (UTC)', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Consent ID', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'User', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Action', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Allowed', 'blazing-sun' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Version', 'blazing-sun' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_gdpr_rows ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No consent recorded yet.', 'blazing-sun' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_gdpr_rows as $bs_gdpr_entry ) : ?>
					<?php $bs_gdpr_allowed = trim( ( $bs_gdpr_entry['categories'] ?? '' ) . ',' . $bs_gdpr_entry['choices'], ',' ); ?>
					<tr>
						<td><a href="<?php echo esc_url( $bs_gdpr_url( 'log', array( 'bs_consent' => (int) $bs_gdpr_entry['id'] ) ) ); ?>"><?php echo esc_html( $bs_gdpr_entry['created_at'] ); ?></a></td>
						<td><code><?php echo esc_html( $bs_gdpr_entry['consent_id'] ); ?></code></td>
						<td><?php echo esc_html( (int) $bs_gdpr_entry['user_id'] > 0 ? '#' . (int) $bs_gdpr_entry['user_id'] : '—' ); ?></td>
						<td><?php echo esc_html( (string) ( $bs_gdpr_entry['action'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( '' === $bs_gdpr_allowed ? __( 'Necessary only', 'blazing-sun' ) : $bs_gdpr_allowed ); ?></td>
						<td><?php echo esc_html( $bs_gdpr_entry['version'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
