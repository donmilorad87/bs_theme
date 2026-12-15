<?php
/**
 * The auth card shared by the login, register and forgot-password pages.
 * Each page holds only its own forms; the script goes to another page's
 * address (data-*-url) when a form is not here.
 *
 * @package BlazingSun
 *
 * @var array{page:string, home_url:string, email_enabled:bool} $args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_auth_page  = (string) ( $args['page'] ?? 'login' );
$bs_auth_email = (bool) ( $args['email_enabled'] ?? true );
$bs_auth_urls  = array(
	'login'           => bs_get_auth_page_url(),
	'register'        => bs_get_register_page_url(),
	'forgot-password' => bs_get_forgot_password_page_url(),
);

// The page's own form first (shown), then the follow-up steps that need e-mail.
$bs_auth_follow_ups = array(
	'login'           => array( 'activation-code' ),
	'register'        => array( 'activation-code' ),
	'forgot-password' => array( 'reset-code', 'reset-password' ),
);
$bs_auth_panels     = array_merge( array( $bs_auth_page ), $bs_auth_email ? ( $bs_auth_follow_ups[ $bs_auth_page ] ?? array() ) : array() );
$bs_auth_has_tabs   = 'forgot-password' !== $bs_auth_page;
$bs_auth_tabs       = array(
	'login'    => __( 'Sign In', 'blazing-sun' ),
	'register' => __( 'Register', 'blazing-sun' ),
);
?>

<section class="bs-ap bs-df bs-aic bs-jcc">
	<div class="bs-ac"
		data-rest-url="<?php echo esc_url( rest_url( 'blazing-sun-auth/v1/' ) ); ?>"
		data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
		data-cache-version="<?php echo esc_attr( (string) wp_get_theme()->get( 'Version' ) ); ?>"
		data-home-url="<?php echo esc_url( (string) ( $args['home_url'] ?? home_url( '/' ) ) ); ?>"
		data-login-url="<?php echo esc_url( $bs_auth_urls['login'] ); ?>"
		data-register-url="<?php echo esc_url( $bs_auth_urls['register'] ); ?>"
		data-forgot-password-url="<?php echo esc_url( $bs_auth_urls['forgot-password'] ); ?>"
		data-email-enabled="<?php echo esc_attr( $bs_auth_email ? '1' : '0' ); ?>">

		<nav class="bs-ac-tabs bs-df bs-mb24<?php echo $bs_auth_has_tabs ? '' : ' bs-dn'; ?>" aria-label="<?php esc_attr_e( 'Account', 'blazing-sun' ); ?>">
			<?php foreach ( $bs_auth_tabs as $bs_auth_tab => $bs_auth_label ) : ?>
				<a class="bs-ac-tab bs-fs14<?php echo $bs_auth_tab === $bs_auth_page ? ' bs-ac-tab-a' : ''; ?>"
					href="<?php echo esc_url( $bs_auth_urls[ $bs_auth_tab ] ); ?>"
					<?php echo $bs_auth_tab === $bs_auth_page ? 'aria-current="page"' : ''; ?>>
					<?php echo esc_html( $bs_auth_label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="bs-ac-back bs-mb16<?php echo $bs_auth_has_tabs ? ' bs-dn' : ''; ?>" data-blazing-sun-auth-back-bar>
			<a class="bs-ac-back-btn bs-df bs-aic" href="<?php echo esc_url( $bs_auth_urls['login'] ); ?>" data-blazing-sun-auth-action="back-to-login">
				<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
				<span><?php esc_html_e( 'Return to Sign In', 'blazing-sun' ); ?></span>
			</a>
		</div>

		<?php foreach ( $bs_auth_panels as $bs_auth_index => $bs_auth_panel ) : ?>
			<div class="bs-ac-pan<?php echo 0 === $bs_auth_index ? ' bs-ac-pan-a' : ' bs-dn'; ?>" data-bs-af="<?php echo esc_attr( $bs_auth_panel ); ?>">
				<?php get_template_part( 'template-parts/auth/' . $bs_auth_panel ); ?>
			</div>
		<?php endforeach; ?>

	</div>
</section>
