<?php
/**
 * The template for displaying the footer
 *
 * @package BlazingSun
 */

use BlazingSun\Sidebar\Sidebar;

$bs_footer_data            = bs_get_footer_data();
$footer_columns            = $bs_footer_data['footer_columns'];
$has_footer_widgets        = $bs_footer_data['has_footer_widgets'];
$footer_copyright          = $bs_footer_data['footer_copyright'];
$current_language          = $bs_footer_data['current_language'];
$languages_enabled         = $bs_footer_data['languages_enabled'];
$default_language          = $bs_footer_data['default_language'];
$bs_theme_toggle_enabled   = get_theme_mod( 'bs_theme_toggle_enabled', true );
$bs_theme_toggle_position  = get_theme_mod( 'bs_theme_toggle_position', 'header' );
$bs_theme_toggle_position  = is_string( $bs_theme_toggle_position ) ? $bs_theme_toggle_position : 'header';
$bs_lang_switcher_position = get_theme_mod( 'bs_lang_switcher_position', 'top_header' );
$bs_lang_switcher_position = is_string( $bs_lang_switcher_position ) ? $bs_lang_switcher_position : 'top_header';
$bs_lang_switcher_enabled  = function_exists( 'bs_is_multilingual' ) && bs_is_multilingual();
$bs_auth_links_position    = get_theme_mod( 'bs_auth_links_position', 'top_header' );
$bs_auth_links_position    = is_string( $bs_auth_links_position ) ? $bs_auth_links_position : 'top_header';
$bs_auth_links_enabled     = function_exists( 'bs_user_management_enabled' ) && bs_user_management_enabled();
$bs_search_position        = get_theme_mod( 'bs_search_position', 'header' );
$bs_search_position        = is_string( $bs_search_position ) ? $bs_search_position : 'header';
$bs_search_enabled         = bs_normalize_boolean( get_option( 'bs_search_enabled', '1' ) );

$bs_before_footer_sidebar     = $languages_enabled
	? 'before-footer-' . $current_language
	: 'before-footer';
$bs_before_footer_fallback    = 'before-footer-' . $default_language;
$bs_has_before_footer_widgets = is_active_sidebar( $bs_before_footer_sidebar ) ||
	(
		$languages_enabled &&
		$bs_before_footer_fallback !== $bs_before_footer_sidebar &&
		is_active_sidebar( $bs_before_footer_fallback )
	);

$bs_after_footer_sidebar     = $languages_enabled
	? 'after-footer-' . $current_language
	: 'after-footer';
$bs_after_footer_fallback    = 'after-footer-' . $default_language;
$bs_has_after_footer_widgets = is_active_sidebar( $bs_after_footer_sidebar ) ||
	(
		$languages_enabled &&
		$bs_after_footer_fallback !== $bs_after_footer_sidebar &&
		is_active_sidebar( $bs_after_footer_fallback )
	);
