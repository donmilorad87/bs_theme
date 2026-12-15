<?php
/**
 * CdnSubscriber — serves media from the active CDN and keeps the bucket
 * in step with the media library.
 *
 * URLs are rewritten on the public site only. In wp-admin and the REST API
 * (block editor) the original URLs stay, so CDN URLs are never saved into
 * post content and switching the CDN off cannot break stored links.
 *
 * @package BlazingSun\Cdn
 */

declare(strict_types=1);

namespace BlazingSun\Cdn;

use BlazingSun\Hooks\HookSubscriberInterface;

final class CdnSubscriber implements HookSubscriberInterface {

	private ?CdnSettings $settings = null;

	public function get_subscribed_hooks(): array {
		return array(
			'wp_get_attachment_url'         => array( 'filter_attachment_url', 20, 2 ),
			'wp_calculate_image_srcset'     => array( 'filter_srcset', 20, 5 ),
			'wp_content_img_tag'            => array( 'filter_content_img_tag', 20, 3 ),
			/* Fires after an upload and after every image edit, once all sizes exist. */
			'wp_update_attachment_metadata' => array( 'upload_attachment', 99, 2 ),
			'delete_attachment'             => array( 'delete_attachment', 10, 1 ),
		);
	}

	public function filter_attachment_url( mixed $url, mixed $attachment_id ): mixed {
		return is_string( $url ) ? $this->rewrite( $url, (int) $attachment_id ) : $url;
	}

	public function filter_srcset( mixed $sources, mixed $size_array, mixed $image_src, mixed $image_meta, mixed $attachment_id ): mixed {
		if ( ! is_array( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as $width => $source ) {
			if ( isset( $source['url'] ) ) {
				$sources[ $width ]['url'] = $this->rewrite( (string) $source['url'], (int) $attachment_id );
			}
		}
		return $sources;
	}

	public function filter_content_img_tag( mixed $html, mixed $context, mixed $attachment_id ): mixed {
		return is_string( $html ) ? $this->rewrite( $html, (int) $attachment_id ) : $html;
	}

	public function upload_attachment( mixed $metadata, mixed $attachment_id ): mixed {
		$sync = $this->media_sync();
		if ( null !== $sync ) {
			/* The filter runs before the new metadata is saved, so hand the new sizes to files(). */
			$preview = static fn(): mixed => $metadata;
			add_filter( 'wp_get_attachment_metadata', $preview );
			$sync->sync_attachment( (int) $attachment_id );
			remove_filter( 'wp_get_attachment_metadata', $preview );
		}
		return $metadata;
	}

	public function delete_attachment( mixed $attachment_id ): void {
		$this->media_sync()?->delete_attachment( (int) $attachment_id );
	}

	/**
	 * Swap the uploads base URL for the CDN one inside a URL or an <img> tag.
	 */
	private function rewrite( string $subject, int $attachment_id ): string {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $subject;
		}
		$settings = $this->settings();
		if ( CdnSettings::OFF === $settings->provider() ) {
			return $subject;
		}
		if ( $settings->is_push() && ! MediaSync::is_synced( $attachment_id, $settings->target() ) ) {
			return $subject;
		}
		$local = (string) wp_upload_dir()['baseurl'];
		$cdn   = $settings->media_base_url( $local );
		return '' === $cdn ? $subject : str_replace( $local, $cdn, $subject );
	}

	private function media_sync(): ?MediaSync {
		$storage = $this->settings()->storage();
		return null === $storage ? null : new MediaSync( $storage, $this->settings() );
	}

	private function settings(): CdnSettings {
		$this->settings ??= CdnSettings::load();
		return $this->settings;
	}
}
