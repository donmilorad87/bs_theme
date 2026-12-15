<?php
/**
 * The store's own navigation bar, printed above every store screen.
 *
 * Expects $bs_store: sections (Screens::sections()), current (screen being shown or null), home (address of the add-on page).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Controller\AdminController;

defined( 'ABSPATH' ) || exit;

// A child screen (tax rules of a group) or hidden page is reached from another screen, not from the bar.
$bs_store_in_menu = static fn( $screen ): bool => $screen instanceof CustomScreen ? ! $screen->hidden : ! ( $screen instanceof CrudScreen && '' !== $screen->parent_slug );
?>
<nav class="bs-store-nav" aria-label="<?php esc_attr_e( 'Store', 'bs-store' ); ?>">
	<ul class="bs-store-nav__list">
		<li class="bs-store-nav__item<?php echo null === $bs_store['current'] ? ' bs-store-nav__item--current' : ''; ?>">
			<a class="bs-store-nav__link" href="<?php echo esc_url( $bs_store['home'] ); ?>"><span class="dashicons dashicons-store" aria-hidden="true"></span> <?php esc_html_e( 'Store', 'bs-store' ); ?></a>
		</li>
		<?php foreach ( $bs_store['sections'] as $bs_store_section ) : ?>
			<?php
			$bs_store_screens = array_values( array_filter( $bs_store_section['screens'], $bs_store_in_menu ) );
			if ( array() === $bs_store_screens ) {
				continue;
			}
			$bs_store_open = null !== $bs_store['current'] && in_array( $bs_store['current'], $bs_store_section['screens'], true );
			?>
			<li class="bs-store-nav__item<?php echo $bs_store_open ? ' bs-store-nav__item--current' : ''; ?>">
				<a class="bs-store-nav__link" href="<?php echo esc_url( AdminController::screen_url( $bs_store_screens[0] ) ); ?>" <?php echo $bs_store_open ? 'aria-current="true"' : ''; ?>>
					<span class="dashicons <?php echo esc_attr( $bs_store_section['icon'] ); ?>" aria-hidden="true"></span> <?php echo esc_html( $bs_store_section['title'] ); ?>
				</a>
				<ul class="bs-store-nav__sub">
					<?php foreach ( $bs_store_screens as $bs_store_screen ) : ?>
						<li><a href="<?php echo esc_url( AdminController::screen_url( $bs_store_screen ) ); ?>" <?php echo $bs_store_screen === $bs_store['current'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_screen->title ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
<?php
// Breadcrumb under the bar, as thirty bees prints it above each title: Store › Section › Screen.
$bs_store_trail = array();
foreach ( null === $bs_store['current'] ? array() : $bs_store['sections'] as $bs_store_section ) {
	if ( in_array( $bs_store['current'], $bs_store_section['screens'], true ) ) {
		$bs_store_first = array_values( array_filter( $bs_store_section['screens'], $bs_store_in_menu ) )[0] ?? $bs_store['current'];
		$bs_store_trail = array( $bs_store_section['title'] => AdminController::screen_url( $bs_store_first ) );
		break;
	}
}
?>
<?php if ( null !== $bs_store['current'] ) : ?>
	<nav class="bs-store-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'bs-store' ); ?>">
		<ol>
			<li><a href="<?php echo esc_url( $bs_store['home'] ); ?>"><?php esc_html_e( 'Store', 'bs-store' ); ?></a></li>
			<?php foreach ( $bs_store_trail as $bs_store_title => $bs_store_url ) : ?>
				<li><a href="<?php echo esc_url( $bs_store_url ); ?>"><?php echo esc_html( $bs_store_title ); ?></a></li>
			<?php endforeach; ?>
			<li><a href="<?php echo esc_url( AdminController::screen_url( $bs_store['current'] ) ); ?>" aria-current="page"><?php echo esc_html( $bs_store['current']->title ); ?></a></li>
		</ol>
	</nav>
<?php endif; ?>
