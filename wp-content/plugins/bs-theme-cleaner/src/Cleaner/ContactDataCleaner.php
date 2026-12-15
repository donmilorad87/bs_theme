<?php
/**
 * Deletes Blazing Sun contact-form CPT posts (forms + submitted messages).
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner\Cleaner;

final class ContactDataCleaner {

	private const POST_TYPES = array( 'bs_contact_form', 'bs_contact_message' );

	private const BATCH_SIZE = 5000;

	public function run(): int {
		$removed = 0;
		foreach ( self::POST_TYPES as $post_type ) {
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => self::BATCH_SIZE,
					'fields'         => 'ids',
				)
			);
			if ( ! is_array( $ids ) ) {
				continue;
			}
			foreach ( $ids as $post_id ) {
				if ( wp_delete_post( (int) $post_id, true ) ) {
					++$removed;
				}
			}
		}
		return $removed;
	}
}
