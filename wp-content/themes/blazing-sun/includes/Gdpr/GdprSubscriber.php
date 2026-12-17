<?php
/**
 * GdprSubscriber — hooks for the GDPR feature: the cookie popup in the
 * footer, holding scripts, embeds, pixels and listed fonts back until
 * consent (on the final HTML), Google Consent Mode, the
 * [bs_cookie_declaration] and [bs_privacy_request] shortcodes, the policy
 * re-acceptance notice, the personal data exporter / eraser for WordPress'
 * privacy tools, the daily retention task and the suggested privacy policy text.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

use BlazingSun\Hooks\HookSubscriberInterface;

final class GdprSubscriber implements HookSubscriberInterface {

	/** Google consent type => the category that grants it. */
	private const CONSENT_MODE_MAP = array(
		'ad_storage'              => 'marketing',
		'ad_user_data'            => 'marketing',
		'ad_personalization'      => 'marketing',
		'analytics_storage'       => 'statistics',
		'functionality_storage'   => 'preferences',
		'personalization_storage' => 'preferences',
	);

	/** Daily WP-Cron event of the retention task (spec §7). */
	public const CRON_HOOK = 'bs_gdpr_daily';

	public function __construct(
		private readonly PersonalData $personal_data,
		private readonly ScriptBlocker $blocker,
		private readonly Retention $retention,
		private readonly Policies $policies,
	) {}

	public function get_subscribed_hooks(): array {
		return array(
			'wp_footer'                          => array( 'render_footer', 5 ),
			// Before any tag manager snippet: Google reads the default consent state first.
			'wp_head'                            => array( 'print_consent_mode', 1 ),
			'init'                               => array( 'init' ),
			// After the static cache starts its buffer (9999), so the cached copy is the held-back one.
			'template_redirect'                  => array( 'start_blocking', 10000 ),
			'admin_init'                         => array( 'admin_init' ),
			self::CRON_HOOK                      => array( 'run_retention' ),
			'wp_login'                           => array( 'record_login', 10, 2 ),
			// Registered even while the popup is off: an erasure request still has to reach theme data.
			'wp_privacy_personal_data_exporters' => array( 'register_exporter' ),
			'wp_privacy_personal_data_erasers'   => array( 'register_eraser' ),
		);
	}

	/** Cookie popup for everyone; the policy re-acceptance notice for signed-in users who have not accepted the current versions. */
	public function render_footer(): void {
		if ( ! GdprSettings::enabled() ) {
			return;
		}
		get_template_part( 'template-parts/gdpr/cookie-consent' );
		if ( is_user_logged_in() ) {
			$missing = $this->policies->missing( get_current_user_id() );
			if ( array() !== $missing ) {
				get_template_part( 'template-parts/gdpr/reconsent', null, array( 'missing' => $missing ) );
			}
		}
	}

	/** Holds third-party content back in the page about to be printed. */
	public function start_blocking(): void {
		if ( GdprSettings::enabled() && ! is_admin() && ! is_feed() && ! wp_is_json_request() ) {
			ob_start( array( $this->blocker, 'buffer' ) );
		}
	}

	public function init(): void {
		add_shortcode( 'bs_cookie_declaration', array( $this, 'cookie_declaration' ) );
		add_shortcode( 'bs_privacy_request', array( $this, 'privacy_request' ) );
		if ( GdprSettings::enabled() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public function admin_init(): void {
		$this->add_privacy_policy_content();
		GdprSchema::ensure();
		// Without WP-Cron the task runs when an admin opens wp-admin, at most once a day.
		if ( GdprSettings::enabled() && defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && Retention::due() && current_user_can( 'manage_options' ) ) {
			$this->run_retention();
		}
	}

	public function run_retention(): void {
		$this->retention->run();
	}

	/** Last sign-in, for the inactive-account rule. */
	public function record_login( mixed $login, mixed $user = null ): void {
		if ( is_object( $user ) && isset( $user->ID ) ) {
			update_user_meta( (int) $user->ID, Retention::LAST_LOGIN_META, (string) time() );
		}
	}

	/**
	 * Google Consent Mode v2: tells Google tags what is allowed, from the
	 * consent cookie, and again whenever the visitor changes their choice.
	 * Inline and cookie-driven so it also works on statically cached pages.
	 */
	public function print_consent_mode(): void {
		$settings = GdprSettings::get();
		if ( ! GdprSettings::enabled() || ! $settings['consent_mode'] ) {
			return;
		}
		$config = wp_json_encode(
			array(
				'version' => $settings['version'],
				'optout'  => 'optout' === $settings['mode'],
				'gpc'     => $settings['respect_gpc'],
				'map'     => self::CONSENT_MODE_MAP,
			)
		);
		// Categories only: a category key is in the cookie when all its services are allowed.
		$script = '(function(){var c=' . $config . ';window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments);};'
			. "function st(k,all){var o={security_storage:'granted'};for(var s in c.map){o[s]=(all||k.indexOf(c.map[s])>-1)?'granted':'denied';}return o;}"
			. "var m=/(?:^|;\s*)bs_consent=([^;]*)/.exec(document.cookie),p=m?m[1].split('~'):[],ok=p.length===5&&Number(p[0])===c.version;"
			. 'var all=!ok&&c.optout&&!(c.gpc&&navigator.globalPrivacyControl===true);'
			. "var d=st(ok?p[3].split('.'):[],all);d.wait_for_update=500;gtag('consent','default',d);"
			. "document.addEventListener('bs:consent',function(e){gtag('consent','update',st(e.detail.categories,false));});})();";

		wp_print_inline_script_tag( $script, array( 'id' => 'bs-consent-mode' ) );
	}

	/** [bs_cookie_declaration]: the list of cookies per category, for the cookie policy page. */
	public function cookie_declaration(): string {
		if ( ! GdprSettings::enabled() ) {
			return '';
		}
		ob_start();
		get_template_part( 'template-parts/gdpr/cookie-declaration' );

		return (string) ob_get_clean();
	}

	/** [bs_privacy_request]: the public form for data-subject requests (spec §5). */
	public function privacy_request(): string {
		if ( ! GdprSettings::enabled() ) {
			return '';
		}
		ob_start();
		get_template_part( 'template-parts/gdpr/privacy-request' );

		return (string) ob_get_clean();
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public function register_exporter( mixed $exporters ): array {
		return $this->personal_data->register_exporter( $exporters );
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public function register_eraser( mixed $erasers ): array {
		return $this->personal_data->register_eraser( $erasers );
	}

	/** Text offered in Settings → Privacy → policy guide. */
	private function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<h2>' . esc_html__( 'Cookies', 'blazing-sun' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'This site stores your cookie choices in the bs_consent cookie and keeps a record of each choice as proof of consent: a consent id, the date, what you allowed, the page, your language, your browser and your shortened IP address. If you allow preference cookies, bs_theme and bs_lang remember your theme and language for 1 year. Signing in sets the WordPress session cookies.', 'blazing-sun' ) . '</p>';
		$content .= '<h2>' . esc_html__( 'Your rights', 'blazing-sun' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'You can see, download, correct and delete your data on your profile page, and send any other privacy request through our privacy request page. We answer within one month.', 'blazing-sun' ) . '</p>';
		$content .= '<h2>' . esc_html__( 'Accounts and contact forms', 'blazing-sun' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'When you register we store your username, email address, name and optional profile photo. Contact form messages are stored with your name, email address, phone number, message, uploaded files and IP address. On your profile page you can see and download this data, and delete your account together with it.', 'blazing-sun' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Blazing Sun Theme', 'blazing-sun' ), wp_kses_post( $content ) );
	}
}
