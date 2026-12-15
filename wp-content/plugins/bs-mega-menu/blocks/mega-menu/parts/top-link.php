<?php
/**
 * A category without children: a plain link (or plain text when it has no URL).
 *
 * @var array<string,mixed> $bs_mega_menu_item Tree node.
 *
 * @package BlazingSun\MegaMenu
 */

defined( 'ABSPATH' ) || exit;

if ( '' === $bs_mega_menu_item['url'] ) : ?>
	<span class="bs-mega-menu__trigger"><?php require __DIR__ . '/label.php'; ?></span>
<?php else : ?>
	<a class="bs-mega-menu__trigger" href="<?php echo esc_url( $bs_mega_menu_item['url'] ); ?>"<?php echo $bs_mega_menu_item['active'] ? ' aria-current="page"' : ''; ?>><?php require __DIR__ . '/label.php'; ?></a>
	<?php
endif;
