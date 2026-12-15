<?php
/**
 * CDN settings: which provider is active and how to reach it.
 *
 * Two kinds of provider:
 *  - "pull": the CDN fetches files from this site by itself (Kinsta CDN,
 *    Cloudflare, BunnyCDN, KeyCDN, CloudFront in front of the site).
 *    Nothing is uploaded; media URLs just point at the CDN host.
 *  - "push": media files are uploaded to an S3-style bucket and served
 *    from there.
 *
 * Independent of the object/page cache settings.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cdn;

final class CdnSettings {

	public const OPTION = 'bs_cdn_settings';

	public const OFF = 'off';

	public const PULL = 'pull';

	/**
	 * Push providers. `endpoint` placeholders are filled from the saved fields;
	 * `fields` lists what the admin form asks for on top of bucket + keys.
	 */
	private const PUSH = array(
		's3'     => array(
			'label'        => 'Amazon S3',
			'endpoint'     => 'https://s3.{region}.amazonaws.com',
			'fields'       => array( 'region' ),
			'virtual_host' => true,
			'public_url'   => 'https://{bucket}.s3.{region}.amazonaws.com',
		),
		'r2'     => array(
			'label'    => 'Cloudflare R2',
			'endpoint' => 'https://{account}.r2.cloudflarestorage.com',
			'fields'   => array( 'account' ),
			'region'   => 'auto',
		),
		'spaces' => array(
			'label'      => 'DigitalOcean Spaces',
			'endpoint'   => 'https://{region}.digitaloceanspaces.com',
			'fields'     => array( 'region' ),
			'public_url' => 'https://{bucket}.{region}.cdn.digitaloceanspaces.com',
		),
		'b2'     => array(
			'label'    => 'Backblaze B2',
			'endpoint' => 'https://s3.{region}.backblazeb2.com',
			'fields'   => array( 'region' ),
		),
		'wasabi' => array(
			'label'      => 'Wasabi',
			'endpoint'   => 'https://s3.{region}.wasabisys.com',
			'fields'     => array( 'region' ),
			'public_url' => 'https://s3.{region}.wasabisys.com/{bucket}',
		),
		'custom' => array(
			'label'    => 'Other S3-compatible (MinIO, …)',
			'endpoint' => '{endpoint}',
			'fields'   => array( 'endpoint', 'region' ),
		),
	);

	private const TEXT_FIELDS = array( 'account', 'region', 'bucket', 'access_key', 'secret_key' );

	/**
	 * @param array<string, mixed> $data Sanitized option value.
	 */
	public function __construct( private readonly array $data ) {}

	public static function load(): self {
		$data = get_option( self::OPTION, array() );
		return new self( is_array( $data ) ? $data : array() );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function push_providers(): array {
		return self::PUSH;
	}

	public function provider(): string {
		$provider = (string) ( $this->data['provider'] ?? self::OFF );
		return self::PULL === $provider || isset( self::PUSH[ $provider ] ) ? $provider : self::OFF;
	}

	public function is_push(): bool {
		return isset( self::PUSH[ $this->provider() ] );
	}

	/**
	 * Saved fields of one provider (the active one by default).
	 *
	 * @return array<string, string>
	 */
	public function fields( ?string $provider = null ): array {
		$fields = $this->data['providers'][ $provider ?? $this->provider() ] ?? array();
		return is_array( $fields ) ? array_map( 'strval', $fields ) : array();
	}

	/**
	 * Identifies the active bucket. Stored on every uploaded attachment, so
	 * changing provider, bucket or folder makes all media "not uploaded yet".
	 */
	public function target(): string {
		if ( ! $this->is_push() ) {
			return '';
		}
		$f = $this->fields();
		return md5( $this->provider() . '|' . $this->endpoint() . '|' . ( $f['bucket'] ?? '' ) . '|' . ( $f['prefix'] ?? '' ) );
	}

	/**
	 * Bucket key for a path relative to the uploads folder.
	 */
	public function key_for( string $relative_path ): string {
		$prefix = trim( $this->fields()['prefix'] ?? '', '/' );
		return ( '' === $prefix ? '' : $prefix . '/' ) . ltrim( $relative_path, '/' );
	}

	/**
	 * URL that replaces the uploads base URL ('' = no rewriting).
	 *
	 * @param string $uploads_base_url e.g. https://site.com/wp-content/uploads
	 */
	public function media_base_url( string $uploads_base_url ): string {
		$f = $this->fields();
		if ( self::PULL === $this->provider() ) {
			$cdn  = rtrim( $f['url'] ?? '', '/' );
			$path = (string) wp_parse_url( $uploads_base_url, PHP_URL_PATH );
			return '' === $cdn ? '' : $cdn . rtrim( $path, '/' );
		}
		if ( ! $this->is_push() ) {
			return '';
		}
		$public = rtrim( $f['public_url'] ?? '', '/' );
		if ( '' === $public ) {
			$public = $this->fill( (string) ( self::PUSH[ $this->provider() ]['public_url'] ?? $this->endpoint() . '/{bucket}' ) );
		}
		return rtrim( $public . '/' . $this->key_for( '' ), '/' );
	}

	public function storage(): ?ObjectStorage {
		$f = $this->fields();
		if ( ! $this->is_push() || '' === ( $f['bucket'] ?? '' ) || '' === ( $f['access_key'] ?? '' ) || '' === ( $f['secret_key'] ?? '' ) ) {
			return null;
		}
		$definition = self::PUSH[ $this->provider() ];
		return new S3Client(
			$this->endpoint(),
			(string) ( $definition['region'] ?? ( '' !== ( $f['region'] ?? '' ) ? $f['region'] : 'us-east-1' ) ),
			$f['bucket'],
			$f['access_key'],
			$f['secret_key'],
			! empty( $definition['virtual_host'] ),
		);
	}

	/**
	 * Validate what the admin form sent. A blank secret keeps the saved one.
	 *
	 * @param array<string, mixed> $input {provider: string, fields: array<string, string>}
	 * @return array<string, mixed> New option value.
	 */
	public function with_input( array $input ): array {
		$provider = sanitize_key( (string) ( $input['provider'] ?? self::OFF ) );
		if ( self::PULL !== $provider && ! isset( self::PUSH[ $provider ] ) ) {
			$provider = self::OFF;
		}
		$data             = $this->data;
		$data['provider'] = $provider;
		if ( self::OFF === $provider ) {
			return $data;
		}

		$raw   = is_array( $input['fields'] ?? null ) ? $input['fields'] : array();
		$clean = array();
		foreach ( self::TEXT_FIELDS as $name ) {
			$clean[ $name ] = sanitize_text_field( (string) ( $raw[ $name ] ?? '' ) );
		}
		foreach ( array( 'endpoint', 'public_url', 'url' ) as $name ) {
			$url            = rtrim( esc_url_raw( trim( (string) ( $raw[ $name ] ?? '' ) ), array( 'https', 'http' ) ), '/' );
			$clean[ $name ] = in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'https', 'http' ), true ) ? $url : '';
		}
		$clean['prefix'] = trim( (string) preg_replace( '#[^A-Za-z0-9/_.-]#', '', (string) ( $raw['prefix'] ?? '' ) ), '/' );
		if ( '' === $clean['secret_key'] ) {
			$clean['secret_key'] = $this->fields( $provider )['secret_key'] ?? '';
		}
		$data['providers'][ $provider ] = array_filter( $clean, static fn( string $v ): bool => '' !== $v );
		return $data;
	}

	private function endpoint(): string {
		return $this->fill( (string) self::PUSH[ $this->provider() ]['endpoint'] );
	}

	private function fill( string $template ): string {
		$f = $this->fields();
		return strtr(
			$template,
			array(
				'{region}'   => $f['region'] ?? '',
				'{account}'  => $f['account'] ?? '',
				'{bucket}'   => $f['bucket'] ?? '',
				'{endpoint}' => $f['endpoint'] ?? '',
			)
		);
	}
}
