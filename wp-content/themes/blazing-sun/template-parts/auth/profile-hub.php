<?php
/**
 * Template Part: account hub — the profile page when plugins add sections (bs_profile_sections).
 *
 * Menu of the sections, then one of: the overview tiles, the theme's own profile card ("Personal information"),
 * or a plugin section's panel.
 *
 * $args: sections (ProfileSections::collect()), view (ProfileSections::view()), details (HTML for the card).
 *
 * @package BlazingSun
 */

use BlazingSun\Profile\ProfileSections;

$bs_sections = (array) $args['sections'];
$bs_view     = (array) $args['view'];
$bs_current  = (string) $bs_view['current'];
$bs_panel    = $bs_view['panel'];
$bs_user     = wp_get_current_user();
$bs_link     = static fn( array $section ): string => '' !== $section['url'] ? $section['url'] : bs_profile_url( $section['id'] );
$bs_items    = array_merge(
	array(
		array(
			'id'    => '',
			'label' => __( 'Overview', 'blazing-sun' ),
			'icon'  => 'user',
			'url'   => bs_get_profile_page_url(),
		),
	),
	$bs_sections
);
?>
<h1 class="bs-pr-t"><?php esc_html_e( 'My Account', 'blazing-sun' ); ?></h1>
<div class="bs-pr-hub">
	<nav class="bs-pr-nav" aria-label="<?php esc_attr_e( 'My Account', 'blazing-sun' ); ?>">
		<ul class="bs-pr-nav-l">
			<?php foreach ( $bs_items as $bs_item ) : ?>
				<li>
					<a class="bs-pr-nav-a" href="<?php echo esc_url( $bs_link( $bs_item ) ); ?>"<?php echo $bs_item['id'] === $bs_current ? ' aria-current="page"' : ''; ?>>
						<?php echo ProfileSections::icon( $bs_item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?>
						<span><?php echo esc_html( $bs_item['label'] ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>

	<div class="bs-pr-main">
		<?php if ( null !== $bs_panel ) : ?>
			<h2 class="bs-pr-pt" tabindex="-1" data-bs-profile-focus><?php echo esc_html( $bs_panel['title'] ); ?></h2>
			<?php echo $bs_panel['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- panel markup from the bs_profile_sections render callback; the plugin escapes it. ?>
		<?php elseif ( ProfileSections::OWN === $bs_current ) : ?>
			<?php
			get_template_part(
				'template-parts/auth/profile',
				null,
				array(
					'title'   => __( 'Personal information', 'blazing-sun' ),
					'heading' => 'h2',
					'details' => (string) $args['details'],
				)
			);
			?>
		<?php else : ?>
			<p class="bs-pr-hi">
				<?php
				/* translators: %s: the visitor's name. */
				echo esc_html( sprintf( __( 'Hello, %s. Choose what you would like to see or change.', 'blazing-sun' ), $bs_user->display_name ) );
				?>
			</p>
			<ul class="bs-pr-tiles">
				<?php foreach ( $bs_sections as $bs_section ) : ?>
					<li>
						<a class="bs-pr-tile" href="<?php echo esc_url( $bs_link( $bs_section ) ); ?>">
							<?php echo ProfileSections::icon( $bs_section['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?>
							<span class="bs-pr-tile-l"><?php echo esc_html( $bs_section['label'] ); ?></span>
							<?php if ( null !== $bs_section['count'] ) : ?>
								<span class="bs-pr-badge"><span class="screen-reader-text">(</span><?php echo esc_html( number_format_i18n( $bs_section['count'] ) ); ?><span class="screen-reader-text">)</span></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</div>
