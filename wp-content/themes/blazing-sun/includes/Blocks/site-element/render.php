<?php
/**
 * BS Site Element — Dynamic block render.
 *
 * Bridges the theme's PHP header/footer pieces into block template parts,
 * so a block template shows the same logo, menus and controls as header.php
 * and footer.php. Where a piece sits is decided by where the block is placed;
 * the Customizer "position" settings only apply to the PHP templates.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_element = isset( $attributes['element'] ) ? (string) $attributes['element'] : '';

ob_start();
switch ( $bs_element ) {
	case 'logo':
		$bs_logo_id = (int) bs_get_header_data()['logo_id'];
		?>
		<div class="bs-hd-lg">
			<a href="<?php echo esc_url( bs_get_language_home_url() ); ?>" rel="home" aria-label="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
				<?php if ( $bs_logo_id > 0 ) : ?>
					<?php bs_safe_html( bs_get_attachment_image( $bs_logo_id, 'full', array( 'alt' => get_bloginfo( 'name' ) ) ) ); ?>
				<?php else : ?>
					<span class="site-title-text"><?php bloginfo( 'name' ); ?></span>
				<?php endif; ?>
			</a>
		</div>
		<?php
		break;

	case 'topbar-contact':
		$bs_header = bs_get_header_data();
		if ( '' !== (string) $bs_header['topbar_text1'] ) {
			echo '<span class="bs-tb-t1">' . esc_html( $bs_header['topbar_text1'] ) . '</span>';
		}
		if ( '' !== (string) $bs_header['topbar_phone'] ) {
			echo '<a class="bs-tb-ph bs-tb-t2" href="' . esc_attr( 'tel:' . preg_replace( '/[^0-9+.]/', '', $bs_header['topbar_phone'] ) ) . '">'
				. esc_html( $bs_header['topbar_phone'] ) . '</a>';
		}
		break;

	case 'main-menu':
		?>
		<nav id="bs-site-navigation" class="bs-hd-nav bs-nav bs-df bs-aic" aria-label="<?php esc_attr_e( 'Main Menu', 'blazing-sun' ); ?>">
			<button class="bs-nav-tg bs-cur-p bs-fs14" aria-controls="primary-menu" aria-expanded="false">
				<span class="screen-reader-text"><?php esc_html_e( 'Menu', 'blazing-sun' ); ?></span>
				&#9776;
			</button>
			<?php
			wp_nav_menu(
				array(
					'theme_location' => bs_get_menu_location( 'main-menu' ),
					'menu_id'        => 'primary-menu',
					'container'      => false,
					'menu_class'     => 'menu bs-df bs-aic bs-m0 bs-p0',
					'fallback_cb'    => false,
				)
			);
			?>
		</nav>
		<?php
		break;

	case 'top-bar-menu':
		wp_nav_menu(
			array(
				'theme_location' => bs_get_menu_location( 'top-bar-menu' ),
				'depth'          => 1,
				'container'      => false,
				'menu_class'     => 'menu bs-df bs-aic bs-m0 bs-p0',
				'fallback_cb'    => false,
			)
		);
		break;

	case 'footer-menu':
		$bs_footer_menu = bs_get_menu_location( 'footer-copyright-menu' );
		if ( has_nav_menu( $bs_footer_menu ) ) {
			echo '<nav class="bs-ft-nav" aria-label="' . esc_attr__( 'Footer Menu', 'blazing-sun' ) . '">';
			wp_nav_menu(
				array(
					'theme_location' => $bs_footer_menu,
					'depth'          => 1,
					'container'      => false,
					'menu_class'     => 'bs-ft-menu bs-df bs-fww bs-jcc bs-m0 bs-p0',
					'fallback_cb'    => false,
				)
			);
			echo '</nav>';
		}
		break;

	case 'auth-links':
		bs_render_auth_links();
		break;

	case 'language-switcher':
		bs_render_language_switcher();
		break;

	case 'search':
		if ( bs_normalize_boolean( get_option( 'bs_search_enabled', '1' ) ) ) {
			bs_render_search_bar();
		}
		break;

	case 'theme-toggle':
		bs_render_theme_toggle();
		break;

	case 'breadcrumbs':
		if ( bs_normalize_boolean( get_option( 'bs_seo_global_breadcrumb_enabled', '' ) ) && ! is_front_page() ) {
			echo '<div class="bs-bc" role="navigation">';
			bs_seo_breadcrumbs();
			echo '</div>';
		}
		break;

	case 'copyright':
		echo '<p class="bs-ft-copy-t bs-m0">' . wp_kses_post( bs_get_footer_data()['footer_copyright'] ) . '</p>';
		break;

	case 'back-to-top':
		$bs_btt_side = 'left' === get_theme_mod( 'bs_back_to_top_position', 'right' ) ? 'bs-fl-bl' : 'bs-fl-br';
		bs_safe_html( '<div class="bs-fl ' . $bs_btt_side . ' bs-df bs-fdc">' . bs_get_back_to_top_markup() . '</div>' );
		break;

	case 'author-profile':
		$bs_author = get_queried_object();
		if ( $bs_author instanceof WP_User ) {
			echo '<div class="bs-author bs-flow">' . get_avatar( $bs_author->ID, 128 )
				. '<h1 class="entry-title">' . esc_html( $bs_author->display_name ) . '</h1>'
				. '<div class="bs-author-bio">' . wp_kses_post( wpautop( (string) $bs_author->description ) ) . '</div></div>';
		}
		break;

	case 'contact-section':
		bs_render_contact_section();
		break;
}
$bs_element_html = trim( (string) ob_get_clean() );

if ( '' === $bs_element_html ) {
	return;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() is pre-escaped by core; the element markup above is escaped where it is built.
echo '<div ' . get_block_wrapper_attributes() . '>' . $bs_element_html . '</div>';