?>

			</div><!-- .bs-ly-c -->
			<?php
			// After the content in the HTML, so it is read first; CSS puts the left sidebar on the left.
			Sidebar::render( 'left' );
			Sidebar::render( 'right' );
			?>
		</div><!-- .bs-ly -->
	</div><!-- #bs-content -->

	<?php if ( $bs_has_before_footer_widgets ) : ?>
		<div class="bs-ft-w bs-ft-w-before" aria-label="<?php esc_attr_e( 'Before Footer Widgets', 'blazing-sun' ); ?>">
			<div class="bs-c">
				<?php
				if ( is_active_sidebar( $bs_before_footer_sidebar ) ) {
					dynamic_sidebar( $bs_before_footer_sidebar );
				} elseif ( $languages_enabled && $bs_before_footer_fallback !== $bs_before_footer_sidebar && is_active_sidebar( $bs_before_footer_fallback ) ) {
					dynamic_sidebar( $bs_before_footer_fallback );
				}
				?>
			</div>
		</div>
	<?php endif; ?>

	<footer id="bs-colophon" class="site-footer" role="contentinfo">
		<?php if ( $has_footer_widgets ) : ?>
			<div class="bs-ft-w" aria-label="<?php esc_attr_e( 'Footer Widgets', 'blazing-sun' ); ?>">
				<div class="bs-c">
					<div class="bs-ft-cols bs-ft-c<?php echo esc_attr( $footer_columns ); ?>">
						<?php for ( $i = 1; $i <= $footer_columns; $i++ ) : ?>
							<div class="bs-ft-col">
								<?php
								$bs_sidebar_id = $languages_enabled
									? 'footer-column-' . $i . '-' . $current_language
									: 'footer-column-' . $i;

								if ( is_active_sidebar( $bs_sidebar_id ) ) {
									dynamic_sidebar( $bs_sidebar_id );
								} elseif ( $languages_enabled && ! empty( $default_language ) ) {
									$bs_fallback_sidebar = 'footer-column-' . $i . '-' . $default_language;
									if ( $bs_fallback_sidebar !== $bs_sidebar_id && is_active_sidebar( $bs_fallback_sidebar ) ) {
										dynamic_sidebar( $bs_fallback_sidebar );
									}
								}
								?>
							</div>
						<?php endfor; ?>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $bs_theme_toggle_enabled ) && 'footer' === $bs_theme_toggle_position ) : ?>
			<div class="bs-ft-ctl bs-ft-ctl-t bs-df bs-jcc">
				<?php bs_render_theme_toggle( 'bs-tt-sa' ); ?>
			</div>
		<?php endif; ?>
		<?php if ( $bs_lang_switcher_enabled && 'footer' === $bs_lang_switcher_position ) : ?>
			<div class="bs-ft-ctl bs-ft-ctl-t bs-df bs-jcc">
				<?php bs_render_language_switcher(); ?>
			</div>
		<?php endif; ?>
		<?php if ( $bs_auth_links_enabled && 'footer' === $bs_auth_links_position ) : ?>
			<div class="bs-ft-ctl bs-ft-ctl-t bs-df bs-jcc">
				<?php bs_render_auth_links(); ?>
			</div>
		<?php endif; ?>
		<?php if ( $bs_search_enabled && 'footer' === $bs_search_position ) : ?>
			<div class="bs-ft-ctl bs-ft-ctl-t bs-df bs-jcc">
				<?php bs_render_search_bar(); ?>
			</div>
		<?php endif; ?>

		<div class="bs-ft-copy bs-tac bs-fs14">
			<div class="bs-c">
				<?php
				$bs_copyright_menu_location = bs_get_menu_location( 'footer-copyright-menu' );
				if ( has_nav_menu( $bs_copyright_menu_location ) ) :
					?>
					<nav class="bs-ft-nav bs-mb8" role="navigation" aria-label="<?php esc_attr_e( 'Footer Menu', 'blazing-sun' ); ?>">
						<?php
						wp_nav_menu(
							array(
								'theme_location' => $bs_copyright_menu_location,
								'depth'          => 1,
								'container'      => false,
								'menu_class'     => 'bs-ft-menu bs-df bs-fww bs-jcc bs-m0 bs-p0',
								'fallback_cb'    => false,
							)
						);
						?>
					</nav>
					<hr class="bs-ft-sep" aria-hidden="true">
				<?php endif; ?>
				<p class="bs-ft-copy-t bs-m0">
					<?php echo wp_kses_post( $footer_copyright ); ?>
				</p>
				<?php if ( ! empty( $bs_theme_toggle_enabled ) && 'bottom_footer' === $bs_theme_toggle_position ) : ?>
					<div class="bs-ft-ctl bs-ft-ctl-b bs-df bs-jcc">
						<?php bs_render_theme_toggle( 'bs-tt-sa' ); ?>
					</div>
				<?php endif; ?>
				<?php if ( $bs_lang_switcher_enabled && 'bottom_footer' === $bs_lang_switcher_position ) : ?>
					<div class="bs-ft-ctl bs-ft-ctl-b bs-df bs-jcc">
						<?php bs_render_language_switcher(); ?>
					</div>
				<?php endif; ?>
				<?php if ( $bs_auth_links_enabled && 'bottom_footer' === $bs_auth_links_position ) : ?>
					<div class="bs-ft-ctl bs-ft-ctl-b bs-df bs-jcc">
						<?php bs_render_auth_links(); ?>
					</div>
				<?php endif; ?>
				<?php if ( $bs_search_enabled && 'bottom_footer' === $bs_search_position ) : ?>
					<div class="bs-ft-ctl bs-ft-ctl-b bs-df bs-jcc">
						<?php bs_render_search_bar(); ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</footer>

	<?php if ( $bs_has_after_footer_widgets ) : ?>
		<div class="bs-ft-w bs-ft-w-after" aria-label="<?php esc_attr_e( 'After Footer Widgets', 'blazing-sun' ); ?>">
			<div class="bs-c">
				<?php
				if ( is_active_sidebar( $bs_after_footer_sidebar ) ) {
					dynamic_sidebar( $bs_after_footer_sidebar );
				} elseif ( $languages_enabled && $bs_after_footer_fallback !== $bs_after_footer_sidebar && is_active_sidebar( $bs_after_footer_fallback ) ) {
					dynamic_sidebar( $bs_after_footer_fallback );
				}
				?>
			</div>
		</div>
	<?php endif; ?>

	<?php
	$bs_btt_position = get_theme_mod( 'bs_back_to_top_position', 'right' );
	$bs_btt_markup   = bs_get_back_to_top_markup();

	$bs_theme_toggle_markup = '';
	if ( ! empty( $bs_theme_toggle_enabled ) ) {
		ob_start();
		bs_render_theme_toggle( 'bs-tt-sa' );
		$bs_theme_toggle_markup = ob_get_clean();
	}

	$bs_lang_switcher_markup = '';
	if ( $bs_lang_switcher_enabled ) {
		ob_start();
		bs_render_language_switcher();
		$bs_lang_switcher_markup = ob_get_clean();
	}

	$bs_auth_links_markup = '';
	if ( $bs_auth_links_enabled ) {
		ob_start();
		bs_render_auth_links();
		$bs_auth_links_markup = ob_get_clean();
	}

	$bs_search_markup = '';
	if ( $bs_search_enabled ) {
		$bs_search_markup = bs_render_search_bar( false );
	}

	$float_top_left     = '';
	$float_top_right    = '';
	$float_bottom_left  = '';
	$float_bottom_right = '';

	if ( ! empty( $bs_theme_toggle_enabled ) ) {
		if ( 'floating_top_left' === $bs_theme_toggle_position ) {
			$float_top_left .= $bs_theme_toggle_markup;
		} elseif ( 'floating_top_right' === $bs_theme_toggle_position ) {
			$float_top_right .= $bs_theme_toggle_markup;
		} elseif ( 'floating_bottom_left' === $bs_theme_toggle_position ) {
			$float_bottom_left .= $bs_theme_toggle_markup;
		} elseif ( 'floating_bottom_right' === $bs_theme_toggle_position ) {
			$float_bottom_right .= $bs_theme_toggle_markup;
		}
	}

	if ( $bs_lang_switcher_enabled ) {
		if ( 'floating_top_left' === $bs_lang_switcher_position ) {
			$float_top_left .= $bs_lang_switcher_markup;
		} elseif ( 'floating_top_right' === $bs_lang_switcher_position ) {
			$float_top_right .= $bs_lang_switcher_markup;
		} elseif ( 'floating_bottom_left' === $bs_lang_switcher_position ) {
			$float_bottom_left .= $bs_lang_switcher_markup;
		} elseif ( 'floating_bottom_right' === $bs_lang_switcher_position ) {
			$float_bottom_right .= $bs_lang_switcher_markup;
		}
	}

	if ( $bs_auth_links_enabled ) {
		if ( 'floating_top_left' === $bs_auth_links_position ) {
			$float_top_left .= $bs_auth_links_markup;
		} elseif ( 'floating_top_right' === $bs_auth_links_position ) {
			$float_top_right .= $bs_auth_links_markup;
		} elseif ( 'floating_bottom_left' === $bs_auth_links_position ) {
			$float_bottom_left .= $bs_auth_links_markup;
		} elseif ( 'floating_bottom_right' === $bs_auth_links_position ) {
			$float_bottom_right .= $bs_auth_links_markup;
		}
	}

	if ( $bs_search_enabled ) {
		if ( 'floating_top_left' === $bs_search_position ) {
			$float_top_left .= $bs_search_markup;
		} elseif ( 'floating_top_right' === $bs_search_position ) {
			$float_top_right .= $bs_search_markup;
		} elseif ( 'floating_bottom_left' === $bs_search_position ) {
			$float_bottom_left .= $bs_search_markup;
		} elseif ( 'floating_bottom_right' === $bs_search_position ) {
			$float_bottom_right .= $bs_search_markup;
		}
	}

	if ( 'left' === $bs_btt_position ) {
		$float_bottom_left .= $bs_btt_markup;
	} else {
		$float_bottom_right .= $bs_btt_markup;
	}

	if ( '' !== $float_top_left ) {
		bs_safe_html( '<div class="bs-fl bs-fl-tl bs-df bs-fdc">' . $float_top_left . '</div>' );
	}
	if ( '' !== $float_top_right ) {
		bs_safe_html( '<div class="bs-fl bs-fl-tr bs-df bs-fdc">' . $float_top_right . '</div>' );
	}
	if ( '' !== $float_bottom_left ) {
		bs_safe_html( '<div class="bs-fl bs-fl-bl bs-df bs-fdc">' . $float_bottom_left . '</div>' );
	}
	if ( '' !== $float_bottom_right ) {
		bs_safe_html( '<div class="bs-fl bs-fl-br bs-df bs-fdc">' . $float_bottom_right . '</div>' );
	}
	?>

</div><!-- #bs-page -->

<?php wp_footer(); ?>

</body>
</html>
