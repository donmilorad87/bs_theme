<?php
/**
 * AvatarOverrideSubscriber — swaps WordPress avatars for a locally
 * uploaded image (stored as `bs_avatar_id` user meta) and blocks
 * external Gravatar fetches for subscriber-role users without a local
 * avatar.
 *
 * @package BlazingSun\Theme\Avatar
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Avatar;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Comment;
use WP_User;

final class AvatarOverrideSubscriber implements HookSubscriberInterface {

	private const TRANSPARENT_GIF = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';

	public function get_subscribed_hooks(): array {
		return array(
			'pre_get_avatar_data' => array( 'override_avatar_with_local', 10, 2 ),
		);
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function override_avatar_with_local( mixed $args, mixed $id_or_email ): array {
		if ( ! is_array( $args ) ) {
			return array();
		}

		$user_id = $this->resolve_user_id( $id_or_email );
		if ( $user_id <= 0 ) {
			return $args;
		}

		$user      = get_user_by( 'id', $user_id );
		$avatar_id = (int) get_user_meta( $user_id, 'bs_avatar_id', true );

		if ( $avatar_id <= 0 ) {
			if ( $user instanceof WP_User && in_array( 'subscriber', (array) $user->roles, true ) ) {
				$args['url']           = self::TRANSPARENT_GIF;
				$args['found_avatar']  = true;
				$args['force_default'] = true;
				$args['default']       = '';
			}
			return $args;
		}

		$url = wp_get_attachment_image_url( $avatar_id, 'thumbnail' );
		if ( $url ) {
			$args['url']          = $url;
			$args['found_avatar'] = true;
		}
		return $args;
	}

	private function resolve_user_id( mixed $id_or_email ): int {
		if ( is_numeric( $id_or_email ) ) {
			return (int) $id_or_email;
		}
		if ( $id_or_email instanceof WP_User ) {
			return (int) $id_or_email->ID;
		}
		if ( $id_or_email instanceof WP_Comment ) {
			return (int) $id_or_email->user_id;
		}
		if ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );
			return $user ? (int) $user->ID : 0;
		}
		return 0;
	}
}
