<?php
/**
 * Title: Contact Point
 * Slug: blazing-sun/contact-point
 * Categories: blazing-sun
 * Keywords: contact, reach us, address, phone, social, icons
 * Description: A contact info block with title, company name, address, phone, fax, email, and social icons.
 * Viewport Width: 600
 */

$bs_contact = \BlazingSun\Template\Contact::instance();
$bs_cp_data = $bs_contact->get_contact_point_data();
$bs_addr    = $bs_contact->build_address_lines( $bs_cp_data['address'] );
$bs_title   = esc_html( get_theme_mod( 'bs_reach_us_title', 'REACH US' ) );
$bs_company = esc_html( get_bloginfo( 'name' ) );
$bs_phone   = $bs_cp_data['phone'];
$bs_fax     = $bs_cp_data['fax'];
$bs_email   = $bs_cp_data['email'];
?>
<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group">

<!-- wp:heading {"level":2,"style":{"typography":{"textTransform":"uppercase"}},"className":"bs-sec-t"} -->
<h2 class="wp-block-heading bs-sec-t" style="text-transform:uppercase"><?php echo esc_html( $bs_title ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"bs-ru-co"} -->
<p class="bs-ru-co"><?php echo esc_html( $bs_company ); ?></p>
<!-- /wp:paragraph -->

<?php if ( ! empty( $bs_addr['line1'] ) || ! empty( $bs_addr['line2'] ) ) : ?>
<!-- wp:paragraph {"className":"bs-ru-ad"} -->
<p class="bs-ru-ad"><?php echo esc_html( $bs_addr['line1'] ); ?><br><?php echo esc_html( $bs_addr['line2'] ); ?></p>
<!-- /wp:paragraph -->
<?php endif; ?>

<?php if ( ! empty( $bs_phone ) ) : ?>
<!-- wp:paragraph {"className":"bs-ru-ph"} -->
<p class="bs-ru-ph"><?php esc_html_e( 'Phone:', 'blazing-sun' ); ?> <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $bs_phone ) ); ?>"><?php echo esc_html( $bs_phone ); ?></a></p>
<!-- /wp:paragraph -->
<?php endif; ?>

<?php if ( ! empty( $bs_fax ) ) : ?>
<!-- wp:paragraph {"className":"bs-ru-fx"} -->
<p class="bs-ru-fx"><?php esc_html_e( 'Fax:', 'blazing-sun' ); ?> <?php echo esc_html( $bs_fax ); ?></p>
<!-- /wp:paragraph -->
<?php endif; ?>

<?php if ( ! empty( $bs_email ) ) : ?>
<!-- wp:paragraph {"className":"bs-ru-em"} -->
<p class="bs-ru-em"><?php esc_html_e( 'Email:', 'blazing-sun' ); ?> <a href="mailto:<?php echo esc_attr( $bs_email ); ?>"><?php echo esc_html( $bs_email ); ?></a></p>
<!-- /wp:paragraph -->
<?php endif; ?>

<!-- wp:shortcode -->
[bs_social_icons]
<!-- /wp:shortcode -->

</div>
<!-- /wp:group -->
