<?php
/**
 * BS Mega Menu — server render.
 *
 * One markup for every screen size: style.css lays it out as a bar with
 * drop-down panels on wide screens and as a drawer with accordions on narrow
 * ones. Opening and closing is in view.js (Interactivity API).
 *
 * @package BlazingSun\MegaMenu
 */

use BlazingSun\MegaMenu\Service\IconLibrary;
use BlazingSun\MegaMenu\Service\MenuService;

defined( 'ABSPATH' ) || exit;

$bs_mega_menu_icons = new IconLibrary( dirname( __DIR__, 2 ) . '/assets/icons' );
$bs_mega_menu_path  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
$bs_mega_menu_tree  = ( new MenuService( $bs_mega_menu_icons ) )->tree_for_page( $bs_mega_menu_path );

if ( array() === $bs_mega_menu_tree ) {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		echo '<p>' . esc_html__( 'The menu is empty. Build it under "BS Mega Menu" in wp-admin.', 'bs-mega-menu' ) . '</p>';
	}
	return;
}

$bs_mega_menu_list_id = wp_unique_id( 'bs-mega-menu-list-' );

// Server-side twin of state.isOpen in view.js, so panels are rendered closed with aria-expanded="false".
wp_interactivity_state(
	'bs/mega-menu',
	array(
		'isOpen' => static function (): bool {
			$context = wp_interactivity_get_context();

			return ( $context['open'] ?? 0 ) === ( $context['id'] ?? -1 );
		},
	)
);
?>
<nav <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'bs-mega-menu' ) ) ); ?>
	aria-label="<?php esc_attr_e( 'Main menu', 'bs-mega-menu' ); ?>"
	data-wp-interactive="bs/mega-menu"
	data-wp-context='{"open":0,"drawer":false}'
	data-wp-class--bs-mega-menu--drawer-open="context.drawer"
	data-wp-on-document--keydown="actions.closeOnEscape"
	data-wp-on-document--click="actions.closeOnOutsideClick">

	<button type="button" class="bs-mega-menu__burger"
		aria-controls="<?php echo esc_attr( $bs_mega_menu_list_id ); ?>"
		aria-expanded="false"
		data-wp-bind--aria-expanded="context.drawer"
		data-wp-on--click="actions.toggleDrawer">
		<span class="bs-mega-menu__burger-icon" aria-hidden="true"></span>
		<span class="bs-mega-menu__burger-text"><?php esc_html_e( 'Menu', 'bs-mega-menu' ); ?></span>
	</button>

	<ul class="bs-mega-menu__list" id="<?php echo esc_attr( $bs_mega_menu_list_id ); ?>">
		<?php foreach ( $bs_mega_menu_tree as $bs_mega_menu_category ) : ?>
			<?php
			$bs_mega_menu_panel_id = $bs_mega_menu_list_id . '-panel-' . $bs_mega_menu_category['id'];
			$bs_mega_menu_groups   = wp_list_filter( $bs_mega_menu_category['children'], array( 'type' => 'group' ) );
			$bs_mega_menu_links    = wp_list_filter( $bs_mega_menu_category['children'], array( 'type' => 'link' ) );
			?>
			<li class="bs-mega-menu__item<?php echo $bs_mega_menu_category['active'] ? ' bs-mega-menu__item--active' : ''; ?>"
				data-wp-context="<?php echo esc_attr( (string) wp_json_encode( array( 'id' => $bs_mega_menu_category['id'] ) ) ); ?>"
				data-wp-class--is-open="state.isOpen">
				<?php
				if ( array() === $bs_mega_menu_category['children'] ) :
					$bs_mega_menu_item = $bs_mega_menu_category;
					require __DIR__ . '/parts/top-link.php';
				else :
					?>
					<button type="button" class="bs-mega-menu__trigger"
						aria-controls="<?php echo esc_attr( $bs_mega_menu_panel_id ); ?>"
						aria-expanded="false"
						data-wp-bind--aria-expanded="state.isOpen"
						data-wp-on--click="actions.toggle">
						<?php
						$bs_mega_menu_item = $bs_mega_menu_category;
						require __DIR__ . '/parts/label.php';
						?>
						<span class="bs-mega-menu__chevron" aria-hidden="true"></span>
					</button>
					<div class="bs-mega-menu__panel" id="<?php echo esc_attr( $bs_mega_menu_panel_id ); ?>">
						<div class="bs-mega-menu__columns">
							<?php foreach ( $bs_mega_menu_groups as $bs_mega_menu_group ) : ?>
								<div class="bs-mega-menu__column">
									<p class="bs-mega-menu__heading"><?php echo esc_html( $bs_mega_menu_group['label'] ); ?></p>
									<?php
									$bs_mega_menu_items = $bs_mega_menu_group['children'];
									require __DIR__ . '/parts/links.php';
									?>
								</div>
							<?php endforeach; ?>
							<?php if ( array() !== $bs_mega_menu_links ) : ?>
								<div class="bs-mega-menu__column">
									<?php
									$bs_mega_menu_items = $bs_mega_menu_links;
									require __DIR__ . '/parts/links.php';
									?>
								</div>
							<?php endif; ?>
						</div>
						<?php if ( '' !== $bs_mega_menu_category['viewAll'] && '' !== $bs_mega_menu_category['url'] ) : ?>
							<a class="bs-mega-menu__view-all" href="<?php echo esc_url( $bs_mega_menu_category['url'] ); ?>"><?php echo esc_html( $bs_mega_menu_category['viewAll'] ); ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
