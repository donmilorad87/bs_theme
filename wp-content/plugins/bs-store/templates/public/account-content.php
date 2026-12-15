<?php
/**
 * One "My account" section: the notice of a saved form, then the section (account-<section>.php) or "not found".
 * Printed by account.php and, inside the theme's profile page, by CheckoutController::account_panel().
 *
 * $args: see Service\AccountPages::view(); embedded = true inside the profile page.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_part = '' === $args['section'] ? 'dashboard' : $args['section'];
?>
<?php if ( '' !== $args['notice'] ) : ?>
	<p class="bs-store-notice bs-store-notice--ok" role="status"><?php echo esc_html( $args['notice'] ); ?></p>
<?php endif; ?>
<?php if ( $args['not_found'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'This cannot be found in your account.', 'bs-store' ); ?></p>
<?php else : ?>
	<?php bs_store_template_part( 'account-' . $bs_store_part, $args ); ?>
<?php endif; ?>
