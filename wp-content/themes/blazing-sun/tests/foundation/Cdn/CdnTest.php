<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Cdn;

use BlazingSun\Cdn\CdnSettings;
use BlazingSun\Cdn\MediaSync;
use BlazingSun\Cdn\ObjectStorage;
use BlazingSun\Cdn\S3Client;
use PHPUnit\Framework\TestCase;

final class CdnTest extends TestCase {

	private const UPLOADS = '/tmp/wp-stub-uploads';

	protected function setUp(): void {
		if ( ! is_dir( self::UPLOADS . '/2026/12' ) ) {
			mkdir( self::UPLOADS . '/2026/12', 0777, true );
		}
		file_put_contents( self::UPLOADS . '/2026/12/photo.jpg', 'full-size' );
		file_put_contents( self::UPLOADS . '/2026/12/photo-150x150.jpg', 'thumb' );
		$GLOBALS['bs_test_attached_files']  = array( 7 => self::UPLOADS . '/2026/12/photo.jpg' );
		$GLOBALS['bs_test_attachment_meta'] = array(
			7 => array(
				'sizes' => array(
					'thumbnail' => array( 'file' => 'photo-150x150.jpg' ),
					'gone'      => array( 'file' => 'deleted-from-disk.jpg' ),
				),
			),
		);
		$GLOBALS['bs_test_post_meta']       = array();
	}

	private function settings( string $provider, array $fields ): CdnSettings {
		return new CdnSettings(
			array(
				'provider'  => $provider,
				'providers' => array( $provider => $fields ),
			)
		);
	}

	private function storage(): ObjectStorage {
		return new class() implements ObjectStorage {
			/** @var array<string, string> key => content */
			public array $objects = array();
			public int $puts      = 0;
			public bool $broken   = false;

			public function put( string $key, string $in_file_path, string $mime ): bool {
				if ( $this->broken ) {
					return false;
				}
				++$this->puts;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture file.
				$this->objects[ $key ] = (string) file_get_contents( $in_file_path );
				return true;
			}

			public function head( string $key ): ?array {
				return isset( $this->objects[ $key ] )
					? array(
						'size' => strlen( $this->objects[ $key ] ),
						'etag' => md5( $this->objects[ $key ] ),
					)
					: null;
			}

			public function delete( string $key ): bool {
				unset( $this->objects[ $key ] );
				return true;
			}

			public function last_error(): string {
				return 'boom';
			}
		};
	}

