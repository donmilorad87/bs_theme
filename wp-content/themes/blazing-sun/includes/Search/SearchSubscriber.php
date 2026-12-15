<?php
/**
 * SearchSubscriber — keeps the search index in step with the content and
 * replays Elasticsearch writes that failed.
 *
 * @package BlazingSun\Search
 */

declare(strict_types=1);

namespace BlazingSun\Search;

use BlazingSun\Hooks\HookSubscriberInterface;

final class SearchSubscriber implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		return array(
			'save_post'               => array( 'on_save_post', 20, 2 ),
			'before_delete_post'      => array( 'on_delete_post', 10, 1 ),
			SearchService::RETRY_HOOK => array( 'retry_queue' ),
		);
	}

	public function on_save_post( mixed $post_id, mixed $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( (int) $post_id ) ) {
			return;
		}
		if ( ! is_object( $post ) || ! in_array( $post->post_type, SearchIndexer::POST_TYPES, true ) || ! $this->enabled() ) {
			return;
		}
		SearchService::create()->index_post( (int) $post_id );
	}

	public function on_delete_post( mixed $post_id ): void {
		if ( $this->enabled() ) {
			SearchService::create()->remove_post( (int) $post_id );
		}
	}

	public function retry_queue(): void {
		SearchService::create()->retry_queue();
	}

	/** Search switched on and its tables built (the admin's first "Rebuild" creates them). */
	private function enabled(): bool {
		$search_enabled = get_option( 'bs_search_enabled', '1' );
		if ( '0' === $search_enabled || 'off' === $search_enabled ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'bs_search_index' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cheap check per save, as before.
	}
}
