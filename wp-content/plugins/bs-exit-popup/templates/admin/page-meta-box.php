<?php
/**
 * Post edit screen box: the exit popup of this page.
 *
 * Expects $bs_exit_popup: choice ('' = default, 'none', or a popup ID), default_title, popups (WP_Post[]), field, nonce_action, nonce_field.
 *
 * @package BlazingSun\ExitPopup
 */

use BlazingSun\ExitPopup\Service\PopupService;

defined( 'ABSPATH' ) || exit;

wp_nonce_field( $bs_exit_popup['nonce_action'], $bs_exit_popup['nonce_field'] );
?>
<p>
	<label for="bs-exit-popup-choice"><strong><?php esc_html_e( 'Popup when the visitor leaves', 'bs-exit-popup' ); ?></strong></label>
	<select id="bs-exit-popup-choice" name="<?php echo esc_attr( $bs_exit_popup['field'] ); ?>" class="widefat">
		<option value="">
			<?php
			if ( '' === $bs_exit_popup['default_title'] ) {
				esc_html_e( 'Default (none set)', 'bs-exit-popup' );
			} else {
				/* translators: %s: title of the default popup. */
				echo esc_html( sprintf( __( 'Default (%s)', 'bs-exit-popup' ), $bs_exit_popup['default_title'] ) );
			}
			?>
		</option>
		<option value="<?php echo esc_attr( PopupService::NONE ); ?>" <?php selected( $bs_exit_popup['choice'], PopupService::NONE ); ?>><?php esc_html_e( 'No popup on this page', 'bs-exit-popup' ); ?></option>
		<?php foreach ( $bs_exit_popup['popups'] as $bs_exit_popup_post ) : ?>
			<option value="<?php echo esc_attr( (string) $bs_exit_popup_post->ID ); ?>" <?php selected( $bs_exit_popup['choice'], (string) $bs_exit_popup_post->ID ); ?>><?php echo esc_html( get_the_title( $bs_exit_popup_post ) ); ?></option>
		<?php endforeach; ?>
	</select>
</p>
