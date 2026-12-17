<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\GdprSettings;
use PHPUnit\Framework\TestCase;

final class GdprSettingsTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	protected function setUp(): void {
		$GLOBALS['bs_test_options'] = array();
		unset( $_COOKIE[ GdprSettings::COOKIE ] );
	}

	/** A cookie as the browser writes it from the consent endpoint's answer. */
	private static function cookie( int $version, array $keys, string $id = self::UUID, ?int $issued_at = null ): string {
		$issued_at ??= time();

		return $version . '~' . $id . '~' . $issued_at . '~' . implode( '.', $keys ) . '~' . GdprSettings::sign( $id, $version, $issued_at, $keys );
	}

	public function test_is_on_by_default_until_switched_off(): void {
		$this->assertTrue( GdprSettings::enabled(), 'Privacy by default (Art. 25).' );
		$this->assertSame( 'optin', GdprSettings::get()['mode'] );

		\update_option( GdprSettings::OPTION_ENABLED, '0' );

		$this->assertFalse( GdprSettings::enabled() );
	}

	public function test_ships_five_categories_until_the_admin_edits_them(): void {
		$this->assertSame( array( 'necessary', 'preferences', 'statistics', 'marketing', 'third_party' ), array_keys( GdprSettings::categories() ) );
		$this->assertSame( 'Statistics', GdprSettings::categories()['statistics']['label'] );
	}

	public function test_admin_can_add_rename_and_remove_categories_with_their_sub_options(): void {
		$clean = GdprSettings::sanitize(
			array(
				'banner_text' => "Hello <script>x</script>\nworld",
				'categories'  => array(
					array(
						'id'       => 'statistics',
						'label'    => 'Measurement',
						'services' => array(
							array(
								'name'    => 'Google Analytics',
								'cookies' => '_ga, _ga_*; DROP',
								'block'   => 'googletagmanager.com, "evil"',
								'script'  => '<script>ga()</script>',
							),
							array( 'name' => '' ),
							'not-a-row',
						),
					),
					array(
						'label'    => 'Social media',
						'services' => array( array( 'name' => 'Share buttons' ) ),
					),
					array(
						'id'    => 'marketing',
						'label' => '',
					),
				),
			),
			true
		);
		\update_option( GdprSettings::OPTION, $clean );

		$this->assertSame( array( 'necessary', 'statistics', 'social_media' ), GdprSettings::category_ids() );
		$this->assertSame( 'Measurement', GdprSettings::categories()['statistics']['label'] );
		$this->assertCount( 2, $clean['services'] );
		$this->assertSame( 'google_analytics', $clean['services'][0]['id'] );
		$this->assertSame( 'statistics', $clean['services'][0]['category'] );
		$this->assertSame( '_ga,_ga_*DROP', $clean['services'][0]['cookies'] );
		$this->assertSame( 'googletagmanager.com,evil', $clean['services'][0]['block'] );
		$this->assertSame( '<script>ga()</script>', $clean['services'][0]['script'] );
		$this->assertSame( 'social_media', $clean['services'][1]['category'] );
		$this->assertStringNotContainsString( '<script>', $clean['banner_text'] );
		$this->assertContains( 'social_media', GdprSettings::consent_keys() );
		$this->assertNotContains( 'bs_theme', GdprSettings::consent_keys(), 'Preferences was removed, so its cookies are not offered.' );
	}

	public function test_untouched_default_texts_stay_translatable_and_necessary_cannot_be_removed(): void {
		$clean = GdprSettings::sanitize(
			array(
				'categories' => array(
					array(
						'id'          => 'marketing',
						'label'       => 'Marketing',
						'description' => 'Our own words.',
					),
					array(
						'label' => 'Necessary',
					),
				),
			),
			true
		);

		$this->assertSame( 'necessary', $clean['categories'][0]['id'] );
		$this->assertSame( '', $clean['categories'][1]['label'] );
		$this->assertSame( 'Our own words.', $clean['categories'][1]['description'] );
		$this->assertStringStartsWith( 'cat_', $clean['categories'][2]['id'], 'A new category cannot take the necessary id.' );
	}

	public function test_sub_option_ids_cannot_collide_with_categories_or_theme_ids(): void {
		$clean = GdprSettings::sanitize(
			array(
				'categories' => array(
					array(
						'id'       => 'statistics',
						'label'    => 'Statistics',
						'services' => array(
							array(
								'id'   => 'statistics',
								'name' => 'Statistics',
							),
							array(
								'id'   => 'bs_theme',
								'name' => 'Sneaky',
							),
						),
					),
				),
			),
			true
		);

		$this->assertStringStartsWith( 'svc_', $clean['services'][0]['id'] );
		$this->assertSame( 'sneaky', $clean['services'][1]['id'], 'A submitted bs_ id is replaced by one made from the name.' );
	}

	public function test_user_without_unfiltered_html_cannot_add_or_change_a_script(): void {
		\update_option(
			GdprSettings::OPTION,
			array(
				'services' => array(
					array(
						'id'       => 'ga',
						'name'     => 'GA',
						'category' => 'statistics',
						'script'   => '<script>original()</script>',
					),
				),
			)
		);

		$clean = GdprSettings::sanitize(
			array(
				'categories' => array(
					array(
						'id'       => 'statistics',
						'label'    => 'Statistics',
						'services' => array(
							array(
								'id'     => 'ga',
								'name'   => 'GA',
								'script' => '<script>changed()</script>',
							),
							array(
								'name'   => 'New',
								'script' => '<script>injected()</script>',
							),
						),
					),
				),
			),
			false
		);

		$this->assertSame( '<script>original()</script>', $clean['services'][0]['script'] );
		$this->assertSame( '', $clean['services'][1]['script'] );
	}

	public function test_reset_consents_bumps_the_version(): void {
		$this->assertSame( 1, GdprSettings::sanitize( array(), true )['version'] );
		$this->assertSame( 2, GdprSettings::sanitize( array( 'reset_consents' => '1' ), true )['version'] );
	}

	public function test_popup_options_accept_only_known_values(): void {
		$clean = GdprSettings::sanitize(
			array(
				'position'    => 'sideways',
				'mode'        => 'whatever',
				'cookie_days' => '9999',
			),
			true
		);

		$this->assertSame( 'bottom', $clean['position'] );
		$this->assertSame( 'optin', $clean['mode'] );
		$this->assertSame( 395, $clean['cookie_days'] );
		$this->assertFalse( $clean['block_external'] );
		$this->assertTrue( GdprSettings::get()['block_external'], 'On until the admin switches it off.' );
	}

	public function test_opt_out_law_allows_until_the_visitor_refuses(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		\update_option( GdprSettings::OPTION, array( 'mode' => 'optout' ) );
		$this->assertTrue( GdprSettings::allows( 'bs_theme' ) );
		$this->assertStringContainsString( '!/(?:^|;\s*)bs_consent=/', GdprSettings::js_consent_test( 'bs_theme' ) );

		$_COOKIE[ GdprSettings::COOKIE ] = self::cookie( 1, array() );

		$this->assertFalse( GdprSettings::allows( 'bs_theme' ) );
	}

	public function test_granted_reads_keys_only_for_the_current_version(): void {
		$cookie = self::cookie( 2, array( 'statistics', 'ga' ) );

		$this->assertSame( array( 'statistics', 'ga' ), GdprSettings::granted( $cookie, 2 ) );
		$this->assertSame( array(), GdprSettings::granted( $cookie, 3 ) );
		$this->assertSame( array(), GdprSettings::granted( 'garbage', 2 ) );
		$this->assertSame( array(), GdprSettings::granted( '2~' . self::UUID . '~1~', 2 ), 'A cookie from before signed ids is not trusted.' );
	}

	public function test_a_cookie_whose_keys_or_id_were_changed_is_not_trusted(): void {
		$cookie = self::cookie( 2, array( 'statistics' ) );

		$this->assertSame( array(), GdprSettings::granted( str_replace( '~statistics~', '~statistics.marketing~', $cookie ), 2 ) );
		$this->assertSame( array(), GdprSettings::granted( str_replace( self::UUID, '11111111-2222-3333-4444-555555555556', $cookie ), 2 ) );
		$this->assertSame( 32, strlen( GdprSettings::sign( self::UUID, 2, 1, array( 'a' ) ) ) );
		$this->assertSame( GdprSettings::sign( self::UUID, 2, 1, array( 'b', 'a' ) ), GdprSettings::sign( self::UUID, 2, 1, array( 'a', 'b' ) ), 'Key order does not matter.' );
	}

	public function test_the_issue_time_is_signed_and_old_or_future_cookies_are_not_trusted(): void {
		\update_option( GdprSettings::OPTION, array( 'cookie_days' => 30 ) );
		$now    = time();
		$cookie = self::cookie( 1, array( 'statistics' ), self::UUID, $now - DAY_IN_SECONDS );

		$this->assertSame( array( 'statistics' ), GdprSettings::granted( $cookie, 1 ) );
		$this->assertSame( array(), GdprSettings::granted( str_replace( '~' . ( $now - DAY_IN_SECONDS ) . '~', '~' . $now . '~', $cookie ), 1 ), 'A re-dated cookie fails the signature.' );
		$this->assertSame( array(), GdprSettings::granted( self::cookie( 1, array( 'statistics' ), self::UUID, $now - 31 * DAY_IN_SECONDS ), 1 ), 'Older than the cookie lifetime.' );
		$this->assertSame( array(), GdprSettings::granted( self::cookie( 1, array( 'statistics' ), self::UUID, $now + 600 ), 1 ), 'More than 5 minutes in the future.' );
		$this->assertSame( array( 'statistics' ), GdprSettings::granted( self::cookie( 1, array( 'statistics' ), self::UUID, $now + 60 ), 1 ), 'Small clock skew is fine.' );
	}

	public function test_an_empty_signing_secret_is_an_error_and_no_cookie_verifies(): void {
		$cookie                             = self::cookie( 1, array( 'statistics' ) );
		$GLOBALS['bs_test_filters']['salt'] = array( static fn(): string => '' );

		try {
			$this->assertSame( array(), GdprSettings::granted( $cookie, 1 ) );
			$this->expectException( \RuntimeException::class );
			GdprSettings::sign( self::UUID, 1, time(), array() );
		} finally {
			unset( $GLOBALS['bs_test_filters']['salt'] );
		}
	}

	public function test_proof_is_kept_at_least_as_long_as_the_cookie_lives(): void {
		$clean = GdprSettings::sanitize(
			array(
				'cookie_days'    => '395',
				'consent_months' => '1',
			),
			true
		);

		$this->assertSame( 14, $clean['consent_months'], '395 days need 14 months of proof.' );

		\update_option(
			GdprSettings::OPTION,
			array(
				'cookie_days'    => 200,
				'consent_months' => 1,
			)
		);
		$this->assertSame( 7, GdprSettings::get()['consent_months'], 'Stored older settings are read with the same floor.' );
	}

	public function test_a_category_counts_only_when_all_its_services_are_allowed(): void {
		\update_option(
			GdprSettings::OPTION,
			array(
				'services' => array(
					array(
						'id'       => 'ga',
						'name'     => 'GA',
						'category' => 'statistics',
					),
					array(
						'id'       => 'hotjar',
						'name'     => 'Hotjar',
						'category' => 'statistics',
					),
				),
			)
		);

		$one = GdprSettings::resolve( array( 'statistics', 'ga', 'marketing', 'necessary', 'bs_consent', 'nope', array( 'x' ) ) );
		$all = GdprSettings::resolve( array( 'ga', 'hotjar' ) );

		$this->assertSame( array( 'ga' ), $one['services'] );
		$this->assertSame( array( 'marketing' ), $one['categories'], 'Statistics is not whole; Marketing has no services, so its own key counts.' );
		$this->assertSame( array( 'statistics' ), $all['categories'] );
		$this->assertSame( array( 'statistics', 'ga', 'hotjar' ), $all['keys'] );
	}

	public function test_changing_categories_or_services_asks_every_visitor_again(): void {
		$base = array(
			'categories' => array(
				array(
					'id'    => 'statistics',
					'label' => 'Statistics',
				),
			),
		);
		\update_option( GdprSettings::OPTION, GdprSettings::sanitize( $base, true ) );
		$version = GdprSettings::get()['version'];

		$this->assertSame( $version, GdprSettings::sanitize( $base, true )['version'], 'Saving without changes keeps the version.' );

		$base['categories'][0]['services'] = array( array( 'name' => 'GA' ) );
		$this->assertSame( $version + 1, GdprSettings::sanitize( $base, true )['version'] );

		GdprSettings::bump_version();
		$this->assertSame( $version + 1, GdprSettings::get()['version'] );
	}

	public function test_contacts_and_retention_settings_are_cleaned(): void {
		$clean = GdprSettings::sanitize(
			array(
				'controller_name'         => '<b>Acme</b> Ltd',
				'dpo_email'               => 'dpo@example.com',
				'authority_url'           => 'javascript:alert(1)',
				'notify_emails'           => 'a@example.com, not-an-email ,b@example.com',
				'consent_months'          => '999',
				'inactive_account_months' => '-3',
				'minimum_age'             => '5',
			),
			true
		);

		$this->assertSame( 'Acme Ltd', $clean['controller_name'] );
		$this->assertSame( 'dpo@example.com', $clean['dpo_email'] );
		$this->assertSame( 120, $clean['consent_months'] );
		$this->assertSame( 0, $clean['inactive_account_months'] );
		$this->assertSame( 13, $clean['minimum_age'] );
		$this->assertStringNotContainsString( 'not-an-email', $clean['notify_emails'] );
		$this->assertStringNotContainsString( 'javascript', $clean['authority_url'] );
	}

	public function test_old_retention_setting_is_read_as_consent_months(): void {
		\update_option( GdprSettings::OPTION, array( 'retention_months' => 12 ) );

		$this->assertSame( 12, GdprSettings::get()['consent_months'] );
	}

	public function test_js_consent_test_matches_signed_cookie_keys(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		$expression = GdprSettings::js_consent_test( 'bs_theme' );
		preg_match( '#^/(.*)/\.test#', $expression, $found );
		$pattern = '#' . $found[1] . '#';

		$this->assertSame( 1, preg_match( $pattern, 'bs_consent=' . self::cookie( 1, array( 'preferences', 'bs_theme' ) ) ) );
		$this->assertSame( 1, preg_match( $pattern, 'bs_consent=' . self::cookie( 1, array( 'bs_theme' ) ) ) );
		$this->assertSame( 0, preg_match( $pattern, 'bs_consent=' . self::cookie( 1, array( 'bs_themes' ) ) ) );
	}

	public function test_allows_everything_while_gdpr_is_off(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '0' );
		$this->assertTrue( GdprSettings::allows( 'bs_theme' ) );
	}

	public function test_allows_only_what_the_visitor_consented_to(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		$this->assertFalse( GdprSettings::allows( 'bs_theme' ) );

		$_COOKIE[ GdprSettings::COOKIE ] = self::cookie( 1, array( 'preferences', 'bs_theme' ) );

		$this->assertTrue( GdprSettings::allows( 'bs_theme' ) );
		$this->assertFalse( GdprSettings::allows( 'bs_lang' ) );
	}

	public function test_consent_keys_exclude_necessary_items(): void {
		$keys = GdprSettings::consent_keys();

		$this->assertContains( 'statistics', $keys );
		$this->assertContains( 'bs_theme', $keys );
		$this->assertNotContains( 'necessary', $keys );
		$this->assertNotContains( 'bs_consent', $keys );
	}

	public function test_plugins_add_their_cookies_through_a_filter(): void {
		$GLOBALS['bs_test_filters']['bs_gdpr_services'] = array(
			static fn( array $services ): array => array_merge(
				$services,
				array(
					array(
						'id'       => 'bs_store_cart',
						'name'     => 'Shopping cart',
						'category' => 'necessary',
						'cookies'  => 'bs_store_cart',
					),
					array( 'name' => 'Broken entry without id' ),
					array(
						'id'       => 'bs_other',
						'name'     => 'Unknown category',
						'category' => 'nowhere',
					),
				)
			),
		);

		try {
			$services = array_column( GdprSettings::services(), null, 'id' );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_gdpr_services'] );
		}

		$this->assertSame( 'bs_store_cart', $services['bs_store_cart']['cookies'] );
		$this->assertSame( '', $services['bs_store_cart']['script'] );
		$this->assertArrayNotHasKey( 'bs_other', $services );
		$this->assertArrayNotHasKey( '', $services );
		$this->assertArrayHasKey( 'bs_consent', $services );
	}
}