	/** Test vector from the AWS "Signature V4, GET Object" documentation example. */
	public function test_signature_matches_the_aws_documentation_example(): void {
		$client = new S3Client( 'https://s3.amazonaws.com', 'us-east-1', 'examplebucket', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', true );
		$empty  = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

		$header = $client->authorization(
			'GET',
			'/test.txt',
			array(
				'host'                 => 'examplebucket.s3.amazonaws.com',
				'range'                => 'bytes=0-9',
				'x-amz-content-sha256' => $empty,
				'x-amz-date'           => '20130524T000000Z',
			),
			$empty,
			'20130524T000000Z'
		);

		$this->assertStringEndsWith( 'Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $header );
		$this->assertStringContainsString( 'SignedHeaders=host;range;x-amz-content-sha256;x-amz-date', $header );
	}

	public function test_first_sync_uploads_every_existing_file_and_marks_the_attachment(): void {
		$settings = $this->settings(
			's3',
			array(
				'bucket' => 'b',
				'region' => 'eu-central-1',
				'prefix' => 'media',
			)
		);
		$storage  = $this->storage();

		$result = ( new MediaSync( $storage, $settings ) )->sync_attachment( 7 );

		$this->assertSame( 2, $result['uploaded'] );
		$this->assertSame( array( 'media/2026/12/photo.jpg', 'media/2026/12/photo-150x150.jpg' ), array_keys( $storage->objects ) );
		$this->assertTrue( MediaSync::is_synced( 7, $settings->target() ) );
	}

	public function test_second_sync_skips_identical_files_and_reuploads_changed_ones(): void {
		$settings = $this->settings(
			's3',
			array(
				'bucket' => 'b',
				'region' => 'eu-central-1',
			)
		);
		$storage  = $this->storage();
		$sync     = new MediaSync( $storage, $settings );
		$sync->sync_attachment( 7 );

		$this->assertSame( array( 0, 2 ), array_slice( array_values( $sync->sync_attachment( 7 ) ), 0, 2 ) );

		/* Same length, different bytes: only the checksum can tell. */
		file_put_contents( self::UPLOADS . '/2026/12/photo-150x150.jpg', 'THUMB' );
		$this->assertSame( array( 1, 1 ), array_slice( array_values( $sync->sync_attachment( 7 ) ), 0, 2 ) );
		$this->assertSame( 'THUMB', $storage->objects['2026/12/photo-150x150.jpg'] );
	}

	public function test_failed_upload_leaves_the_attachment_unsynced(): void {
		$settings        = $this->settings(
			's3',
			array(
				'bucket' => 'b',
				'region' => 'eu-central-1',
			)
		);
		$storage         = $this->storage();
		$storage->broken = true;

		$result = ( new MediaSync( $storage, $settings ) )->sync_attachment( 7 );

		$this->assertSame( 2, $result['failed'] );
		$this->assertSame( 'boom', $result['error'] );
		$this->assertFalse( MediaSync::is_synced( 7, $settings->target() ) );
	}

	public function test_changing_the_bucket_changes_the_target(): void {
		$a = $this->settings(
			's3',
			array(
				'bucket' => 'one',
				'region' => 'eu-central-1',
			)
		);
		$b = $this->settings(
			's3',
			array(
				'bucket' => 'two',
				'region' => 'eu-central-1',
			)
		);
		$c = $this->settings(
			'wasabi',
			array(
				'bucket' => 'one',
				'region' => 'eu-central-1',
			)
		);

		$this->assertNotSame( $a->target(), $b->target() );
		$this->assertNotSame( $a->target(), $c->target() );
		$this->assertSame( '', $this->settings( 'pull', array( 'url' => 'https://cdn.example.com' ) )->target() );
	}

	public function test_media_base_url_per_provider_kind(): void {
		$uploads = 'https://example.com/wp-content/uploads';

		$this->assertSame( 'https://cdn.example.com/wp-content/uploads', $this->settings( 'pull', array( 'url' => 'https://cdn.example.com/' ) )->media_base_url( $uploads ) );
		$this->assertSame(
			'https://b.s3.eu-central-1.amazonaws.com/media',
			$this->settings(
				's3',
				array(
					'bucket' => 'b',
					'region' => 'eu-central-1',
					'prefix' => 'media',
				)
			)->media_base_url( $uploads )
		);
		$this->assertSame(
			'https://img.example.com',
			$this->settings(
				'r2',
				array(
					'bucket'     => 'b',
					'account'    => 'acc',
					'public_url' => 'https://img.example.com',
				)
			)->media_base_url( $uploads )
		);
		$this->assertSame( '', ( new CdnSettings( array() ) )->media_base_url( $uploads ) );
	}

	public function test_input_is_cleaned_and_a_blank_secret_keeps_the_saved_one(): void {
		$saved = $this->settings(
			's3',
			array(
				'bucket'     => 'b',
				'secret_key' => 'old-secret',
			)
		);

		$data = $saved->with_input(
			array(
				'provider' => 's3',
				'fields'   => array(
					'bucket'     => ' <b>new</b> ',
					'secret_key' => '',
					'prefix'     => '/../media files/',
					'public_url' => 'javascript:alert(1)',
				),
			)
		);

		$this->assertSame( 'new', $data['providers']['s3']['bucket'] );
		$this->assertSame( 'old-secret', $data['providers']['s3']['secret_key'] );
		$this->assertSame( '../mediafiles', $data['providers']['s3']['prefix'] );
		$this->assertArrayNotHasKey( 'public_url', $data['providers']['s3'] );
		$this->assertSame( 'off', $saved->with_input( array( 'provider' => 'evil' ) )['provider'] );
	}
}
