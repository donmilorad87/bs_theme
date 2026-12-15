<?php
/**
 * Blazing Sun Theme → Add-ons → BS Exit Popup: the page with its two tabs.
 *
 * Expects $bs_exit_popup: tab ('popups' or 'settings'), plus what the tab's template needs.
 *
 * @package BlazingSun\ExitPopup
 */

use BlazingSun\ExitPopup\Controller\SettingsController;

defined( 'ABSPATH' ) || exit;

$bs_exit_popup_tabs = array(
	'popups'   => array( SettingsController::url(), __( 'Popups', 'bs-exit-popup' ) ),
	'settings' => array( SettingsController::url( 'settings' ), __( 'Settings', 'bs-exit-popup' ) ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Exit Popup', 'bs-exit-popup' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'BS Exit Popup', 'bs-exit-popup' ); ?>">
		<?php foreach ( $bs_exit_popup_tabs as $bs_exit_popup_tab => list( $bs_exit_popup_url, $bs_exit_popup_label ) ) : ?>
			<a class="nav-tab<?php echo $bs_exit_popup_tab === $bs_exit_popup['tab'] ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $bs_exit_popup_url ); ?>" <?php echo $bs_exit_popup_tab === $bs_exit_popup['tab'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $bs_exit_popup_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php require __DIR__ . '/' . ( 'settings' === $bs_exit_popup['tab'] ? 'settings.php' : 'popups.php' ); ?>
</div>
