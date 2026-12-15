<?php
/**
 * GdprSubscriber — hooks for the GDPR feature: the cookie popup in the
 * footer, holding scripts and embeds back until consent, Google Consent
 * Mode, the [bs_cookie_declaration] shortcode, the personal data exporter /
 * eraser for WordPress' privacy tools, and the suggested privacy policy text.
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

	public function __construct(
		private readonly PersonalData $personal_data,
		private readonly ScriptBlocker $blocker,
	) {}

	public function get_subscribed_hooks(): array {
		return array(
			'wp_footer'                          => array( 'render_cookie_consent', 5 ),
			// Before any tag manager snippet: Google reads the default consent state first.
			'wp_head'                            => array( 'print_consent_mode', 1 ),
			'init'                               => array( 'register_shortcode' ),
			'script_loader_tag'                  => array( 'block_script', 10, 3 ),
			'the_content'                        => array( 'block_iframes', 20 ),
			'widget_block_content'               => array( 'block_iframes', 20 ),
			'admin_init'                         => array( 'add_privacy_policy_content' ),
			// Registered even while the popup is off: an erasure request still has to reach theme data.
			'wp_privacy_personal_data_exporters' => array( 'register_exporter' ),
			'wp_privacy_personal_data_erasers'   => array( 'register_eraser' ),
		);
	}

	public function render_cookie_consent(): void {
		if ( GdprSettings::enabled() ) {
			get_template_part( 'template-parts/gdpr/cookie-consent' );
		}
	}

	public function block_script( mixed $tag, mixed $handle = '', mixed $src = '' ): mixed {
		return $this->blocker->script_tag( $tag, $handle, $src );
	}

	public function block_iframes( mixed $html ): mixed {
		return $this->blocker->iframes( $html );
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
		$script = '(function(){var c=' . $config . ';window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments);};'
			. "function st(k,all){var o={security_storage:'granted'};for(var s in c.map){o[s]=(all||k.indexOf(c.map[s])>-1)?'granted':'denied';}return o;}"
			. "var m=/(?:^|;\s*)bs_consent=([^;]*)/.exec(document.cookie),p=m?m[1].split('~'):[],ok=p.length===4&&Number(p[0])===c.version;"
			. 'var all=!ok&&c.optout&&!(c.gpc&&navigator.globalPrivacyControl===true);'
			. "var d=st(ok?p[3].split('.'):[],all);d.wait_for_update=500;gtag('consent','default',d);"
			. "document.addEventListener('bs:consent',function(e){gtag('consent','update',st(e.detail.keys,false));});})();";

		wp_print_inline_script_tag( $script, array( 'id' => 'bs-consent-mode' ) );
	}

	public function register_shortcode(): void {
		add_shortcode( 'bs_cookie_declaration', array( $this, 'cookie_declaration' ) );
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
	public function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<h2>' . esc_html__( 'Cookies', 'blazing-sun' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'This site stores your cookie choices in the bs_consent cookie and keeps a record of them (date, choices, shortened IP address) as proof of consent. If you allow preference cookies, bs_theme and bs_lang remember your theme and language for 1 year. Signing in sets the WordPress session cookies.', 'blazing-sun' ) . '</p>';
		$content .= '<h2>' . esc_html__( 'Accounts and contact forms', 'blazing-sun' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'When you register we store your username, email address, name and optional profile photo. Contact form messages are stored with your name, email address, phone number, message, uploaded files and IP address. On your profile page you can see and download this data, and delete your account together with it.', 'blazing-sun' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Blazing Sun Theme', 'blazing-sun' ), wp_kses_post( $content ) );
	}
}
