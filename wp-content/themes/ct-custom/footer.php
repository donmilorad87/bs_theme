<?php
/**
 * The template for displaying the footer
 *
 * @package BS_Custom
 */

extract( bs_custom_get_footer_data() );
$bs_theme_toggle_enabled  = get_theme_mod( 'bs_theme_toggle_enabled', true );
$bs_theme_toggle_position = get_theme_mod( 'bs_theme_toggle_position', 'header' );
$bs_theme_toggle_position = is_string( $bs_theme_toggle_position ) ? $bs_theme_toggle_position : 'header';
$bs_lang_switcher_position = get_theme_mod( 'bs_lang_switcher_position', 'top_header' );
$bs_lang_switcher_position = is_string( $bs_lang_switcher_position ) ? $bs_lang_switcher_position : 'top_header';
$bs_lang_switcher_enabled  = function_exists( 'bs_is_multilingual' ) && bs_is_multilingual();
$bs_auth_links_position = get_theme_mod( 'bs_auth_links_position', 'top_header' );
$bs_auth_links_position = is_string( $bs_auth_links_position ) ? $bs_auth_links_position : 'top_header';
$bs_auth_links_enabled  = function_exists( 'bs_user_management_enabled' ) && bs_user_management_enabled();

$bs_before_footer_sidebar = $languages_enabled
    ? 'before-footer-' . $current_language
    : 'before-footer';
$bs_before_footer_fallback = 'before-footer-' . $default_language;
$bs_has_before_footer_widgets = is_active_sidebar( $bs_before_footer_sidebar ) ||
    (
        $languages_enabled &&
        $bs_before_footer_fallback !== $bs_before_footer_sidebar &&
        is_active_sidebar( $bs_before_footer_fallback )
    );

$bs_after_footer_sidebar = $languages_enabled
    ? 'after-footer-' . $current_language
    : 'after-footer';
$bs_after_footer_fallback = 'after-footer-' . $default_language;
$bs_has_after_footer_widgets = is_active_sidebar( $bs_after_footer_sidebar ) ||
    (
        $languages_enabled &&
        $bs_after_footer_fallback !== $bs_after_footer_sidebar &&
        is_active_sidebar( $bs_after_footer_fallback )
    );
