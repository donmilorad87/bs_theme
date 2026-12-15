<?php
/**
 * A list of links inside a panel.
 *
 * @var array<int,array<string,mixed>> $bs_mega_menu_items Link nodes.
 *
 * @package BlazingSun\MegaMenu
 */

defined( 'ABSPATH' ) || exit;
?>
<ul class="bs-mega-menu__links">
	<?php foreach ( $bs_mega_menu_items as $bs_mega_menu_link ) : ?>
		<li>
			<a class="bs-mega-menu__link" href="<?php echo esc_url( $bs_mega_menu_link['url'] ); ?>"<?php echo $bs_mega_menu_link['active'] ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $bs_mega_menu_link['label'] ); ?>
				<?php if ( '' !== $bs_mega_menu_link['badge'] ) : ?>
					<span class="bs-mega-menu__badge"><?php echo esc_html( $bs_mega_menu_link['badge'] ); ?></span>
				<?php endif; ?>
			</a>
		</li>
	<?php endforeach; ?>
</ul>
