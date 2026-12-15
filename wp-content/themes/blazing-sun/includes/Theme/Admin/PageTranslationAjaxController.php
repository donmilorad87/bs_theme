<?php
/**
 * PageTranslationAjaxController — list pages by language, update a
 * translated page, and duplicate a page into a target language.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Multilang\LanguagePageManager;
use BlazingSun\Seo\Admin\AjaxRequestParser;

final class PageTranslationAjaxController {

	private const NONCE_ACTION = 'bs_lang_nonce';
	private const MAX_PAGES    = 200;

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function list_by_language(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$iso2 = isset( $_POST['iso2'] ) ? sanitize_text_field( wp_unslash( $_POST['iso2'] ) ) : '';
		if ( '' === $iso2 ) {
			wp_send_json_error( array( 'message' => __( 'Language code is required.', 'blazing-sun' ) ) );
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => self::MAX_PAGES,
				'meta_key'       => 'bs_language', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded admin lookup.
				'meta_value'     => $iso2, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- bounded admin lookup.
				'orderby'        => 'title',
				'order'          => 'ASC',
			),
		);

		$result = array();
		$count  = 0;
		foreach ( (array) $pages as $page ) {
			if ( $count >= self::MAX_PAGES ) {
				break;
			}
			++$count;
			$group    = get_post_meta( $page->ID, 'bs_translation_group', true );
			$result[] = array(
				'id'        => $page->ID,
				'title'     => $page->post_title,
				'slug'      => $page->post_name,
				'status'    => $page->post_status,
				'parent_id' => $page->post_parent,
				'group'     => is_string( $group ) ? $group : '',
				'edit_url'  => get_edit_post_link( $page->ID, 'raw' ),
			);
		}

		wp_send_json_success( array( 'pages' => $result ) );
	}

	public function save_translation(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$decoded = $this->decode_raw_input();
		if ( empty( $decoded['post_id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page data.', 'blazing-sun' ) ) );
			return;
		}

		$post_id = absint( $decoded['post_id'] );
		$post    = get_post( $post_id );
		if ( ! $post || 'page' !== $post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Page not found.', 'blazing-sun' ) ) );
			return;
		}

		$update = array( 'ID' => $post_id );
		if ( isset( $decoded['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $decoded['title'] );
		}
		if ( isset( $decoded['content'] ) ) {
			$update['post_content'] = wp_kses_post( (string) $decoded['content'] );
		}
		if ( isset( $decoded['slug'] ) ) {
			$update['post_name'] = sanitize_title( (string) $decoded['slug'] );
		}
		if ( isset( $decoded['parent_id'] ) ) {
			$parent_id = absint( $decoded['parent_id'] );
			if ( $parent_id !== $post_id ) {
				$update['post_parent'] = $parent_id;
			}
		}

		$result = wp_update_post( $update, true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			return;
		}

		$updated_post = get_post( $post_id );
		$response     = array( 'message' => __( 'Page updated.', 'blazing-sun' ) );
		if ( null !== $updated_post ) {
			$response['slug']      = $updated_post->post_name;
			$response['title']     = $updated_post->post_title;
			$response['parent_id'] = $updated_post->post_parent;
		}
		wp_send_json_success( $response );
	}

	public function duplicate(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$target_iso2 = isset( $_POST['target_iso2'] ) ? sanitize_text_field( wp_unslash( $_POST['target_iso2'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( $post_id <= 0 || '' === $target_iso2 ) {
			wp_send_json_error( array( 'message' => __( 'Post ID and target language are required.', 'blazing-sun' ) ) );
			return;
		}

		$source_post = get_post( $post_id );
		if ( ! $source_post || 'page' !== $source_post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Source page not found.', 'blazing-sun' ) ) );
			return;
		}

		$new_id = ( new LanguagePageManager() )->duplicate_single_page( $source_post, $target_iso2 );
		if ( $new_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Failed to duplicate page.', 'blazing-sun' ) ) );
			return;
		}

		wp_send_json_success(
			array(
				'message' => __( 'Page duplicated.', 'blazing-sun' ),
				'new_id'  => $new_id,
			),
		);
	}

	private function ensure_languages_enabled(): void {
		if ( ! bs_normalize_boolean( get_theme_mod( 'bs_languages_enabled', true ) ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Languages are disabled.', 'blazing-sun' ),
					'type'    => 'error',
				),
				403,
			);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function decode_raw_input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; decoded below.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '';
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}
}