?>

            </div><!-- .bs-ly-c -->
            <?php bs_sidebar_render( 'right' ); ?>
        </div><!-- .bs-ly -->
    </div><!-- #content -->

    <?php if ( $bs_has_before_footer_widgets ) : ?>
        <div class="bs-ft-w bs-ft-w-before" aria-label="<?php esc_attr_e( 'Before Footer Widgets', 'ct-custom' ); ?>">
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

    <footer id="colophon" class="site-footer" role="contentinfo">
        <?php if ( $has_footer_widgets ) : ?>
            <div class="bs-ft-w" aria-label="<?php esc_attr_e( 'Footer Widgets', 'ct-custom' ); ?>">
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
            <div class="bs-ft-ctl bs-ft-ctl-t df jcc">
                <?php bs_custom_render_theme_toggle( 'bs-tt-sa' ); ?>
            </div>
        <?php endif; ?>
        <?php if ( $bs_lang_switcher_enabled && 'footer' === $bs_lang_switcher_position ) : ?>
            <div class="bs-ft-ctl bs-ft-ctl-t df jcc">
                <?php bs_custom_render_language_switcher(); ?>
            </div>
        <?php endif; ?>
        <?php if ( $bs_auth_links_enabled && 'footer' === $bs_auth_links_position ) : ?>
            <div class="bs-ft-ctl bs-ft-ctl-t df jcc">
                <?php bs_custom_render_auth_links(); ?>
            </div>
        <?php endif; ?>

        <div class="bs-ft-copy tac fs14">
            <div class="bs-c">
                <?php
                $bs_copyright_menu_location = bs_get_menu_location( 'footer-copyright-menu' );
                if ( has_nav_menu( $bs_copyright_menu_location ) ) :
                ?>
                    <nav class="bs-ft-nav mb8" role="navigation" aria-label="<?php esc_attr_e( 'Footer Menu', 'ct-custom' ); ?>">
                        <?php
                        wp_nav_menu( array(
                            'theme_location' => $bs_copyright_menu_location,
                            'depth'          => 1,
                            'container'      => false,
                            'menu_class'     => 'bs-ft-menu df fww jcc m0 p0',
                            'fallback_cb'    => false,
                        ) );
                        ?>
                    </nav>
                    <hr class="bs-ft-sep" aria-hidden="true">
                <?php endif; ?>
                <p class="bs-ft-copy-t m0">
                    <?php echo wp_kses_post( $footer_copyright ); ?>
                </p>
                <?php if ( ! empty( $bs_theme_toggle_enabled ) && 'bottom_footer' === $bs_theme_toggle_position ) : ?>
                    <div class="bs-ft-ctl bs-ft-ctl-b df jcc">
                        <?php bs_custom_render_theme_toggle( 'bs-tt-sa' ); ?>
                    </div>
                <?php endif; ?>
                <?php if ( $bs_lang_switcher_enabled && 'bottom_footer' === $bs_lang_switcher_position ) : ?>
                    <div class="bs-ft-ctl bs-ft-ctl-b df jcc">
                        <?php bs_custom_render_language_switcher(); ?>
                    </div>
                <?php endif; ?>
                <?php if ( $bs_auth_links_enabled && 'bottom_footer' === $bs_auth_links_position ) : ?>
                    <div class="bs-ft-ctl bs-ft-ctl-b df jcc">
                        <?php bs_custom_render_auth_links(); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </footer>

    <?php if ( $bs_has_after_footer_widgets ) : ?>
        <div class="bs-ft-w bs-ft-w-after" aria-label="<?php esc_attr_e( 'After Footer Widgets', 'ct-custom' ); ?>">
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
    $bs_btt_enabled  = get_theme_mod( 'bs_back_to_top_enabled', true );
    $bs_btt_position = get_theme_mod( 'bs_back_to_top_position', 'right' );
    $bs_btt_label    = get_theme_mod( 'bs_back_to_top_label', '' );
    $bs_btt_icon_id  = get_theme_mod( 'bs_back_to_top_icon', 0 );
    $bs_btt_class    = ( 'left' === $bs_btt_position ) ? 'bs-btt-l' : 'bs-btt-r';
    if ( ! $bs_btt_enabled ) {
        $bs_btt_class .= ' bs-btt-d';
    }
    if ( $bs_btt_label ) {
        $bs_btt_class .= ' bs-btt-hl';
    }
    $bs_btt_class .= ' bs-btt-f';
    $bs_btt_aria = $bs_btt_label ? $bs_btt_label : __( 'Back to top', 'ct-custom' );
    $bs_btt_markup = '';
    ob_start();
    ?>
    <button id="bs-btt" class="bs-btt df aic jcc cp p0 <?php echo esc_attr( $bs_btt_class ); ?>" aria-label="<?php echo esc_attr( $bs_btt_aria ); ?>">
        <span class="bs-btt-ic df aic jcc">
            <?php if ( $bs_btt_icon_id ) : ?>
                <?php echo wp_get_attachment_image( $bs_btt_icon_id, 'thumbnail', false, array( 'aria-hidden' => 'true', 'loading' => 'lazy' ) ); ?>
            <?php else : ?>
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"></polyline></svg>
            <?php endif; ?>
        </span>
        <?php if ( $bs_btt_label ) : ?>
            <span class="bs-btt-lb fs12"><?php echo esc_html( $bs_btt_label ); ?></span>
        <?php endif; ?>
    </button>
    <?php
    $bs_btt_markup = ob_get_clean();

    $bs_theme_toggle_markup = '';
    if ( ! empty( $bs_theme_toggle_enabled ) ) {
        ob_start();
        bs_custom_render_theme_toggle( 'bs-tt-sa' );
        $bs_theme_toggle_markup = ob_get_clean();
    }

    $bs_lang_switcher_markup = '';
    if ( $bs_lang_switcher_enabled ) {
        ob_start();
        bs_custom_render_language_switcher();
        $bs_lang_switcher_markup = ob_get_clean();
    }

    $bs_auth_links_markup = '';
    if ( $bs_auth_links_enabled ) {
        ob_start();
        bs_custom_render_auth_links();
        $bs_auth_links_markup = ob_get_clean();
    }

    $float_top_left = '';
    $float_top_right = '';
    $float_bottom_left = '';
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

    if ( 'left' === $bs_btt_position ) {
        $float_bottom_left .= $bs_btt_markup;
    } else {
        $float_bottom_right .= $bs_btt_markup;
    }

    if ( '' !== $float_top_left ) {
        echo '<div class="bs-fl bs-fl-tl df fdc">' . $float_top_left . '</div>';
    }
    if ( '' !== $float_top_right ) {
        echo '<div class="bs-fl bs-fl-tr df fdc">' . $float_top_right . '</div>';
    }
    if ( '' !== $float_bottom_left ) {
        echo '<div class="bs-fl bs-fl-bl df fdc">' . $float_bottom_left . '</div>';
    }
    if ( '' !== $float_bottom_right ) {
        echo '<div class="bs-fl bs-fl-br df fdc">' . $float_bottom_right . '</div>';
    }
    ?>

</div><!-- #page -->

<?php wp_footer(); ?>

</body>
</html>
