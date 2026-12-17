<?php
/**
 * GDPR admin view "Dashboard": open, overdue and soon-due requests,
 * breaches inside the 72-hour window, the last retention run and settings
 * that need attention.
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\Admin\GdprAdminData;
use BlazingSun\Gdpr\BreachLog;
use BlazingSun\Gdpr\GdprSchema;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\Policies;
use BlazingSun\Gdpr\RequestService;
use BlazingSun\Gdpr\RequestStore;
use BlazingSun\Gdpr\Retention;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_gdpr_settings = GdprSettings::get();
$bs_gdpr_stats    = GdprAdminData::dashboard( ( new RequestStore() )->list( array( 'statuses' => RequestService::OPEN ) ), ( new BreachLog() )->all(), time() );
$bs_gdpr_last     = get_option( Retention::LAST_RUN_OPTION, array() );
$bs_gdpr_page     = (int) get_option( GdprSchema::REQUEST_PAGE_OPTION, 0 );
$bs_gdpr_warnings = array_filter(
	array(
		'' === (string) get_privacy_policy_url() ? __( 'No privacy policy page is set (Settings → Privacy).', 'blazing-sun' ) : '',
		'' === $bs_gdpr_settings['controller_name'] || '' === $bs_gdpr_settings['controller_email'] ? __( 'The controller\'s name and email are missing (Settings → Contacts).', 'blazing-sun' ) : '',
		'' === $bs_gdpr_settings['dpo_email'] ? __( 'No data protection officer contact is set (Settings → Contacts). Needed when your organisation must appoint one.', 'blazing-sun' ) : '',
		'optout' === $bs_gdpr_settings['mode'] ? __( 'The cookie banner is in opt-out mode, which is not valid for visitors from the EU.', 'blazing-sun' ) : '',
		$bs_gdpr_page <= 0 || 'publish' !== get_post_status( $bs_gdpr_page ) ? __( 'The public "Privacy request" page is missing. Put the [bs_privacy_request] shortcode on a page.', 'blazing-sun' ) : '',
		array() === ( new Policies() )->all() ? __( 'No policy version is published yet (Policies), so acceptances cannot name a version.', 'blazing-sun' ) : '',
	)
);
$bs_gdpr_cards    = array(
	array( __( 'Open requests', 'blazing-sun' ), $bs_gdpr_stats['open'], array() ),
	array( __( 'Overdue', 'blazing-sun' ), $bs_gdpr_stats['overdue'], array( 'bs_overdue' => 1 ) ),
	array( __( 'Due within 7 days', 'blazing-sun' ), $bs_gdpr_stats['due_soon'], array() ),
	array( __( 'Breaches in the 72-hour window', 'blazing-sun' ), count( $bs_gdpr_stats['breaches'] ), array() ),
);
?>
<section class="bs-admin-section bs-gdpr">
	<h2><?php esc_html_e( 'Overview', 'blazing-sun' ); ?></h2>
	<ul class="bs-gdpr-kpis">
		<?php foreach ( $bs_gdpr_cards as $bs_gdpr_i => $bs_gdpr_card ) : ?>
			<li class="bs-gdpr-kpi<?php echo $bs_gdpr_i > 0 && $bs_gdpr_card[1] > 0 ? ' bs-gdpr-kpi--alert' : ''; ?>">
				<a href="<?php echo esc_url( $bs_gdpr_url( 3 === $bs_gdpr_i ? 'breaches' : 'requests', $bs_gdpr_card[2] ) ); ?>">
					<strong><?php echo esc_html( (string) $bs_gdpr_card[1] ); ?></strong>
					<span><?php echo esc_html( $bs_gdpr_card[0] ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php if ( array() !== $bs_gdpr_stats['breaches'] ) : ?>
		<h3><?php esc_html_e( 'Notify the supervisory authority', 'blazing-sun' ); ?></h3>
		<ul class="bs-gdpr-list">
			<?php foreach ( $bs_gdpr_stats['breaches'] as $bs_gdpr_item ) : ?>
				<li>
					<a href="<?php echo esc_url( $bs_gdpr_url( 'breaches', array( 'bs_edit' => (int) $bs_gdpr_item['breach']['id'] ) ) ); ?>"><?php echo esc_html( (string) $bs_gdpr_item['breach']['title'] ); ?></a> —
					<?php
					echo esc_html(
						$bs_gdpr_item['hours'] < 0
							/* translators: %s: hours */
							? sprintf( __( 'late by %s hours', 'blazing-sun' ), number_format_i18n( abs( $bs_gdpr_item['hours'] ), 1 ) )
							/* translators: %s: hours */
							: sprintf( __( '%s hours left', 'blazing-sun' ), number_format_i18n( $bs_gdpr_item['hours'], 1 ) )
					);
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Needs attention', 'blazing-sun' ); ?></h3>
	<?php if ( array() === $bs_gdpr_warnings ) : ?>
		<p><?php esc_html_e( 'Nothing right now.', 'blazing-sun' ); ?></p>
	<?php else : ?>
		<ul class="bs-gdpr-list">
			<?php foreach ( $bs_gdpr_warnings as $bs_gdpr_warning ) : ?>
				<li><?php echo esc_html( $bs_gdpr_warning ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Retention task', 'blazing-sun' ); ?></h3>
	<p>
		<?php
		echo esc_html(
			is_array( $bs_gdpr_last ) && ! empty( $bs_gdpr_last['ran_at'] )
				/* translators: %s: date and time */
				? sprintf( __( 'Last run: %s', 'blazing-sun' ), $bs_gdpr_date( (string) $bs_gdpr_last['ran_at'] ) )
				: __( 'Not run yet.', 'blazing-sun' )
		);
		?>
		<a href="<?php echo esc_url( $bs_gdpr_url( 'settings', array( 'bs_tab' => 'retention' ) ) ); ?>"><?php esc_html_e( 'Retention settings', 'blazing-sun' ); ?></a>
	</p>

	<h3><?php esc_html_e( 'Good to know', 'blazing-sun' ); ?></h3>
	<ul class="bs-gdpr-list">
		<li><?php esc_html_e( 'Registered users see, correct, download and delete their own data on the profile page (Privacy tab).', 'blazing-sun' ); ?></li>
		<li>
			<?php esc_html_e( 'People without an account send requests through the privacy request page:', 'blazing-sun' ); ?>
			<code>[bs_privacy_request]</code>
		</li>
		<li>
			<?php esc_html_e( 'Put this shortcode on your cookie policy page to list every category with its cookies, provider, purpose and duration:', 'blazing-sun' ); ?>
			<code>[bs_cookie_declaration]</code>
		</li>
		<li>
			<?php esc_html_e( 'A script in your own templates can be held back the same way:', 'blazing-sun' ); ?>
			<code>&lt;script type="text/plain" data-bs-consent="statistics"&gt;…&lt;/script&gt;</code>
		</li>
	</ul>
</section>
