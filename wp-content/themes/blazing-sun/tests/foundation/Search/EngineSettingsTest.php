<?php
/**
 * Search engine choice: MySQL by default, Elasticsearch when chosen.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Search;

use BlazingSun\Search\EngineSettings;
use PHPUnit\Framework\TestCase;

final class EngineSettingsTest extends TestCase {

	protected function setUp(): void {
		unset( $GLOBALS['bs_test_options'][ EngineSettings::OPTION ] );
		self::env( 'WORDPRESS_SEARCH_BACKEND' );
		self::env( 'WORDPRESS_ELASTICSEARCH_URL' );
	}

	protected function tearDown(): void {
		self::env( 'WORDPRESS_SEARCH_BACKEND' );
		self::env( 'WORDPRESS_ELASTICSEARCH_URL' );
	}

	private static function env( string $assignment ): void {
		putenv( $assignment ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- simulates the deploy-time environment.
	}

	public function test_mysql_is_the_default(): void {
		$settings = EngineSettings::load();

		$this->assertSame( EngineSettings::MYSQL, $settings->engine() );
		$this->assertFalse( $settings->is_elasticsearch() );
	}

	public function test_deploy_time_environment_chooses_elasticsearch_when_nothing_is_saved(): void {
		self::env( 'WORDPRESS_SEARCH_BACKEND=elasticsearch' );
		self::env( 'WORDPRESS_ELASTICSEARCH_URL=http://elasticsearch:9200' );

		$settings = EngineSettings::load();

		$this->assertTrue( $settings->is_elasticsearch() );
		$this->assertSame( 'http://elasticsearch:9200', $settings->url() );
	}

	public function test_saved_choice_wins_over_the_environment(): void {
		self::env( 'WORDPRESS_SEARCH_BACKEND=elasticsearch' );
		self::env( 'WORDPRESS_ELASTICSEARCH_URL=http://elasticsearch:9200' );
		update_option( EngineSettings::OPTION, array( 'engine' => EngineSettings::MYSQL ) );

		$settings = EngineSettings::load();

		$this->assertFalse( $settings->is_elasticsearch() );
		$this->assertSame( 'http://elasticsearch:9200', $settings->url(), 'URL still defaults from the environment' );
	}

	public function test_elasticsearch_without_url_stays_on_mysql(): void {
		$settings = new EngineSettings( array( 'engine' => EngineSettings::ELASTICSEARCH ) );

		$this->assertFalse( $settings->is_elasticsearch() );
	}

	public function test_input_is_validated(): void {
		$data = ( new EngineSettings( array() ) )->with_input(
			array(
				'engine'     => 'solr',
				'url'        => 'javascript:alert(1)',
				'username'   => " elastic\n",
				'index_name' => '_My Index/../Site',
			)
		);

		$this->assertSame( EngineSettings::MYSQL, $data['engine'] );
		$this->assertSame( '', $data['url'] );
		$this->assertSame( 'elastic', $data['username'] );
		$this->assertSame( 'my-index-site', $data['index_name'] );
	}

	public function test_blank_secrets_keep_the_saved_ones_and_can_be_removed(): void {
		$saved = new EngineSettings(
			array(
				'engine'   => EngineSettings::ELASTICSEARCH,
				'url'      => 'https://es.example.com:9200/',
				'password' => 'old-pass',
				'api_key'  => 'old-key',
			)
		);

		$kept = $saved->with_input(
			array(
				'engine'   => 'elasticsearch',
				'url'      => 'https://es.example.com:9200/',
				'password' => '',
				'api_key'  => 'new-key',
			)
		);
		$this->assertSame( 'old-pass', $kept['password'] );
		$this->assertSame( 'new-key', $kept['api_key'] );
		$this->assertSame( 'https://es.example.com:9200', $kept['url'] );

		$cleared = $saved->with_input(
			array(
				'engine'            => 'elasticsearch',
				'url'               => 'https://es.example.com:9200',
				'clear_credentials' => true,
			)
		);
		$this->assertSame( '', $cleared['password'] );
		$this->assertSame( '', $cleared['api_key'] );
	}

	public function test_public_view_never_contains_secrets(): void {
		$view = ( new EngineSettings(
			array(
				'password' => 'p',
				'api_key'  => 'k',
			)
		) )->public_view();

		$this->assertTrue( $view['has_password'] );
		$this->assertTrue( $view['has_api_key'] );
		$this->assertStringNotContainsString( '"p"', (string) wp_json_encode( $view ) );
		$this->assertArrayNotHasKey( 'password', $view );
		$this->assertArrayNotHasKey( 'api_key', $view );
	}

	public function test_default_index_name_is_unique_per_site(): void {
		$this->assertSame( 'bs-example-com-wp', ( new EngineSettings( array() ) )->index_name() );
		$this->assertSame( 'shop-a', ( new EngineSettings( array( 'index_name' => 'shop-a' ) ) )->index_name() );
	}
}
