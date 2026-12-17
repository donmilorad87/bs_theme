<?php
/**
 * Template Part: blocking notice for a signed-in user who has not accepted
 * the current terms / privacy policy version (spec §3.5). Printed only for
 * signed-in users, so it never reaches the static cache. policy-notice.ts
 * opens it and records the acceptance; signing out is the way out.
 *
 * $args: missing (array of documents: terms, privacy).
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\Policies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_rc_missing = isset( $args['missing'] ) && is_array( $args['missing'] ) ? $args['missing'] : array();
$bs_rc_urls    = array();
foreach ( ( new Policies() )->all() as $bs_rc_row ) {
	if ( ! isset( $bs_rc_urls[ $bs_rc_row['document'] ] ) ) {
		$bs_rc_urls[ $bs_rc_row['document'] ] = array( (string) $bs_rc_row['url'], (string) $bs_rc_row['summary_of_changes'], (int) $bs_rc_row['version'] );
	}
}
$bs_rc_names    = array(
	'terms'   => __( 'Terms and Conditions', 'blazing-sun' ),
	'privacy' => __( 'Privacy Policy', 'blazing-sun' ),
);
$bs_rc_fallback = array(
	'terms'   => function_exists( 'bs_get_page_url_by_slug' ) ? (string) bs_get_page_url_by_slug( 'terms-and-conditions' ) : '',
	'privacy' => (string) get_privacy_policy_url(),
);
?>
<dialog class="bs-ck-dlg bs-ck" id="bs-reconsent" data-bs-reconsent aria-labelledby="bs-rc-title"
	data-bs-rest="<?php echo esc_url( rest_url( 'blazing-sun-auth/v1/profile/accept' ) ); ?>"
	data-bs-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
	data-bs-fail="<?php esc_attr_e( 'Something went wrong. Please try again.', 'blazing-sun' ); ?>">
	<h2 class="bs-ck-ttl" id="bs-rc-title"><?php esc_html_e( 'We have updated our terms', 'blazing-sun' ); ?></h2>
	<p class="bs-ck-p"><?php esc_html_e( 'Please read and accept the new versions to continue using your account.', 'blazing-sun' ); ?></p>
	<ul class="bs-gr-docs">
		<?php foreach ( $bs_rc_missing as $bs_rc_document ) : ?>
			<?php
			list( $bs_rc_url, $bs_rc_summary, $bs_rc_version ) = $bs_rc_urls[ $bs_rc_document ] ?? array( '', '', 0 );
			$bs_rc_url = '' !== $bs_rc_url ? $bs_rc_url : ( $bs_rc_fallback[ $bs_rc_document ] ?? '' );
			/* translators: 1: document name, 2: version number */
			$bs_rc_label = sprintf( __( '%1$s, version %2$d', 'blazing-sun' ), $bs_rc_names[ $bs_rc_document ] ?? $bs_rc_document, $bs_rc_version );
			?>
			<li>
				<?php if ( '' !== $bs_rc_url ) : ?>
					<a href="<?php echo esc_url( $bs_rc_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $bs_rc_label ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $bs_rc_label ); ?>
				<?php endif; ?>
				<?php if ( '' !== $bs_rc_summary ) : ?>
					<br><small><?php echo esc_html( $bs_rc_summary ); ?></small>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="bs-gr-msg" data-bs-rc-msg role="alert"></p>
	<label class="bs-gr-ok">
		<input type="checkbox" data-bs-rc-ok>
		<span><?php esc_html_e( 'I have read and accept the new versions.', 'blazing-sun' ); ?></span>
	</label>
	<footer class="bs-ck-f">
		<a class="bs-ck-btn bs-ck-btn-o" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign out', 'blazing-sun' ); ?></a>
		<button type="button" class="bs-ck-btn" data-bs-rc-accept disabled><?php esc_html_e( 'Accept and continue', 'blazing-sun' ); ?></button>
	</footer>
</dialog>
