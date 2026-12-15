<?php
/**
 * Icon, label and badge of a category.
 *
 * @var array<string,mixed>                     $bs_mega_menu_item  Tree node.
 * @var \BlazingSun\MegaMenu\Service\IconLibrary $bs_mega_menu_icons Icons.
 *
 * @package BlazingSun\MegaMenu
 */

defined( 'ABSPATH' ) || exit;

if ( '' !== $bs_mega_menu_item['icon'] ) : ?>
	<span class="bs-mega-menu__icon"><?php echo wp_kses( $bs_mega_menu_icons->svg( $bs_mega_menu_item['icon'] ), $bs_mega_menu_icons->allowed_html() ); ?></span>
<?php endif; ?>
<span class="bs-mega-menu__label"><?php echo esc_html( $bs_mega_menu_item['label'] ); ?></span>
<?php if ( '' !== $bs_mega_menu_item['badge'] ) : ?>
	<span class="bs-mega-menu__badge"><?php echo esc_html( $bs_mega_menu_item['badge'] ); ?></span>
	<?php
endif;
