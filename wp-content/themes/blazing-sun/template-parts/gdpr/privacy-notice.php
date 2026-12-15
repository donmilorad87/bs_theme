<?php
/**
 * Template Part: one-line privacy notice under forms that collect personal
 * data. Prints nothing unless GDPR mode is on and a privacy policy page is set.
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_privacy_url = \BlazingSun\Gdpr\GdprSettings::enabled() ? get_privacy_policy_url() : '';
if ( ! $bs_privacy_url ) {
	return;
}
?>
<p class="bs-ck-note bs-fs12">
	<?php esc_html_e( 'We use the details you enter here only to handle your request.', 'blazing-sun' ); ?>
	<a href="<?php echo esc_url( $bs_privacy_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'blazing-sun' ); ?></a>
</p>
