<?php
/**
 * GDPR admin page: a row of view links (dashboard, requests, consent log,
 * policies, processing register, breaches, settings) and the chosen view
 * from template-admin/partials/gdpr/. Every form posts to admin-post.php.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\Admin\GdprAdminController;
use BlazingSun\Gdpr\Admin\GdprRecordsController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_views = array(
	'dashboard' => __( 'Dashboard', 'blazing-sun' ),
	'requests'  => __( 'Requests', 'blazing-sun' ),
	'log'       => __( 'Consent log', 'blazing-sun' ),
	'policies'  => __( 'Policies', 'blazing-sun' ),
	'register'  => __( 'Processing register', 'blazing-sun' ),
	'breaches'  => __( 'Breaches', 'blazing-sun' ),
	'settings'  => __( 'Settings', 'blazing-sun' ),
);
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which view and which notice to show.
$bs_gdpr_view = isset( $_GET['bs_view'] ) ? sanitize_key( wp_unslash( $_GET['bs_view'] ) ) : '';
$bs_gdpr_view = in_array( $bs_gdpr_view, GdprAdminController::VIEWS, true ) ? $bs_gdpr_view : GdprAdminController::VIEWS[0];
$bs_gdpr_note = isset( $_GET['bs_saved'] ) ? 'saved' : ( isset( $_GET['bs_error'] ) ? 'error' : '' );
// phpcs:enable

// A refused form: its errors and entered values, kept for one view.
$bs_gdpr_form = get_transient( GdprRecordsController::FORM_TRANSIENT . get_current_user_id() );
$bs_gdpr_form = is_array( $bs_gdpr_form ) && 'error' === $bs_gdpr_note ? $bs_gdpr_form : array(
	'errors' => array(),
	'values' => array(),
);
delete_transient( GdprRecordsController::FORM_TRANSIENT . get_current_user_id() );

/** URL of a view of this page. */
$bs_gdpr_url = static function ( string $view, array $args = array() ): string {
	return admin_url( 'admin.php?page=bs-gdpr&' . http_build_query( array( 'bs_view' => $view ) + $args ) );
};

/** A UTC MySQL date shown in the site's time zone. */
$bs_gdpr_date = static function ( ?string $utc, string $format = 'Y-m-d H:i' ): string {
	return null === $utc || '' === $utc ? '—' : get_date_from_gmt( $utc, $format );
};

/** Opening tags of a small admin-post form with its nonce. */
$bs_gdpr_form_open = static function ( string $action, string $css_class = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $css_class ) . '">';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
};
?>
<nav class="bs-seo-tabs bs-gdpr-nav" aria-label="<?php esc_attr_e( 'GDPR sections', 'blazing-sun' ); ?>">
	<?php foreach ( $bs_gdpr_views as $bs_gdpr_view_id => $bs_gdpr_view_label ) : ?>
		<a class="bs-seo-tabs__label" href="<?php echo esc_url( $bs_gdpr_url( $bs_gdpr_view_id ) ); ?>" <?php echo $bs_gdpr_view_id === $bs_gdpr_view ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $bs_gdpr_view_label ); ?></a>
	<?php endforeach; ?>
</nav>

<?php if ( 'saved' === $bs_gdpr_note ) : ?>
	<div class="bs-admin-notice bs-admin-notice--success" role="status"><?php esc_html_e( 'Saved.', 'blazing-sun' ); ?></div>
<?php elseif ( 'error' === $bs_gdpr_note ) : ?>
	<div class="bs-admin-notice bs-admin-notice--error" role="alert">
		<?php if ( array() === $bs_gdpr_form['errors'] ) : ?>
			<?php esc_html_e( 'Nothing was saved.', 'blazing-sun' ); ?>
		<?php endif; ?>
		<?php foreach ( array_slice( (array) $bs_gdpr_form['errors'], 0, 20 ) as $bs_gdpr_error ) : ?>
			<p><?php echo esc_html( (string) $bs_gdpr_error ); ?></p>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<?php
require __DIR__ . '/gdpr/' . $bs_gdpr_view . '.php';
