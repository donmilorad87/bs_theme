<?php
/**
 * Blazing Sun Theme → Add-ons → BS Authors: the page with its two tabs.
 *
 * Expects $bs_authors: tab ('authors' or 'settings'), plus what the tab's template needs.
 *
 * @package BlazingSun\Authors
 */

use BlazingSun\Authors\Controller\SettingsController;

defined( 'ABSPATH' ) || exit;

$bs_authors_tabs = array(
	'authors'  => array( SettingsController::url(), __( 'Authors', 'bs-authors' ) ),
	'settings' => array( SettingsController::url( 'settings' ), __( 'Settings', 'bs-authors' ) ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Authors', 'bs-authors' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'BS Authors', 'bs-authors' ); ?>">
		<?php foreach ( $bs_authors_tabs as $bs_authors_tab => list( $bs_authors_url, $bs_authors_label ) ) : ?>
			<a class="nav-tab<?php echo $bs_authors_tab === $bs_authors['tab'] ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $bs_authors_url ); ?>" <?php echo $bs_authors_tab === $bs_authors['tab'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $bs_authors_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php require __DIR__ . '/' . ( 'settings' === $bs_authors['tab'] ? 'settings.php' : 'authors.php' ); ?>
</div>
