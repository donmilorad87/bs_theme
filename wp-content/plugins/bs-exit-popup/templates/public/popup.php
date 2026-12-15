<?php
/**
 * The exit popup, printed closed at the end of the page; assets/js/public/view.js opens it.
 *
 * Expects $bs_exit_popup: title, content (rendered blocks), settings (Settings::get()), preview.
 *
 * @package BlazingSun\ExitPopup
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="bs-exit-popup" id="bs-exit-popup"
	aria-label="<?php echo esc_attr( $bs_exit_popup['title'] ); ?>"
	data-delay-seconds="<?php echo esc_attr( (string) $bs_exit_popup['settings']['delay_seconds'] ); ?>"
	data-repeat-days="<?php echo esc_attr( (string) $bs_exit_popup['settings']['repeat_days'] ); ?>"
	<?php echo $bs_exit_popup['preview'] ? 'data-preview' : ''; ?>>
	<?php // A form with method="dialog" closes the popup even without the script. ?>
	<form method="dialog" class="bs-exit-popup__close-form">
		<button type="submit" class="bs-exit-popup__close" aria-label="<?php esc_attr_e( 'Close', 'bs-exit-popup' ); ?>"><span aria-hidden="true">&times;</span></button>
	</form>
	<div class="bs-exit-popup__content">
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blocks of a popup written by an administrator, rendered by do_blocks() like page content.
		echo $bs_exit_popup['content'];
		?>
	</div>
</dialog>
