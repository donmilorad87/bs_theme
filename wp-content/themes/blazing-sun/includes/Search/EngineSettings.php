<?php
/**
 * Which engine answers searches: MySQL (default, works on shared hosting)
 * or Elasticsearch (a VPS with an Elasticsearch server).
 *
 * Saved on the Search admin page (option bs_search_engine). When nothing is
 * saved, WORDPRESS_SEARCH_BACKEND and WORDPRESS_ELASTICSEARCH_URL set it at
 * deploy time. Passwords and API keys are never sent back to the browser.
 *
 * @package BlazingSun\Search
 */

declare(strict_types=1);

namespace BlazingSun\Search;

final class EngineSettings {

	public const OPTION = 'bs_search_engine';

	public const MYSQL = 'mysql';

	public const ELASTICSEARCH = 'elasticsearch';

	/**
	 * @param array<string, mixed> $data Saved option value.
	 */
	public function __construct( private readonly array $data ) {}

	public static function load(): self {
		$data = get_option( self::OPTION, array() );
		return new self( is_array( $data ) ? $data : array() );
	}

	public function engine(): string {
		$engine = (string) ( $this->data['engine'] ?? getenv( 'WORDPRESS_SEARCH_BACKEND' ) );
		return self::ELASTICSEARCH === $engine ? self::ELASTICSEARCH : self::MYSQL;
	}

	/** Elasticsearch is chosen and has an address. */
	public function is_elasticsearch(): bool {
		return self::ELASTICSEARCH === $this->engine() && '' !== $this->url();
	}

	public function url(): string {
		$url = (string) ( $this->data['url'] ?? '' );
		return '' !== $url ? $url : self::clean_url( (string) getenv( 'WORDPRESS_ELASTICSEARCH_URL' ) );
	}

	public function username(): string {
		return (string) ( $this->data['username'] ?? '' );
	}

	public function password(): string {
		return (string) ( $this->data['password'] ?? '' );
	}

	public function api_key(): string {
		return (string) ( $this->data['api_key'] ?? '' );
	}

	/** Saved index name, else one built from the site address and table prefix so two sites never share an index. */
	public function index_name(): string {
		$saved = self::clean_index_name( (string) ( $this->data['index_name'] ?? '' ) );
		if ( '' !== $saved ) {
			return $saved;
		}
		$prefix = isset( $GLOBALS['wpdb']->prefix ) ? (string) $GLOBALS['wpdb']->prefix : 'wp_';
		return self::clean_index_name( 'bs-' . wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . $prefix );
	}

	/**
	 * What the admin page may show.
	 *
	 * @return array<string, mixed>
	 */
	public function public_view(): array {
		return array(
			'engine'       => $this->engine(),
			'url'          => $this->url(),
			'username'     => $this->username(),
			'index_name'   => $this->index_name(),
			'has_password' => '' !== $this->password(),
			'has_api_key'  => '' !== $this->api_key(),
		);
	}

	/**
	 * Validate what the admin form sent. Blank secrets keep the saved ones.
	 *
	 * @param array<string, mixed> $input engine, url, username, password, api_key, index_name, clear_credentials.
	 * @return array<string, string> New option value.
	 */
	public function with_input( array $input ): array {
		$clear = ! empty( $input['clear_credentials'] );
		$data  = array(
			'engine'     => self::ELASTICSEARCH === ( $input['engine'] ?? '' ) ? self::ELASTICSEARCH : self::MYSQL,
			'url'        => self::clean_url( (string) ( $input['url'] ?? '' ) ),
			'username'   => $clear ? '' : sanitize_text_field( (string) ( $input['username'] ?? '' ) ),
			'index_name' => self::clean_index_name( (string) ( $input['index_name'] ?? '' ) ),
		);
		foreach ( array( 'password', 'api_key' ) as $secret ) {
			$value           = trim( (string) ( $input[ $secret ] ?? '' ) );
			$data[ $secret ] = $clear ? '' : ( '' !== $value ? $value : (string) ( $this->data[ $secret ] ?? '' ) );
		}
		return $data;
	}

	private static function clean_url( string $url ): string {
		$url = rtrim( esc_url_raw( trim( $url ), array( 'http', 'https' ) ), '/' );
		return in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ? $url : '';
	}

	/** Elasticsearch index names: lowercase, no spaces or slashes, must not start with - _ +. */
	private static function clean_index_name( string $name ): string {
		$name = trim( (string) preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( $name ) ), '-_+' );
		return substr( (string) preg_replace( '/-{2,}/', '-', $name ), 0, 200 );
	}
}
