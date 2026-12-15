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

	public function test_is_off_until_switched_on(): void {
		$this->assertFalse( GdprSettings::enabled() );

		\update_option( GdprSettings::OPTION_ENABLED, '1' );

		$this->assertTrue( GdprSettings::enabled() );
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

		$_COOKIE[ GdprSettings::COOKIE ] = '1~' . self::UUID . '~1700000000~';

		$this->assertFalse( GdprSettings::allows( 'bs_theme' ) );
	}

	public function test_granted_reads_keys_only_for_the_current_version(): void {
		$cookie = '2~' . self::UUID . '~1700000000~statistics.ga';

		$this->assertSame( array( 'statistics', 'ga' ), GdprSettings::granted( $cookie, 2 ) );
		$this->assertSame( array(), GdprSettings::granted( $cookie, 3 ) );
		$this->assertSame( array(), GdprSettings::granted( 'garbage', 2 ) );
		$this->assertSame( array(), GdprSettings::granted( '2~' . self::UUID . '~1~', 2 ) );
	}

	public function test_allows_everything_while_gdpr_is_off(): void {
		$this->assertTrue( GdprSettings::allows( 'bs_theme' ) );
	}

	public function test_allows_only_what_the_visitor_consented_to(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		$this->assertFalse( GdprSettings::allows( 'bs_theme' ) );

		$_COOKIE[ GdprSettings::COOKIE ] = '1~' . self::UUID . '~1700000000~preferences.bs_theme';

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
