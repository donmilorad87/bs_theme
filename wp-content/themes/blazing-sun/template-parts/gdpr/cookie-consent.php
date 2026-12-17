<?php
/**
 * Template Part: cookie consent banner and options dialog.
 *
 * Printed the same for every visitor (pages may be served from the static
 * cache); the script in the frontend bundle decides whether to show it.
 * Nothing optional loads without JavaScript: service snippets sit in inert
 * <template> elements until the visitor allows them.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\GdprSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_ck_settings   = GdprSettings::get();
$bs_ck_categories = GdprSettings::categories();
$bs_ck_policy_url = get_privacy_policy_url();
$bs_ck_text       = '' !== $bs_ck_settings['banner_text']
	? $bs_ck_settings['banner_text']
	: __( 'We use cookies to make this site work and, with your permission, to remember your preferences and measure how the site is used.', 'blazing-sun' );
// Opt-out laws (CCPA / CPRA) require this wording for the refusal.
$bs_ck_reject    = 'optout' === $bs_ck_settings['mode'] ? __( 'Do not sell or share my personal information', 'blazing-sun' ) : __( 'Reject all', 'blazing-sun' );
$bs_ck_help_icon = '<svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M1.667 10a8.333 8.333 0 1 0 16.666 0 8.333 8.333 0 0 0-16.666 0Zm15.151 0a6.818 6.818 0 1 1-13.636 0 6.818 6.818 0 0 1 13.636 0ZM10 13.787a.758.758 0 1 0 0-1.515.758.758 0 0 0 0 1.515Zm-.758-2.272h1.516c0-.604.095-.715.717-1.027 1.082-.54 1.555-1.093 1.555-2.382 0-1.65-1.3-2.651-3.03-2.651a3.03 3.03 0 0 0-3.03 3.03h1.515c0-.837.678-1.515 1.515-1.515.968 0 1.515.421 1.515 1.136 0 .605-.095.716-.718 1.027-1.082.541-1.555 1.093-1.555 2.382Z"/></svg>';
$bs_ck_icon      = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01M16 15.5v.01M12 12v.01M11 17v.01M7 14v.01"/></svg>';
?>
<div id="bs-ck" class="bs-ck bs-ck--<?php echo esc_attr( $bs_ck_settings['position'] ); ?>"
	data-bs-ck-version="<?php echo esc_attr( (string) $bs_ck_settings['version'] ); ?>"
	data-bs-ck-days="<?php echo esc_attr( (string) $bs_ck_settings['cookie_days'] ); ?>"
	data-bs-ck-mode="<?php echo esc_attr( $bs_ck_settings['mode'] ); ?>"
	data-bs-ck-gpc="<?php echo $bs_ck_settings['respect_gpc'] ? '1' : '0'; ?>"
	data-bs-ck-hash="<?php echo esc_attr( GdprSettings::banner_hash() ); ?>"
	data-bs-ck-embed="<?php esc_attr_e( 'Show this content. It comes from another site, which may set cookies.', 'blazing-sun' ); ?>"
	data-bs-ck-rest="<?php echo esc_url( rest_url( 'blazing-sun/v1/gdpr/consent' ) ); ?>"
	<?php if ( is_user_logged_in() ) : ?>
		data-bs-ck-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
	<?php endif; ?>>

	<button type="button" class="bs-ck-fab" data-bs-consent-open hidden aria-label="<?php esc_attr_e( 'Cookie settings', 'blazing-sun' ); ?>">
		<?php bs_safe_html( $bs_ck_icon ); ?>
	</button>

	<section class="bs-ck-bar" role="region" aria-label="<?php esc_attr_e( 'Cookie notice', 'blazing-sun' ); ?>" hidden>
		<p class="bs-ck-bar-t">
			<?php echo esc_html( $bs_ck_text ); ?>
			<?php if ( $bs_ck_policy_url ) : ?>
				<a href="<?php echo esc_url( $bs_ck_policy_url ); ?>"><?php esc_html_e( 'Privacy policy', 'blazing-sun' ); ?></a>
			<?php endif; ?>
		</p>
		<p class="bs-ck-err" role="alert" data-bs-ck-error hidden><?php esc_html_e( 'Your choice could not be saved. Please try again.', 'blazing-sun' ); ?></p>
		<div class="bs-ck-bar-a">
			<button type="button" class="bs-ck-btn bs-ck-btn-o" data-bs-consent-open><?php esc_html_e( 'Options', 'blazing-sun' ); ?></button>
			<button type="button" class="bs-ck-btn bs-ck-btn-o" data-bs-ck-action="reject"><?php echo esc_html( $bs_ck_reject ); ?></button>
			<button type="button" class="bs-ck-btn" data-bs-ck-action="accept"><?php esc_html_e( 'Accept all', 'blazing-sun' ); ?></button>
		</div>
	</section>

	<dialog class="bs-ck-dlg" id="bs-cookie-options" aria-labelledby="bs-ck-title">
		<div class="bs-ck-main" data-bs-ck-main>
			<header class="bs-ck-h">
				<h2 class="bs-ck-ttl" id="bs-ck-title"><?php esc_html_e( 'Cookie options', 'blazing-sun' ); ?></h2>
				<button type="button" class="bs-ck-x" data-bs-ck-action="close" aria-label="<?php esc_attr_e( 'Close', 'blazing-sun' ); ?>">&times;</button>
			</header>
			<p class="bs-ck-p"><?php esc_html_e( 'Choose which cookies and scripts you allow. You can change this at any time.', 'blazing-sun' ); ?></p>

			<ul class="bs-ck-list">
				<?php foreach ( $bs_ck_categories as $bs_ck_id => $bs_ck_category ) : ?>
					<li class="bs-ck-row">
						<label class="bs-ck-lbl" for="bs-ck-cat-<?php echo esc_attr( $bs_ck_id ); ?>"><?php echo esc_html( $bs_ck_category['label'] ); ?></label>
						<button type="button" class="bs-ck-q" data-bs-ck-open="<?php echo esc_attr( $bs_ck_id ); ?>"
							<?php /* translators: %s: cookie category name */ ?>
							aria-label="<?php echo esc_attr( sprintf( __( 'About %s', 'blazing-sun' ), $bs_ck_category['label'] ) ); ?>">
							<?php bs_safe_html( $bs_ck_help_icon ); ?>
						</button>
						<input type="checkbox" class="bs-ck-sw" role="switch" id="bs-ck-cat-<?php echo esc_attr( $bs_ck_id ); ?>"
							data-bs-ck-cat="<?php echo esc_attr( $bs_ck_id ); ?>"
							<?php checked( 'necessary' === $bs_ck_id ); ?> <?php disabled( 'necessary' === $bs_ck_id ); ?>>
					</li>
				<?php endforeach; ?>
			</ul>

			<p class="bs-ck-err" role="alert" data-bs-ck-error hidden><?php esc_html_e( 'Your choice could not be saved. Please try again.', 'blazing-sun' ); ?></p>
			<footer class="bs-ck-f">
				<button type="button" class="bs-ck-btn bs-ck-btn-o" data-bs-ck-action="reject"><?php echo esc_html( $bs_ck_reject ); ?></button>
				<button type="button" class="bs-ck-btn bs-ck-btn-o" data-bs-ck-action="accept"><?php esc_html_e( 'Accept all', 'blazing-sun' ); ?></button>
				<button type="button" class="bs-ck-btn" data-bs-ck-action="save"><?php esc_html_e( 'Save choices', 'blazing-sun' ); ?></button>
			</footer>
		</div>

		<?php foreach ( $bs_ck_categories as $bs_ck_id => $bs_ck_category ) : ?>
			<section class="bs-ck-sub" data-bs-ck-sub="<?php echo esc_attr( $bs_ck_id ); ?>" hidden>
				<header class="bs-ck-h">
					<h3 class="bs-ck-ttl" tabindex="-1"><?php echo esc_html( $bs_ck_category['label'] ); ?></h3>
				</header>
				<p class="bs-ck-p"><?php echo esc_html( $bs_ck_category['description'] ); ?></p>

				<ul class="bs-ck-list">
					<?php foreach ( $bs_ck_category['services'] as $bs_ck_service ) : ?>
						<li class="bs-ck-row">
							<label class="bs-ck-lbl" for="bs-ck-svc-<?php echo esc_attr( $bs_ck_service['id'] ); ?>">
								<?php echo esc_html( $bs_ck_service['name'] ); ?>
								<?php if ( '' !== $bs_ck_service['description'] ) : ?>
									<small class="bs-ck-d"><?php echo esc_html( $bs_ck_service['description'] ); ?></small>
								<?php endif; ?>
							</label>
							<input type="checkbox" class="bs-ck-sw" role="switch" id="bs-ck-svc-<?php echo esc_attr( $bs_ck_service['id'] ); ?>"
								data-bs-ck-svc="<?php echo esc_attr( $bs_ck_service['id'] ); ?>"
								data-bs-ck-parent="<?php echo esc_attr( $bs_ck_id ); ?>"
								data-bs-ck-cookies="<?php echo esc_attr( $bs_ck_service['cookies'] ); ?>"
								<?php checked( 'necessary' === $bs_ck_id ); ?> <?php disabled( 'necessary' === $bs_ck_id ); ?>>
						</li>
					<?php endforeach; ?>
					<?php if ( array() === $bs_ck_category['services'] ) : ?>
						<li class="bs-ck-row bs-ck-row-e"><?php esc_html_e( 'Nothing in this category is in use right now.', 'blazing-sun' ); ?></li>
					<?php endif; ?>
				</ul>

				<footer class="bs-ck-f">
					<button type="button" class="bs-ck-btn" data-bs-ck-action="back"><?php esc_html_e( 'Back', 'blazing-sun' ); ?></button>
				</footer>
			</section>
		<?php endforeach; ?>
	</dialog>

	<?php
	foreach ( GdprSettings::services() as $bs_ck_service ) {
		if ( '' === trim( $bs_ck_service['script'] ) ) {
			continue;
		}
		// The snippet is HTML an administrator with unfiltered_html saved on the GDPR page; printing it as-is is its purpose.
		if ( 'necessary' === $bs_ck_service['category'] ) {
			echo $bs_ck_service['script']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<template data-bs-consent="' . esc_attr( $bs_ck_service['id'] ) . '">' . $bs_ck_service['script'] . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
	?>
</div>
