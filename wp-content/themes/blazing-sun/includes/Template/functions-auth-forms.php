<?php
/**
 * Auth Forms — global wrapper functions.
 *
 * Thin backward-compatible wrappers that delegate to BS_Auth_Forms.
 * All hook registrations have moved to BS_Template_Hooks::register_hooks().
 *
 * @package BlazingSun
 */

use BlazingSun\Template\AuthForms;


/**
 * Get the current authentication state data.
 *
 * @return array{is_logged_in: bool, display_name: string}
 */
function bs_get_auth_data(): array {
	return AuthForms::instance()->get_auth_data();
}

/**
 * Check if user management (login/register/profile) is enabled.
 *
 * @return bool
 */
function bs_user_management_enabled(): bool {
	return bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) );
}

/**
 * Check if email features are enabled.
 *
 * @return bool
 */
function bs_email_enabled(): bool {
	return bs_normalize_boolean( get_option( 'bs_email_enabled', 'on' ) );
}

/**
 * Render the auth links (login/register or profile/logout).
 *
 * @param string $extra_classes Extra classes for the wrapper.
 */
function bs_render_auth_links( string $extra_classes = '' ): void {
	if ( ! bs_user_management_enabled() ) {
		return;
	}

	$auth_data    = bs_get_auth_data();
	$is_logged_in = ! empty( $auth_data['is_logged_in'] );
	$display_name = isset( $auth_data['display_name'] ) ? $auth_data['display_name'] : '';

	$class = 'bs-al bs-df bs-aic';
	if ( is_string( $extra_classes ) && '' !== trim( $extra_classes ) ) {
		$class .= ' ' . trim( $extra_classes );
	}
	?>
	<div class="<?php echo esc_attr( $class ); ?>"
		data-rest-url="<?php echo esc_url( rest_url( 'blazing-sun-auth/v1/' ) ); ?>"
		data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
		data-cache-version="<?php echo esc_attr( wp_get_theme()->get( 'Version' ) ); ?>">
		<?php if ( $is_logged_in ) : ?>
			<span class="bs-al-gr"><?php echo esc_html( $display_name ); ?></span>
			<a href="<?php echo esc_url( bs_get_profile_page_url() ); ?>" class="bs-al-lk bs-al-lk-p"><?php esc_html_e( 'Profile', 'blazing-sun' ); ?></a>
			<span class="bs-al-sep">/</span>
			<a href="#" class="bs-al-lk bs-al-lk-o"
				data-blazing-sun-auth-action="logout"><?php esc_html_e( 'Log Out', 'blazing-sun' ); ?></a>
		<?php else : ?>
			<a href="<?php echo esc_url( bs_get_auth_page_url() ); ?>" class="bs-al-lk bs-al-lk-l"><?php esc_html_e( 'Login', 'blazing-sun' ); ?></a>
			<span class="bs-al-sep">/</span>
			<a href="<?php echo esc_url( bs_get_register_page_url() ); ?>" class="bs-al-lk bs-al-lk-r"><?php esc_html_e( 'Sign Up', 'blazing-sun' ); ?></a>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * REST API permission callback: accepts JWT or cookie auth.
 *
 * @return bool|\WP_Error
 */
function bs_jwt_or_cookie_permission_check( WP_REST_Request $request ) {
	return \BlazingSun\Services\JwtAuth::jwt_or_cookie_permission_check( $request );
}

/**
 * REST API permission callback: JWT auth only.
 *
 * @return bool|\WP_Error
 */
function bs_jwt_permission_check( WP_REST_Request $request ) {
	return \BlazingSun\Services\JwtAuth::jwt_permission_check( $request );
}

/**
 * Find a page by its template, optionally filtered by language.
 *
 * Checks the current page's language first to return the
 * correct translation. Falls back to any page with the template.
 *
 * @param string $template Template filename (e.g. 'login.php').
 * @return string Page permalink or empty string if not found.
 */
function bs_get_page_url_by_template( string $template ): string {
	assert( ! empty( $template ), 'template must not be empty' );
	assert( function_exists( 'get_posts' ), 'get_posts must exist' );

	$current_lang = '';
	$queried      = get_queried_object();

	if ( $queried instanceof WP_Post ) {
		$current_lang = get_post_meta( $queried->ID, 'bs_language', true );
	} elseif ( function_exists( 'bs_is_multilingual' ) && bs_is_multilingual() ) {
		// Not a page (store pages, REST, emails): the request's language, so /en/shop/ links to /en/profile/.
		$current_lang = bs_get_current_language();
	}

	/* Build meta query: template match + optional language filter */
	$meta_query = array(
		array(
			'key'   => '_wp_page_template',
			'value' => $template,
		),
	);

	if ( '' !== $current_lang ) {
		$meta_query[] = array(
			'key'   => 'bs_language',
			'value' => $current_lang,
		);
	}

	$pages = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_query'     => $meta_query,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);

	if ( ! empty( $pages ) ) {
		return get_permalink( $pages[0]->ID );
	}

	/* Fallback: any page with this template regardless of language */
	if ( '' !== $current_lang ) {
		$fallback = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'meta_key'       => '_wp_page_template',
				'meta_value'     => $template,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		if ( ! empty( $fallback ) ) {
			return get_permalink( $fallback[0]->ID );
		}
	}

	return '';
}

/**
 * Get the URL of the page using the "Login Register" template.
 */
function bs_get_auth_page_url(): string {
	return bs_get_page_url_by_template( 'login.php' );
}

/**
 * Get the URL of the page using the "Register" template.
 */
function bs_get_register_page_url(): string {
	return bs_get_page_url_by_template( 'register.php' );
}

/**
 * Get the URL of the page using the "Forgot Password" template.
 */
function bs_get_forgot_password_page_url(): string {
	return bs_get_page_url_by_template( 'forgot-password.php' );
}

/**
 * Whole login, register or forgot-password page: access checks, header, the auth card, footer.
 *
 * @param string $page 'login', 'register' or 'forgot-password'.
 */
function bs_render_auth_page( string $page ): void {
	$home_url      = function_exists( 'bs_get_language_home_url' ) ? bs_get_language_home_url() : home_url( '/' );
	$email_enabled = function_exists( 'bs_email_enabled' ) ? bs_email_enabled() : true;

	if ( function_exists( 'bs_user_management_enabled' ) && ! bs_user_management_enabled() ) {
		wp_safe_redirect( $home_url );
		exit;
	}
	if ( is_user_logged_in() && '' !== bs_get_profile_page_url() ) {
		wp_safe_redirect( bs_get_profile_page_url() );
		exit;
	}
	// Resetting a password needs e-mail.
	if ( 'forgot-password' === $page && ! $email_enabled ) {
		wp_safe_redirect( '' !== bs_get_auth_page_url() ? bs_get_auth_page_url() : $home_url );
		exit;
	}

	get_header();
	get_template_part(
		'template-parts/auth/page',
		null,
		array(
			'page'          => $page,
			'home_url'      => $home_url,
			'email_enabled' => $email_enabled,
		),
	);
	get_footer();
}

/**
 * Get the URL of the page using the "Profile" template.
 */
function bs_get_profile_page_url(): string {
	return bs_get_page_url_by_template( 'profile.php' );
}

/**
 * Address of a profile section in the current language, e.g. bs_profile_url( 'orders/12' ) → /en/profile/orders/12/.
 * Plugins that add profile sections (bs_profile_sections) build their links with it. '' when there is no profile page.
 *
 * @param string $path Section path below the profile page, '' for the profile page itself.
 */
function bs_profile_url( string $path = '' ): string {
	$page = bs_get_profile_page_url();
	$path = trim( $path, '/' );
	if ( '' === $page || '' === $path ) {
		return $page;
	}

	return trailingslashit( $page ) . $path . '/';
}
