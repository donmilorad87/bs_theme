<?php
/**
 * Template Name: Profile
 *
 * User profile page for logged-in users. Plugins add sections (orders, addresses, …) through the
 * bs_profile_sections filter; they get their own addresses below the page (/profile/orders/12/).
 * Without any, the page is the single profile card.
 *
 * @package BlazingSun
 */

use BlazingSun\Profile\ProfileSections;

assert( function_exists( 'is_user_logged_in' ), 'is_user_logged_in must exist' );
assert( function_exists( 'wp_safe_redirect' ), 'wp_safe_redirect must exist' );

if ( function_exists( 'bs_user_management_enabled' ) && ! bs_user_management_enabled() ) {
	$bs_home = function_exists( 'bs_get_language_home_url' ) ? bs_get_language_home_url() : home_url( '/' );
	wp_safe_redirect( $bs_home );
	exit;
}

/* Redirect non-logged-in users to auth page, coming back to the requested section after signing in */
if ( ! is_user_logged_in() ) {
	$bs_auth_url = bs_get_auth_page_url();
	if ( $bs_auth_url ) {
		$bs_requested = isset( $_SERVER['REQUEST_URI'] ) ? home_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : bs_get_profile_page_url();
		wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $bs_requested ), $bs_auth_url ) );
		exit;
	}
}

// Sections and the panel are worked out before any output: a section may handle its form and redirect.
$bs_sections = ProfileSections::collect();
$bs_view     = ProfileSections::view( $bs_sections, (string) get_query_var( ProfileSections::QUERY_VAR ) );
if ( null === $bs_view ) {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	include get_query_template( '404' );
	exit;
}
$bs_own_card = null === $bs_view['panel'] && ( 'plain' === $bs_view['mode'] || ProfileSections::OWN === $bs_view['current'] );
/**
 * Extra fields in the "Personal information" panel (HTML; escaped by the plugin). Called before any output.
 *
 * @param string $html HTML so far.
 */
$bs_details = $bs_own_card ? (string) apply_filters( ProfileSections::DETAILS_FILTER, '' ) : '';

get_header();

$bs_rest_url      = esc_attr( rest_url( 'blazing-sun-auth/v1/' ) );
$bs_nonce         = esc_attr( wp_create_nonce( 'wp_rest' ) );
$bs_cache_version = esc_attr( wp_get_theme()->get( 'Version' ) );
$bs_auth_url      = esc_attr( bs_get_auth_page_url() );
$bs_hub           = 'hub' === $bs_view['mode'];
?>

<section class="bs-pr bs-df bs-jcc<?php echo $bs_hub ? '' : ' bs-aic'; ?>">
	<div class="bs-pr-c<?php echo $bs_hub ? ' bs-pr-c--hub' : ''; ?>"
		data-rest-url="<?php echo esc_url( $bs_rest_url ); ?>"
		data-nonce="<?php echo esc_attr( $bs_nonce ); ?>"
		data-cache-version="<?php echo esc_attr( $bs_cache_version ); ?>"
		data-auth-url="<?php echo esc_url( $bs_auth_url ); ?>">

		<?php
		if ( $bs_hub ) {
			get_template_part(
				'template-parts/auth/profile-hub',
				null,
				array(
					'sections' => $bs_sections,
					'view'     => $bs_view,
					'details'  => $bs_details,
				)
			);
		} else {
			get_template_part( 'template-parts/auth/profile', null, array( 'details' => $bs_details ) );
		}
		?>

	</div>
</section>

<?php
get_footer();
