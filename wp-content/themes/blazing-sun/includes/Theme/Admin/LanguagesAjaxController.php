<?php
/**
 * LanguagesAjaxController — save list / add / remove / set default /
 * update handlers for the Languages admin tab.
 *
 * Delegates the interconnected post/page/menu/widget duplication work
 * to `LanguagePageManager` (already a dedicated class in the Multilang
 * namespace) and taxonomy-term lifecycle to `LanguageTaxonomyManager`.
 *
 * Note: bs_admin_add_language and bs_admin_remove_language still delegate to
 * ThemeSettings helpers for post/tag removal logic that hasn't yet been
 * extracted. They stay in the controller as-is for this migration pass
 * and the helpers get pulled out in a follow-up phase.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Multilang\LanguagePageManager;
use BlazingSun\Multilang\Translator;
use BlazingSun\Seo\Admin\AjaxRequestParser;

final class LanguagesAjaxController {

	private const NONCE_ACTION = 'bs_lang_nonce';

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly TranslationFileRepository $files,
		private readonly LanguageTaxonomyManager $taxonomy,
		private readonly LanguagePostDuplicator $duplicator,
		private readonly LanguagePostRemover $remover,
	) {}

	public function add(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$decoded = $this->decode_raw_input();
		if ( empty( $decoded['iso2'] ) || empty( $decoded['native_name'] ) ) {
			wp_send_json_error( $this->error_payload( __( 'Missing required fields (iso2, native_name).', 'blazing-sun' ) ) );
			return;
		}

		$manager   = bs_get_language_manager();
		$lang_data = array(
			'iso2'        => sanitize_text_field( (string) $decoded['iso2'] ),
			'iso3'        => isset( $decoded['iso3'] ) ? sanitize_text_field( (string) $decoded['iso3'] ) : '',
			'native_name' => sanitize_text_field( (string) $decoded['native_name'] ),
			'flag'        => isset( $decoded['flag'] ) ? esc_url_raw( (string) $decoded['flag'] ) : '',
			'locales'     => ! empty( $decoded['locale'] ) ? array( sanitize_text_field( (string) $decoded['locale'] ) ) : array(),
		);

		if ( ! $manager->add( $lang_data ) ) {
			wp_send_json_error( $this->error_payload( __( 'Failed to add language. It may already exist or the limit is reached.', 'blazing-sun' ) ) );
			return;
		}

		$default_lang = $manager->get_default();
		$seed_content = null !== $default_lang && ! empty( $default_lang['iso2'] )
			? $this->files->load( (string) $default_lang['iso2'] )
			: array();
		if ( ! $this->files->save( $lang_data['iso2'], $seed_content ) ) {
			$manager->remove( $lang_data['iso2'] );
			wp_send_json_error( $this->error_payload( __( 'Failed to initialize translation storage for the new language.', 'blazing-sun' ) ) );
			return;
		}

		$this->taxonomy->ensure_category( $lang_data['native_name'] );
		$this->taxonomy->ensure_tag( $lang_data['iso2'] );

		$default_lang   = $manager->get_default();
		$dup_post_count = $this->duplicator->duplicate( $lang_data, is_array( $default_lang ) ? $default_lang : null );

		$page_mgr     = new LanguagePageManager();
		$id_map       = $page_mgr->duplicate_pages_for_language( $lang_data['iso2'] );
		$dup_count    = count( $id_map );
		$menu_count   = $page_mgr->duplicate_menus_for_language( $lang_data['iso2'], $id_map );
		$widget_count = $page_mgr->duplicate_widget_areas_for_language( $lang_data['iso2'] );
		update_option( 'bs_widgets_cloned_' . $lang_data['iso2'], true );

		Translator::clear_cache();

		wp_send_json_success(
			array(
				/* translators: %1$d posts, %2$d pages, %3$d menus, %4$d widget areas. */
				'message'    => sprintf( __( 'Language added. %1$d posts duplicated, %2$d pages duplicated, %3$d menus created, %4$d widget areas configured.', 'blazing-sun' ), $dup_post_count, $dup_count, $menu_count, $widget_count ),
				'languages'  => $manager->get_all(),
				'language'   => $manager->get_by_iso2( $lang_data['iso2'] ),
				'duplicated' => $dup_count,
				'type'       => 'success',
			),
		);
	}

	public function remove(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$iso2              = isset( $_POST['iso2'] ) ? sanitize_text_field( wp_unslash( $_POST['iso2'] ) ) : '';
		$force_delete      = isset( $_POST['force_delete'] ) && 'true' === $_POST['force_delete'];
		$remove_menus      = ! isset( $_POST['remove_menus'] ) || 'true' === $_POST['remove_menus'];
		$remove_widgets    = ! isset( $_POST['remove_widgets'] ) || 'true' === $_POST['remove_widgets'];
		$remove_posts      = ! isset( $_POST['remove_posts'] ) || 'true' === $_POST['remove_posts'];
		$remove_tags       = ! isset( $_POST['remove_tags'] ) || 'true' === $_POST['remove_tags'];
		$remove_categories = ! isset( $_POST['remove_categories'] ) || 'true' === $_POST['remove_categories'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $iso2 ) {
			wp_send_json_error( $this->error_payload( __( 'Language code is required.', 'blazing-sun' ) ) );
			return;
		}

		$manager = bs_get_language_manager();
		$lang    = $manager->get_by_iso2( $iso2 );
		if ( null === $lang ) {
			/* translators: %s: ISO2 language code. */
			wp_send_json_error( $this->error_payload( sprintf( __( 'Language not found: %s', 'blazing-sun' ), $iso2 ) ) );
			return;
		}
		if ( ! empty( $lang['is_default'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Cannot remove the default language.', 'blazing-sun' ),
					'type'    => 'warning',
				),
			);
			return;
		}

		/* Transaction: remove language → remove pages → remove menus → clean widgets → delete JSON.
			If page removal fails, rollback by re-adding the language. */
		$lang_snapshot = $lang;
		if ( ! $manager->remove( $iso2 ) ) {
			wp_send_json_error( $this->error_payload( __( 'Failed to write languages file. Check file permissions on: translations/languages.json', 'blazing-sun' ) ) );
			return;
		}

		$page_mgr   = new LanguagePageManager();
		$page_count = $this->remover->count_pages( $iso2 );
		$removed    = $page_mgr->remove_language_pages( $iso2, $force_delete );
		if ( $page_count > 0 && 0 === $removed ) {
			$manager->add( $lang_snapshot );
			wp_send_json_error( $this->error_payload( __( 'Failed to remove pages. Language removal rolled back.', 'blazing-sun' ) ) );
			return;
		}

		$tag_ids_for_removal = $remove_tags ? $this->remover->connected_tag_ids( $iso2 ) : array();
		$native_name         = (string) ( $lang_snapshot['native_name'] ?? $iso2 );

		$posts_removed   = $remove_posts ? $this->remover->remove_posts( $iso2, $native_name, $force_delete ) : 0;
		$tags_removed    = ( $remove_tags && ! empty( $tag_ids_for_removal ) ) ? $this->remover->delete_tags( $tag_ids_for_removal ) : 0;
		$cats_removed    = $remove_categories ? $this->remover->remove_categories( $native_name ) : 0;
		$menus_removed   = $remove_menus ? $page_mgr->remove_language_menus( $iso2 ) : 0;
		$widgets_cleared = 0;
		if ( $remove_widgets ) {
			$page_mgr->remove_language_widget_instances( $iso2 );
			$widgets_cleared = $page_mgr->remove_language_widget_areas( $iso2 );
			delete_option( 'bs_widgets_cloned_' . $iso2 );
		}

		$this->files->delete( $iso2 );
		Translator::clear_cache();

		wp_send_json_success(
			array(
				'message'   => $this->build_removal_message( $force_delete, $removed, $menus_removed, $widgets_cleared, $posts_removed, $tags_removed, $cats_removed ),
				'languages' => $manager->get_all(),
				'type'      => 'success',
			),
		);
	}

	private function build_removal_message(
		bool $force_delete,
		int $pages,
		int $menus,
		int $widgets,
		int $posts,
		int $tags,
		int $cats
	): string {
		$parts = array();
		if ( $force_delete && $pages > 0 ) {
			/* translators: %d: number of pages permanently deleted. */
			$parts[] = sprintf( __( '%d pages permanently deleted', 'blazing-sun' ), $pages );
		} elseif ( $pages > 0 ) {
			/* translators: %d: number of pages moved to trash. */
			$parts[] = sprintf( __( '%d pages moved to trash', 'blazing-sun' ), $pages );
		}
		if ( $menus > 0 ) {
			/* translators: %d: number of menus removed. */
			$parts[] = sprintf( __( '%d menus removed', 'blazing-sun' ), $menus );
		}
		if ( $widgets > 0 ) {
			/* translators: %d: number of widget areas cleared. */
			$parts[] = sprintf( __( '%d widget areas cleared', 'blazing-sun' ), $widgets );
		}
		if ( $posts > 0 ) {
			/* translators: %d: number of posts removed. */
			$parts[] = sprintf( __( '%d posts removed', 'blazing-sun' ), $posts );
		}
		if ( $tags > 0 ) {
			/* translators: %d: number of tags removed. */
			$parts[] = sprintf( __( '%d tags removed', 'blazing-sun' ), $tags );
		}
		if ( $cats > 0 ) {
			/* translators: %d: number of categories removed. */
			$parts[] = sprintf( __( '%d categories removed', 'blazing-sun' ), $cats );
		}

		$msg = __( 'Language removed.', 'blazing-sun' );
		if ( ! empty( $parts ) ) {
			$msg .= ' ' . implode( ', ', $parts ) . '.';
		}
		return $msg;
	}

	public function save(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$decoded = $this->decode_raw_input();
		if ( empty( $decoded ) ) {
			wp_send_json_error( $this->error_payload( __( 'Invalid languages data.', 'blazing-sun' ) ) );
			return;
		}

		if ( ! $this->files->save_manifest( $decoded ) ) {
			wp_send_json_error( $this->error_payload( __( 'Failed to save languages data.', 'blazing-sun' ) ) );
			return;
		}

		Translator::clear_cache();
		wp_send_json_success(
			array(
				'message' => __( 'Languages saved.', 'blazing-sun' ),
				'type'    => 'success',
			),
		);
	}

	public function set_default(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$iso2 = isset( $_POST['iso2'] ) ? sanitize_text_field( wp_unslash( $_POST['iso2'] ) ) : '';
		if ( '' === $iso2 ) {
			wp_send_json_error( $this->error_payload( __( 'Language code is required.', 'blazing-sun' ) ) );
			return;
		}

		$manager = bs_get_language_manager();
		if ( ! $manager->set_default( $iso2 ) ) {
			wp_send_json_error( $this->error_payload( __( 'Failed to set default language.', 'blazing-sun' ) ) );
			return;
		}

		/* Switch page_on_front to the new default language's homepage. */
		$front_page_id = (int) get_option( 'page_on_front' );
		if ( $front_page_id > 0 ) {
			$new_front = ( new LanguagePageManager() )->get_page_for_language( $front_page_id, $iso2 );
			if ( null !== $new_front && $new_front !== $front_page_id ) {
				update_option( 'page_on_front', $new_front );
			}
		}

		wp_send_json_success(
			array(
				'message'   => __( 'Default language updated.', 'blazing-sun' ),
				'languages' => $manager->get_all(),
				'type'      => 'success',
			),
		);
	}

	public function update(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$decoded = $this->decode_raw_input();
		if ( empty( $decoded['iso2'] ) ) {
			wp_send_json_error( $this->error_payload( __( 'Missing required field: iso2.', 'blazing-sun' ) ) );
			return;
		}
		if ( empty( $decoded['native_name'] ) ) {
			wp_send_json_error( $this->error_payload( __( 'Native name cannot be empty.', 'blazing-sun' ) ) );
			return;
		}

		$iso2        = sanitize_text_field( (string) $decoded['iso2'] );
		$update_data = array(
			'native_name' => sanitize_text_field( (string) $decoded['native_name'] ),
		);

		if ( isset( $decoded['iso3'] ) ) {
			$update_data['iso3'] = sanitize_text_field( (string) $decoded['iso3'] );
		}
		if ( isset( $decoded['flag'] ) ) {
			$update_data['flag'] = esc_url_raw( (string) $decoded['flag'] );
		}
		if ( ! empty( $decoded['locale'] ) ) {
			$update_data['locales'] = array( sanitize_text_field( (string) $decoded['locale'] ) );
		} elseif ( array_key_exists( 'locale', $decoded ) ) {
			$update_data['locales'] = array();
		}

		$manager = bs_get_language_manager();
		if ( ! $manager->update( $iso2, $update_data ) ) {
			wp_send_json_error( $this->error_payload( __( 'Failed to update language.', 'blazing-sun' ) ) );
			return;
		}

		wp_send_json_success(
			array(
				'message'   => __( 'Language updated.', 'blazing-sun' ),
				'languages' => $manager->get_all(),
				'type'      => 'success',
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
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; JSON decoded below.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '';
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @return array{message:string,type:string}
	 */
	private function error_payload( string $message ): array {
		return array(
			'message' => $message,
			'type'    => 'error',
		);
	}
}
