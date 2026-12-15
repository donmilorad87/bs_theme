<?php
/**
 * Search Settings - Admin AJAX handlers for search management.
 *
 * Handles reindexing, page list retrieval, and exclusion toggling.
 *
 * @package BlazingSun\Search
 */

namespace BlazingSun\Search;

class SearchSettings {

	/** @var int Maximum pages to return in the admin list. */
	const MAX_ADMIN_PAGES = 2000;

	/**
	 * Verify an AJAX request with nonce and capability check.
	 *
	 * @return void Dies on failure.
	 */
	private function verify_ajax_request() {
		assert( function_exists( 'check_ajax_referer' ), 'check_ajax_referer must exist' );
		assert( function_exists( 'current_user_can' ), 'current_user_can must exist' );

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'bs_search_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid nonce.', 'blazing-sun' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'blazing-sun' ) ) );
		}
	}

	/**
	 * AJAX: rebuild the index in chunks. `after_id` = -1 starts a rebuild or
	 * resumes an unfinished one; afterwards the client sends back the cursor.
	 *
	 * @return void
	 */
	public function bs_admin_search_reindex() {
		$this->verify_ajax_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in verify_ajax_request().
		$after_id = isset( $_POST['after_id'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['after_id'] ) ) : -1;
		$step     = SearchService::create()->rebuild_step( max( -1, $after_id ) );

		if ( '' !== $step['error'] ) {
			wp_send_json_error(
				array(
					/* translators: %s: error reported by Elasticsearch */
					'message' => sprintf( __( 'Elasticsearch did not accept the index: %s. Search keeps using MySQL. Click "Reindex All" again to resume.', 'blazing-sun' ), $step['error'] ),
				) + $step
			);
		}

		$step['message'] = 0 === $step['left']
			? __( 'Search index rebuilt.', 'blazing-sun' )
			/* translators: %d: number of pages and posts still to index */
			: sprintf( __( 'Indexing… %d pages and posts to go.', 'blazing-sun' ), $step['left'] );
		wp_send_json_success( $step );
	}

	/**
	 * AJAX: save the engine choice and the Elasticsearch connection.
	 *
	 * @return void
	 */
	public function bs_admin_search_save_engine() {
		$this->verify_ajax_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in verify_ajax_request(); every field is validated in EngineSettings::with_input().
		$input = json_decode( isset( $_POST['input'] ) ? (string) wp_unslash( $_POST['input'] ) : '', true );
		if ( ! is_array( $input ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid input.', 'blazing-sun' ) ) );
		}
		update_option( EngineSettings::OPTION, EngineSettings::load()->with_input( $input ), false );
		delete_option( SearchService::STATE_OPTION );

		$settings = EngineSettings::load();
		if ( ! $settings->is_elasticsearch() ) {
			wp_send_json_success(
				array( 'message' => __( 'Saved. Search uses MySQL.', 'blazing-sun' ) ) + $settings->public_view()
			);
		}
		$this->send_health( $settings, __( 'Saved. Elasticsearch answers: click "Reindex All" to fill its index.', 'blazing-sun' ) );
	}

	/**
	 * AJAX: check the saved Elasticsearch connection.
	 *
	 * @return void
	 */
	public function bs_admin_search_test_engine() {
		$this->verify_ajax_request();

		$settings = EngineSettings::load();
		if ( ! $settings->is_elasticsearch() ) {
			wp_send_json_error( array( 'message' => __( 'Choose Elasticsearch, enter its URL and save first.', 'blazing-sun' ) ) );
		}
		$this->send_health( $settings, __( 'Connection works: Elasticsearch answers.', 'blazing-sun' ) );
	}

	private function send_health( EngineSettings $settings, string $ok_message ): void {
		$error = (string) SearchService::create()->remote()?->health();
		if ( '' !== $error ) {
			wp_send_json_error(
				array(
					/* translators: %s: connection error */
					'message' => sprintf( __( 'Elasticsearch is not reachable: %s. Search falls back to MySQL until it is.', 'blazing-sun' ), $error ),
				) + $settings->public_view()
			);
		}
		wp_send_json_success( array( 'message' => $ok_message ) + $settings->public_view() );
	}

	/**
	 * AJAX: Get all indexed pages for the admin list.
	 *
	 * @return void
	 */
	public function bs_admin_search_get_pages() {
		$this->verify_ajax_request();

		global $wpdb;
		assert( is_object( $wpdb ), 'wpdb must be available' );

		$index_table = $wpdb->prefix . 'bs_search_index';

		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $index_table )
		);

		if ( ! $table_exists ) {
			wp_send_json_success(
				array(
					'pages'   => array(),
					'message' => __( 'Search index not yet created. Click "Reindex" to build it.', 'blazing-sun' ),
				)
			);
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, title, url, post_type, excluded, indexed_at
				 FROM {$index_table}
				 ORDER BY title ASC
				 LIMIT %d",
				self::MAX_ADMIN_PAGES
			)
		);

		$pages = array();
		$max   = min( count( $rows ), self::MAX_ADMIN_PAGES );

		for ( $i = 0; $i < $max; $i++ ) {
			$pages[] = array(
				'post_id'    => (int) $rows[ $i ]->post_id,
				'title'      => $rows[ $i ]->title,
				'url'        => $rows[ $i ]->url,
				'post_type'  => $rows[ $i ]->post_type,
				'excluded'   => (int) $rows[ $i ]->excluded,
				'indexed_at' => $rows[ $i ]->indexed_at,
			);
		}

		wp_send_json_success( array( 'pages' => $pages ) );
	}

	/**
	 * AJAX: Toggle exclusion for a page.
	 *
	 * @return void
	 */
	public function bs_admin_search_toggle_exclusion() {
		$this->verify_ajax_request();

		$input = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '{}';
		if ( ! is_string( $input ) ) {
			$input = '{}';
		}

		$decoded = json_decode( $input, true );
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid input.', 'blazing-sun' ) ) );
		}

		$post_id  = isset( $decoded['post_id'] ) ? absint( $decoded['post_id'] ) : 0;
		$excluded = isset( $decoded['excluded'] ) ? (int) (bool) $decoded['excluded'] : 0;

		if ( $post_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'blazing-sun' ) ) );
		}

		global $wpdb;
		assert( is_object( $wpdb ), 'wpdb must be available' );

		$index_table = $wpdb->prefix . 'bs_search_index';

		$wpdb->update(
			$index_table,
			array( 'excluded' => $excluded ),
			array( 'post_id' => $post_id ),
			array( '%d' ),
			array( '%d' )
		);

		wp_send_json_success(
			array(
				'message'  => $excluded
					? __( 'Page excluded from search.', 'blazing-sun' )
					: __( 'Page included in search.', 'blazing-sun' ),
				'post_id'  => $post_id,
				'excluded' => $excluded,
			)
		);
	}
}
