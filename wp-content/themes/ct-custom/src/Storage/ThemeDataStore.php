<?php
/**
 * Theme data storage in dedicated BS tables.
 *
 * Creates and maintains custom tables with naming:
 *   {wp_prefix_without_trailing_underscore}_bs_{table_name}
 *
 * The goal is to keep theme data in isolated tables so a dedicated
 * cleanup plugin can safely remove all theme traces.
 *
 * @package BS_Custom
 */

namespace BSCustom\Storage;

use BSCustom\Models\BsSchemaManager;
use BSCustom\Models\MediaRef;
use BSCustom\Models\TranslationValue;
use Dbout\WpOrm\Models\Option;
use Dbout\WpOrm\Models\Post;
use Dbout\WpOrm\Models\Meta\PostMeta;

class ThemeDataStore {

    /** @var string Option key that stores installed schema version. */
    const SCHEMA_OPTION = 'bs_theme_storage_schema_version';

    /** @var string Current schema version. */
    const SCHEMA_VERSION = '1.1.0';

    /** @var string Option key for one-time seed marker. */
    const SEEDED_OPTION = 'bs_theme_storage_seeded';

    /** @var string Option key for content block/page one-time seed marker. */
    const CONTENT_SEEDED_OPTION = 'bs_theme_storage_content_seeded';

    /** @var string Option key for incremental content seed cursor (post ID). */
    const CONTENT_SEED_CURSOR_OPTION = 'bs_theme_storage_content_seed_cursor';

    /** @var string Option key for translation files hash marker. */
    const TRANSLATION_HASH_OPTION = 'bs_theme_storage_translations_hash';

    /** @var int Max media items to include in export bundle. */
    const MAX_EXPORT_MEDIA = 500;

    /** @var int Max rows for one-time option seed scan. */
    const MAX_SEED_OPTION_ROWS = 3000;

    /** @var int Max posts to sync in one-time seed. */
    const MAX_SEED_POSTS = 2000;

    /** @var int Batch size for progressive content seed cursor runs. */
    const CONTENT_SEED_BATCH_SIZE = 250;

    /** @var int Max translation key rows to process per language. */
    const MAX_TRANSLATION_ROWS_PER_LANG = 3000;

    /** @var string Option: enable optional contact CPT/meta mirroring. */
    const CONTACT_CPT_MIRROR_OPTION = 'bs_theme_storage_contact_cpt_mirror';

    /** @var string Option: next generated contact form ID. */
    const NEXT_CONTACT_FORM_ID_OPTION = 'bs_theme_storage_contact_form_next_id';

    /** @var string Option: next generated contact message ID. */
    const NEXT_CONTACT_MESSAGE_ID_OPTION = 'bs_theme_storage_contact_message_next_id';

    /** @var string[] All custom table suffixes (without wp prefix). */
    private static $table_keys = array(
        'general_configurations',
        'optimizations',
        'blog_configurations',
        'contact_messages',
        'contact_forms',
        'languages',
        'translations',
        'translation_values',
        'email_configurations',
        'jwt_auth',
        'seo_global_settings',
        'seo_social_defaults',
        'seo_social_icons',
        'seo_contact_point',
        'seo_sitemap',
        'seo_llms_txt',
        'seo_redirects',
        'seo_hreflangs',
        'seo_breadcrumbs',
        'dashboard',
        'widgets',
        'blocks',
        'patterns',
        'customizer',
        'images',
        'media_refs',
    );

    /** @var array<string, string> Option key => table key mapping. */
    private static $option_table_map = array(
        'blogname' => 'general_configurations',
        'blogdescription' => 'general_configurations',
        'site_icon' => 'general_configurations',
        'bs_custom_email_config' => 'email_configurations',
        'bs_custom_email_template' => 'email_configurations',
        'bs_email_enabled' => 'email_configurations',
        'bs_email_template_enabled' => 'email_configurations',
        'bs_custom_jwt_auth' => 'jwt_auth',
        'bs_custom_contact_point' => 'seo_contact_point',
        'bs_custom_contact_pointers' => 'contact_forms',
        'bs_custom_social_networks' => 'seo_social_icons',
        'bs_social_icons_enabled' => 'seo_social_icons',
        'bs_seo_redirects' => 'seo_redirects',
        'bs_seo_hreflang_table' => 'seo_hreflangs',
        'bs_seo_sitemap_enabled' => 'seo_sitemap',
        'bs_seo_sitemap_excluded' => 'seo_sitemap',
        'bs_seo_sitemap_post_types' => 'seo_sitemap',
        'bs_seo_llms_enabled' => 'seo_llms_txt',
        'bs_seo_llms_custom' => 'seo_llms_txt',
        'theme_mods_ct-custom' => 'customizer',
        'sidebars_widgets' => 'widgets',
        'widget_bs_company_info' => 'widgets',
        'widget_bs_contact_point' => 'widgets',
        'widget_bs_social_icons' => 'widgets',
        'widget_bs_menu' => 'widgets',
        'widget_ct_menu' => 'widgets',
    );

    /** @var array<string, string> Option prefix => table key mapping. */
    private static $option_prefix_table_map = array(
        'bs_optimize_' => 'optimizations',
        'bs_image_' => 'optimizations',
        'bs_static_cache_' => 'optimizations',
        'bs_blog_' => 'blog_configurations',
        'bs_dashboard_' => 'dashboard',
        'bs_seo_global_breadcrumb_' => 'seo_breadcrumbs',
        'bs_seo_global_default_' => 'seo_social_defaults',
        'bs_seo_global_' => 'seo_global_settings',
        'bs_seo_social_' => 'seo_social_defaults',
        'widget_' => 'widgets',
        'bs_custom_widgets_cloned_' => 'widgets',
    );

    /** @var array<string, bool> Registered `pre_option_*` filter keys. */
    private static $registered_pre_filters = array();

    /** @var bool Guard to prevent re-entrant pre_option lookups. */
    private static $in_pre_option_filter = false;

    /** @var bool Guard to prevent sync recursion while we update options. */
    private static $in_option_sync = false;

    /** @var array<string, array<string, mixed>> In-request row cache. */
    private static $row_cache = array();

    /**
     * Boot hooks.
     *
     * @return void
     */
    public static function boot(): void {
        add_action( 'after_switch_theme', array( __CLASS__, 'on_after_switch_theme' ) );
        add_action( 'init', array( __CLASS__, 'bootstrap_runtime' ), 5 );
        add_action( 'admin_init', array( __CLASS__, 'sync_translations_from_files' ), 20 );

        add_action( 'added_option', array( __CLASS__, 'on_option_added' ), 10, 2 );
        add_action( 'updated_option', array( __CLASS__, 'on_option_updated' ), 10, 3 );
        add_action( 'deleted_option', array( __CLASS__, 'on_option_deleted' ), 10, 1 );

        add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 3 );
        add_action( 'before_delete_post', array( __CLASS__, 'on_before_delete_post' ), 20, 1 );
        add_action( 'added_post_meta', array( __CLASS__, 'on_post_meta_changed' ), 20, 4 );
        add_action( 'updated_post_meta', array( __CLASS__, 'on_post_meta_changed' ), 20, 4 );
        add_action( 'deleted_post_meta', array( __CLASS__, 'on_post_meta_changed' ), 20, 4 );
    }

    /**
     * Theme-switch hook: install schema + one-time seed.
     *
     * @return void
     */
    public static function on_after_switch_theme(): void {
        self::install_schema();
        self::seed_from_wordpress();
        self::maybe_seed_content_posts();
        self::sync_translations_from_files( true );
        self::sync_registered_patterns();
        self::sync_registered_blocks();
    }

    /**
     * Runtime bootstrap (safe no-op after first run).
     *
     * @return void
     */
    public static function bootstrap_runtime(): void {
        self::maybe_install_schema();
        self::register_pre_option_filters();
        self::seed_from_wordpress();
        if ( is_admin() || wp_doing_cron() ) {
            self::maybe_seed_content_posts();
        }
    }

    /**
     * Install schema if needed.
     *
     * @return void
     */
    public static function maybe_install_schema(): void {
        $installed = get_option( self::SCHEMA_OPTION, '' );

        if ( self::SCHEMA_VERSION === $installed ) {
            return;
        }

        self::install_schema();
    }

    /**
     * Install/upgrade all BS tables via Illuminate Schema Builder.
     *
     * @return void
     */
    public static function install_schema(): void {
        BsSchemaManager::installSchema();

        update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );
        self::rebuild_images_registry_from_media_refs();
    }

    /**
     * Build full DB table name for a BS table key.
     *
     * @param string $table_key Table suffix key (e.g. seo_sitemap).
     * @return string
     */
    public static function table_name( string $table_key ): string {
        if ( ! self::is_valid_table_key( $table_key ) ) {
            return '';
        }

        return BsSchemaManager::tableName( $table_key );
    }

    /**
     * Return full list of BS table names.
     *
     * @return array<string>
     */
    public static function get_all_table_names(): array {
        $tables = array();

        foreach ( self::$table_keys as $table_key ) {
            $table = self::table_name( $table_key );
            if ( '' !== $table ) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * Register pre_option filters so reads can resolve from custom tables.
     *
     * @return void
     */
    public static function register_pre_option_filters(): void {
        $keys = array_keys( self::$option_table_map );

        $dynamic = self::discover_existing_theme_option_keys();
        $keys    = array_merge( $keys, $dynamic );
        $keys    = array_values( array_unique( $keys ) );

        $max  = 4000;
        $seen = 0;

        foreach ( $keys as $option_key ) {
            if ( $seen >= $max ) {
                break;
            }
            $seen++;
            self::register_pre_option_filter( (string) $option_key );
        }
    }

    /**
     * Register a single `pre_option_{option}` filter.
     *
     * @param string $option Option key.
     * @return void
     */
    private static function register_pre_option_filter( string $option ): void {
        if ( '' === $option ) {
            return;
        }

        if ( isset( self::$registered_pre_filters[ $option ] ) ) {
            return;
        }

        if ( ! self::is_theme_option( $option ) ) {
            return;
        }

        add_filter( 'pre_option_' . $option, array( __CLASS__, 'filter_pre_option' ), 10, 3 );
        self::$registered_pre_filters[ $option ] = true;
    }

    /**
     * Resolve option reads from custom tables (table-first, option fallback).
     *
     * @param mixed  $pre     Existing pre_option value.
     * @param string $option  Option name.
     * @param mixed  $default Default value.
     * @return mixed
     */
    public static function filter_pre_option( $pre, string $option, $default ) {
        if ( false !== $pre ) {
            return $pre;
        }

        if ( self::$in_pre_option_filter ) {
            return $pre;
        }

        $table_key = self::resolve_table_for_option( $option );
        if ( null === $table_key ) {
            return $pre;
        }

        self::$in_pre_option_filter = true;
        $found       = false;
        $found_value = self::get_option_value_from_table( $table_key, $option, $default, $found );
        self::$in_pre_option_filter = false;

        if ( $found ) {
            return $found_value;
        }

        return $pre;
    }

    /**
     * Hook: added_option.
     *
     * @param string $option Option key.
     * @param mixed  $value  New value.
     * @return void
     */
    public static function on_option_added( string $option, $value ): void {
        self::sync_option_to_table( $option, $value );
    }

    /**
     * Hook: updated_option.
     *
     * @param string $option    Option key.
     * @param mixed  $old_value Old value.
     * @param mixed  $value     New value.
     * @return void
     */
    public static function on_option_updated( string $option, $old_value, $value ): void {
        self::sync_option_to_table( $option, $value );
    }

    /**
     * Hook: deleted_option.
     *
     * @param string $option Option key.
     * @return void
     */
    public static function on_option_deleted( string $option ): void {
        self::delete_option_from_table( $option );
    }

    /**
     * Persist a theme option into its mapped BS table.
     *
     * @param string $option Option key.
     * @param mixed  $value  Value to persist.
     * @return void
     */
    public static function sync_option_to_table( string $option, $value ): void {
        if ( self::$in_option_sync ) {
            return;
        }

        $table_key = self::resolve_table_for_option( $option );

        if ( null === $table_key ) {
            return;
        }

        self::register_pre_option_filter( $option );

        $payload        = maybe_serialize( $value );
        $attachment_ids = self::extract_attachment_ids( $value );

        self::upsert_row( $table_key, $option, '', $payload, $attachment_ids );
    }

    /**
     * Delete mapped table row for an option.
     *
     * @param string $option Option key.
     * @return void
     */
    public static function delete_option_from_table( string $option ): void {
        $table_key = self::resolve_table_for_option( $option );
        if ( null === $table_key ) {
            return;
        }

        self::delete_row( $table_key, $option, '' );
    }

    /**
     * Hook: save_post for theme-related post types.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @param bool     $update  Whether this is update.
     * @return void
     */
    public static function on_save_post( int $post_id, \WP_Post $post, bool $update ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }

        if ( ! self::is_syncable_post_type( $post->post_type ) ) {
            return;
        }

        self::sync_post_payload( $post_id, $post );
    }

    /**
     * Hook: before_delete_post cleanup.
     *
     * @param int $post_id Post ID.
     * @return void
     */
    public static function on_before_delete_post( int $post_id ): void {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }

        if ( 'attachment' === $post->post_type ) {
            self::purge_attachment_references( $post_id );
            return;
        }

        if ( 'bs_contact_form' === $post->post_type ) {
            self::delete_row( 'contact_forms', (string) $post_id, '' );
            return;
        }

        if ( 'bs_contact_message' === $post->post_type ) {
            self::delete_row( 'contact_messages', (string) $post_id, '' );
            return;
        }

        if ( self::is_block_content_post_type( $post->post_type ) ) {
            $record_key = self::post_record_key( $post_id );

            self::delete_row( 'blocks', $record_key, '' );
            self::delete_row( 'blocks', (string) $post_id, '' );

            if ( 'wp_block' === $post->post_type ) {
                self::delete_row( 'patterns', $record_key, '' );
                self::delete_row( 'patterns', (string) $post_id, '' );
            }
        }
    }

    /**
     * Hook: post meta changed on contact forms/messages.
     *
     * @param int    $meta_id    Meta row id.
     * @param int    $post_id    Post ID.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value Meta value.
     * @return void
     */
    public static function on_post_meta_changed( $meta_id, int $post_id, string $meta_key, $meta_value ): void {
        if ( $post_id <= 0 ) {
            return;
        }

        if ( '_thumbnail_id' === $meta_key ) {
            $post = get_post( $post_id );
            if ( $post instanceof \WP_Post && self::is_block_content_post_type( $post->post_type ) ) {
                self::sync_post_payload( $post_id, $post );
            }
            return;
        }

        $is_contact_meta = ( '_bs_contact_form_config' === $meta_key ) || ( 0 === strpos( $meta_key, '_ct_msg_' ) );

        if ( ! $is_contact_meta ) {
            return;
        }

        $post = get_post( $post_id );
        if ( ! $post instanceof \WP_Post ) {
            return;
        }

        if ( ! in_array( $post->post_type, array( 'bs_contact_form', 'bs_contact_message' ), true ) ) {
            return;
        }

        self::sync_post_payload( $post_id, $post );
    }

    /**
     * One-time seed: mirror existing WordPress options/posts/files into BS tables.
     *
     * @return void
     */
    public static function seed_from_wordpress(): void {
        if ( '1' === get_option( self::SEEDED_OPTION, '0' ) ) {
            return;
        }

        $rows = Option::query()
            ->where( function ( $q ) {
                $q->where( Option::NAME, 'theme_mods_ct-custom' )
                  ->orWhere( Option::NAME, 'sidebars_widgets' )
                  ->orWhereIn( Option::NAME, [ 'blogname', 'blogdescription', 'site_icon' ] )
                  ->orWhere( Option::NAME, 'like', 'bs\_%' )
                  ->orWhere( Option::NAME, 'like', 'widget\_%' );
            } )
            ->limit( self::MAX_SEED_OPTION_ROWS )
            ->get( [ Option::NAME, Option::VALUE ] );

        foreach ( $rows as $row ) {
            $option = (string) $row->getOptionName();
            if ( '' === $option ) {
                continue;
            }
            $value = maybe_unserialize( $row->getOptionValue() );
            self::sync_option_to_table( $option, $value );
        }

        self::seed_posts();
        self::sync_translations_from_files( true );
        self::sync_registered_patterns();
        self::sync_registered_blocks();
        self::rebuild_images_registry_from_media_refs();

        update_option( self::SEEDED_OPTION, '1', false );
    }

    /**
     * Seed synced post types from existing WP posts.
     *
     * @return void
     */
    private static function seed_posts(): void {
        $post_types = self::get_syncable_post_types();
        if ( empty( $post_types ) ) {
            return;
        }

        $posts = get_posts( array(
            'post_type'      => $post_types,
            'post_status'    => array( 'publish', 'draft', 'private', 'inherit' ),
            'posts_per_page' => self::MAX_SEED_POSTS,
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ) );

        if ( ! is_array( $posts ) ) {
            return;
        }

        foreach ( $posts as $post ) {
            if ( $post instanceof \WP_Post ) {
                self::sync_post_payload( (int) $post->ID, $post );
            }
        }
    }

    /**
     * One-time backfill for block editor content rows (pages/posts/templates).
     *
     * This runs even when the legacy seed marker is already set, so upgrades
     * can populate `blocks`/`images` rows for existing sites.
     *
     * @return void
     */
    private static function maybe_seed_content_posts(): void {
        if ( '1' === get_option( self::CONTENT_SEEDED_OPTION, '0' ) ) {
            return;
        }

        $post_types = array();
        foreach ( self::get_syncable_post_types() as $post_type ) {
            if ( self::is_block_content_post_type( $post_type ) ) {
                $post_types[] = $post_type;
            }
        }

        if ( empty( $post_types ) ) {
            update_option( self::CONTENT_SEEDED_OPTION, '1', false );
            delete_option( self::CONTENT_SEED_CURSOR_OPTION );
            return;
        }

        $cursor = absint( get_option( self::CONTENT_SEED_CURSOR_OPTION, 0 ) );
        $limit  = (int) apply_filters( 'bs_theme_storage_content_seed_batch_size', self::CONTENT_SEED_BATCH_SIZE );
        $limit  = max( 20, min( 1000, $limit ) );

        $post_ids = self::fetch_content_seed_post_ids( array_values( array_unique( $post_types ) ), $cursor, $limit );
        if ( empty( $post_ids ) ) {
            self::rebuild_images_registry_from_media_refs();
            update_option( self::CONTENT_SEEDED_OPTION, '1', false );
            delete_option( self::CONTENT_SEED_CURSOR_OPTION );
            return;
        }

        $last_id = $cursor;

        foreach ( $post_ids as $post_id ) {
            $last_id = max( $last_id, $post_id );
            $post    = get_post( $post_id );
            if ( $post instanceof \WP_Post ) {
                self::sync_post_payload( $post_id, $post );
            }
        }

        update_option( self::CONTENT_SEED_CURSOR_OPTION, (string) $last_id, false );

        if ( count( $post_ids ) < $limit ) {
            self::rebuild_images_registry_from_media_refs();
            update_option( self::CONTENT_SEEDED_OPTION, '1', false );
            delete_option( self::CONTENT_SEED_CURSOR_OPTION );
        }
    }

    /**
     * Fetch one batch of content post IDs for progressive seed sync.
     *
     * @param array<int,string> $post_types Post types to include.
     * @param int               $cursor     Only IDs greater than cursor.
     * @param int               $limit      Max IDs to return.
     * @return array<int>
     */
    private static function fetch_content_seed_post_ids( array $post_types, int $cursor, int $limit ): array {
        $normalized_types = array();
        foreach ( $post_types as $post_type ) {
            if ( is_string( $post_type ) ) {
                $post_type = sanitize_key( $post_type );
                if ( '' !== $post_type ) {
                    $normalized_types[] = $post_type;
                }
            }
        }

        if ( empty( $normalized_types ) ) {
            return array();
        }

        $statuses = array( 'publish', 'draft', 'private', 'inherit' );

        $rows = Post::query()
            ->whereIn( Post::TYPE, $normalized_types )
            ->whereIn( Post::STATUS, $statuses )
            ->where( Post::POST_ID, '>', $cursor )
            ->orderBy( Post::POST_ID, 'asc' )
            ->limit( $limit )
            ->pluck( Post::POST_ID )
            ->all();

        $ids = array();
        foreach ( $rows as $id ) {
            $post_id = absint( $id );
            if ( $post_id > 0 ) {
                $ids[] = $post_id;
            }
        }

        return $ids;
    }

    /**
     * Sync one post payload into the appropriate BS table.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return void
     */
    private static function sync_post_payload( int $post_id, \WP_Post $post ): void {
        if ( 'bs_contact_form' === $post->post_type ) {
            $config_raw = get_post_meta( $post_id, '_bs_contact_form_config', true );
            $config     = is_string( $config_raw ) ? json_decode( $config_raw, true ) : array();
            if ( ! is_array( $config ) ) {
                $config = array();
            }

            $payload = array(
                'id'      => $post_id,
                'title'   => $post->post_title,
                'status'  => $post->post_status,
                'config'  => $config,
                'date'    => $post->post_date_gmt,
                'updated' => $post->post_modified_gmt,
            );

            self::upsert_row(
                'contact_forms',
                (string) $post_id,
                '',
                maybe_serialize( $payload ),
                self::extract_attachment_ids( $payload )
            );
            return;
        }

        if ( 'bs_contact_message' === $post->post_type ) {
            $meta        = get_post_meta( $post_id );
            $payload     = array(
                'id'      => $post_id,
                'title'   => $post->post_title,
                'status'  => $post->post_status,
                'date'    => $post->post_date_gmt,
                'updated' => $post->post_modified_gmt,
                'meta'    => self::normalize_contact_message_meta( $meta ),
            );
            $attachments = self::extract_attachment_ids( $payload );

            self::upsert_row(
                'contact_messages',
                (string) $post_id,
                '',
                maybe_serialize( $payload ),
                $attachments
            );
            return;
        }

        if ( ! self::is_block_content_post_type( $post->post_type ) ) {
            return;
        }

        $featured_image_id = absint( get_post_thumbnail_id( $post_id ) );
        $record_key        = self::post_record_key( $post_id );

        $payload = array(
            'id'                => $post_id,
            'post_type'         => $post->post_type,
            'slug'              => $post->post_name,
            'title'             => $post->post_title,
            'status'            => $post->post_status,
            'excerpt'           => $post->post_excerpt,
            'content'           => $post->post_content,
            'featured_image_id' => $featured_image_id,
            'date'              => $post->post_date_gmt,
            'updated'           => $post->post_modified_gmt,
        );

        $attachments = self::extract_attachment_ids( $payload );
        if ( $featured_image_id > 0 ) {
            $attachments[] = $featured_image_id;
        }

        self::upsert_row( 'blocks', $record_key, '', maybe_serialize( $payload ), $attachments );

        if ( 'wp_block' === $post->post_type ) {
            self::delete_row( 'blocks', (string) $post_id, '' );

            $pattern_terms = wp_get_post_terms( $post_id, 'wp_pattern_category', array( 'fields' => 'ids' ) );
            if ( is_array( $pattern_terms ) && ! empty( $pattern_terms ) ) {
                self::upsert_row( 'patterns', $record_key, '', maybe_serialize( $payload ), $attachments );
                self::delete_row( 'patterns', (string) $post_id, '' );
            } else {
                self::delete_row( 'patterns', $record_key, '' );
                self::delete_row( 'patterns', (string) $post_id, '' );
            }
        }
    }

    /**
     * Build logical record key for synced content posts.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private static function post_record_key( int $post_id ): string {
        return 'post:' . (string) absint( $post_id );
    }

    /**
     * Return list of post types that should be mirrored into BS tables.
     *
     * @return array<int, string>
     */
    private static function get_syncable_post_types(): array {
        $post_types = array(
            'post',
            'page',
            'wp_block',
            'wp_template',
            'wp_template_part',
            'wp_navigation',
            'bs_contact_form',
            'bs_contact_message',
        );

        $post_types = apply_filters( 'bs_theme_storage_sync_post_types', $post_types );
        if ( ! is_array( $post_types ) ) {
            return array();
        }

        $normalized = array();
        foreach ( $post_types as $post_type ) {
            if ( ! is_string( $post_type ) ) {
                continue;
            }
            $post_type = sanitize_key( $post_type );
            if ( '' !== $post_type ) {
                $normalized[ $post_type ] = $post_type;
            }
        }

        return array_values( $normalized );
    }

    /**
     * Check whether one post type should be synced.
     *
     * @param string $post_type Post type.
     * @return bool
     */
    private static function is_syncable_post_type( string $post_type ): bool {
        return in_array( $post_type, self::get_syncable_post_types(), true );
    }

    /**
     * Post types stored in `blocks` table and scanned for image references.
     *
     * @param string $post_type Post type.
     * @return bool
     */
    private static function is_block_content_post_type( string $post_type ): bool {
        return in_array(
            $post_type,
            array( 'post', 'page', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ),
            true
        );
    }

    /**
     * Normalize contact message meta shape.
     *
     * @param array<string, mixed> $meta Raw get_post_meta array.
     * @return array<string, mixed>
     */
    private static function normalize_contact_message_meta( array $meta ): array {
        $normalized = array();
        $max_meta   = 200;
        $count      = 0;

        foreach ( $meta as $key => $values ) {
            if ( $count >= $max_meta ) {
                break;
            }
            $count++;

            if ( 0 !== strpos( (string) $key, '_ct_msg_' ) ) {
                continue;
            }

            $value = is_array( $values ) && isset( $values[0] ) ? $values[0] : '';

            if ( is_string( $value ) ) {
                $decoded = json_decode( $value, true );
                if ( is_array( $decoded ) ) {
                    $normalized[ $key ] = $decoded;
                } else {
                    $normalized[ $key ] = $value;
                }
            } else {
                $normalized[ $key ] = $value;
            }
        }

        return $normalized;
    }

    /**
     * Sync registered patterns list into patterns table.
     *
     * @return void
     */
    public static function sync_registered_patterns(): void {
        if ( ! class_exists( '\WP_Block_Patterns_Registry' ) ) {
            return;
        }

        $registry = \WP_Block_Patterns_Registry::get_instance();
        if ( ! method_exists( $registry, 'get_all_registered' ) ) {
            return;
        }

        $patterns = $registry->get_all_registered();
        if ( ! is_array( $patterns ) ) {
            return;
        }

        $max   = 1000;
        $count = 0;

        foreach ( $patterns as $slug => $pattern ) {
            if ( $count >= $max ) {
                break;
            }
            $count++;

            $payload = array(
                'slug'         => (string) $slug,
                'title'        => isset( $pattern['title'] ) ? (string) $pattern['title'] : '',
                'description'  => isset( $pattern['description'] ) ? (string) $pattern['description'] : '',
                'categories'   => isset( $pattern['categories'] ) && is_array( $pattern['categories'] ) ? $pattern['categories'] : array(),
                'keywords'     => isset( $pattern['keywords'] ) && is_array( $pattern['keywords'] ) ? $pattern['keywords'] : array(),
                'blockTypes'   => isset( $pattern['blockTypes'] ) && is_array( $pattern['blockTypes'] ) ? $pattern['blockTypes'] : array(),
                'postTypes'    => isset( $pattern['postTypes'] ) && is_array( $pattern['postTypes'] ) ? $pattern['postTypes'] : array(),
                'inserter'     => isset( $pattern['inserter'] ) ? (bool) $pattern['inserter'] : true,
                'source'       => isset( $pattern['source'] ) ? (string) $pattern['source'] : '',
                'content'      => isset( $pattern['content'] ) ? (string) $pattern['content'] : '',
                'viewportWidth'=> isset( $pattern['viewportWidth'] ) ? (int) $pattern['viewportWidth'] : 0,
            );

            self::upsert_row(
                'patterns',
                'registry:' . (string) $slug,
                '',
                maybe_serialize( $payload ),
                self::extract_attachment_ids( $payload )
            );
        }
    }

    /**
     * Sync registered block types snapshot into blocks table.
     *
     * @return void
     */
    public static function sync_registered_blocks(): void {
        if ( ! class_exists( '\WP_Block_Type_Registry' ) ) {
            return;
        }

        $registry = \WP_Block_Type_Registry::get_instance();
        if ( ! method_exists( $registry, 'get_all_registered' ) ) {
            return;
        }

        $blocks = $registry->get_all_registered();
        if ( ! is_array( $blocks ) ) {
            return;
        }

        $max   = 2000;
        $count = 0;

        foreach ( $blocks as $name => $block_type ) {
            if ( $count >= $max ) {
                break;
            }
            $count++;

            $payload = array(
                'name'         => (string) $name,
                'title'        => property_exists( $block_type, 'title' ) ? (string) $block_type->title : '',
                'description'  => property_exists( $block_type, 'description' ) ? (string) $block_type->description : '',
                'category'     => property_exists( $block_type, 'category' ) ? (string) $block_type->category : '',
                'icon'         => property_exists( $block_type, 'icon' ) ? $block_type->icon : '',
                'keywords'     => property_exists( $block_type, 'keywords' ) && is_array( $block_type->keywords ) ? $block_type->keywords : array(),
                'supports'     => property_exists( $block_type, 'supports' ) && is_array( $block_type->supports ) ? $block_type->supports : array(),
                'attributes'   => property_exists( $block_type, 'attributes' ) && is_array( $block_type->attributes ) ? $block_type->attributes : array(),
                'api_version'  => property_exists( $block_type, 'api_version' ) ? (int) $block_type->api_version : 0,
                'textdomain'   => property_exists( $block_type, 'textdomain' ) ? (string) $block_type->textdomain : '',
            );

            self::upsert_row(
                'blocks',
                'registry:' . (string) $name,
                '',
                maybe_serialize( $payload ),
                self::extract_attachment_ids( $payload )
            );
        }
    }

    /**
     * Sync translation files from theme `/translations` into BS tables.
     *
     * @param bool $force Force sync even when files hash has not changed.
     * @return void
     */
    public static function sync_translations_from_files( bool $force = false ): void {
        $trans_dir = get_template_directory() . '/translations';

        if ( ! is_dir( $trans_dir ) ) {
            return;
        }

        $hash = self::build_translation_files_hash( $trans_dir );

        if ( ! $force ) {
            $stored_hash = get_option( self::TRANSLATION_HASH_OPTION, '' );
            if ( is_string( $stored_hash ) && '' !== $stored_hash && $stored_hash === $hash ) {
                return;
            }
        }

        $languages_file = $trans_dir . '/languages.json';
        $languages      = array();

        if ( is_readable( $languages_file ) ) {
            $raw = file_get_contents( $languages_file );
            $decoded = is_string( $raw ) ? json_decode( $raw, true ) : array();
            if ( is_array( $decoded ) ) {
                $languages = $decoded;
            }
        }

        self::truncate_table( 'languages' );
        self::truncate_table( 'translations' );
        self::truncate_table( 'translation_values' );

        if ( ! empty( $languages ) ) {
            self::upsert_row( 'languages', 'languages', '', maybe_serialize( $languages ), array() );
        }

        $files = glob( $trans_dir . '/*.json' );
        if ( ! is_array( $files ) ) {
            $files = array();
        }

        sort( $files );

        $max_files = 200;
        $count     = 0;

        foreach ( $files as $file ) {
            if ( $count >= $max_files ) {
                break;
            }
            $count++;

            $base = basename( $file );
            if ( 'languages.json' === $base ) {
                continue;
            }

            if ( ! is_readable( $file ) ) {
                continue;
            }

            $json = file_get_contents( $file );
            if ( ! is_string( $json ) || '' === $json ) {
                continue;
            }

            $data = json_decode( $json, true );
            if ( ! is_array( $data ) ) {
                continue;
            }

            $lang_code = preg_replace( '/\.json$/', '', $base );
            $lang_code = is_string( $lang_code ) ? strtolower( $lang_code ) : '';
            if ( '' === $lang_code ) {
                continue;
            }

            self::upsert_row( 'translations', $lang_code, '', maybe_serialize( $data ), array() );

            $row_count = 0;
            foreach ( $data as $key => $value ) {
                if ( $row_count >= self::MAX_TRANSLATION_ROWS_PER_LANG ) {
                    break;
                }
                $row_count++;

                self::upsert_row(
                    'translation_values',
                    (string) $key,
                    $lang_code,
                    maybe_serialize( $value ),
                    array()
                );
            }
        }

        update_option( self::TRANSLATION_HASH_OPTION, $hash, false );
    }

    /**
     * Read languages payload from the custom table.
     *
     * @return array
     */
    public static function get_languages_payload(): array {
        $default = array();
        $found   = false;
        $value   = self::get_option_value_from_table( 'languages', 'languages', $default, $found );

        if ( ! $found || ! is_array( $value ) ) {
            return array();
        }

        return $value;
    }

    /**
     * Read translation map for a language/locale from table.
     *
     * @param string $lang_code Language or locale key (e.g. en, en_us).
     * @return array
     */
    public static function get_translation_payload( string $lang_code ): array {
        $lang_code = strtolower( sanitize_key( $lang_code ) );
        if ( '' === $lang_code ) {
            return array();
        }

        $found = false;
        $value = self::get_option_value_from_table( 'translations', $lang_code, array(), $found );
        if ( ! $found || ! is_array( $value ) ) {
            return array();
        }

        return $value;
    }

    /**
     * Save languages payload directly into BS tables.
     *
     * @param array $languages Languages data.
     * @return bool
     */
    public static function save_languages_payload( array $languages ): bool {
        return self::upsert_row( 'languages', 'languages', '', maybe_serialize( $languages ), array() );
    }

    /**
     * Save one language translation map directly into BS tables.
     *
     * @param string $lang_code Language key (e.g. en, sr).
     * @param array  $translations Translation key=>value map.
     * @return bool
     */
    public static function save_translation_payload( string $lang_code, array $translations ): bool {
        $lang_code = strtolower( sanitize_key( $lang_code ) );
        if ( '' === $lang_code ) {
            return false;
        }

        $saved = self::upsert_row( 'translations', $lang_code, '', maybe_serialize( $translations ), array() );
        if ( ! $saved ) {
            return false;
        }

        self::replace_translation_values_for_language( $lang_code, $translations );

        return true;
    }

    /**
     * Delete one language translation map from BS tables.
     *
     * @param string $lang_code Language key (e.g. en, sr).
     * @return bool
     */
    public static function delete_translation_payload( string $lang_code ): bool {
        $lang_code = strtolower( sanitize_key( $lang_code ) );
        if ( '' === $lang_code ) {
            return false;
        }

        $deleted = self::delete_row( 'translations', $lang_code, '' );
        self::delete_translation_values_for_language( $lang_code );

        return $deleted;
    }

    /**
     * Replace all translation_values rows for one language.
     *
     * @param string $lang_code Language key.
     * @param array  $translations Translation map.
     * @return void
     */
    private static function replace_translation_values_for_language( string $lang_code, array $translations ): void {
        self::delete_translation_values_for_language( $lang_code );

        $row_count = 0;
        foreach ( $translations as $key => $value ) {
            if ( $row_count >= self::MAX_TRANSLATION_ROWS_PER_LANG ) {
                break;
            }
            $row_count++;

            self::upsert_row(
                'translation_values',
                (string) $key,
                $lang_code,
                maybe_serialize( $value ),
                array()
            );
        }
    }

    /**
     * Delete translation_values rows for one language.
     *
     * @param string $lang_code Language key.
     * @return void
     */
    private static function delete_translation_values_for_language( string $lang_code ): void {
        TranslationValue::query()
            ->where( TranslationValue::COL_LANGUAGE_CODE, $lang_code )
            ->delete();

        unset( self::$row_cache['translation_values'] );
    }

    /**
     * Get a contact form payload from the custom table.
     *
     * @param int $form_id Contact form post ID.
     * @return array
     */
    public static function get_contact_form( int $form_id ): array {
        if ( $form_id <= 0 ) {
            return array();
        }

        $row = self::get_row( 'contact_forms', (string) $form_id, '' );
        if ( null === $row || ! isset( $row['payload'] ) ) {
            return array();
        }

        $payload = maybe_unserialize( (string) $row['payload'] );
        if ( ! is_array( $payload ) ) {
            return array();
        }

        $config = isset( $payload['config'] ) && is_array( $payload['config'] ) ? $payload['config'] : array();

        return array(
            'id'       => isset( $payload['id'] ) ? (int) $payload['id'] : $form_id,
            'title'    => isset( $payload['title'] ) ? (string) $payload['title'] : '',
            'status'   => isset( $payload['status'] ) ? (string) $payload['status'] : 'publish',
            'date'     => isset( $payload['date'] ) ? (string) $payload['date'] : '',
            'updated'  => isset( $payload['updated'] ) ? (string) $payload['updated'] : '',
            'settings' => isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array(),
            'fields'   => isset( $config['fields'] ) && is_array( $config['fields'] ) ? $config['fields'] : array(),
            'config'   => $config,
        );
    }

    /**
     * List contact forms from custom table.
     *
     * @param int $limit Max forms.
     * @return array<int, array{id:int,title:string}>
     */
    public static function get_contact_forms( int $limit = 50 ): array {
        $limit = max( 1, min( 500, $limit ) );
        $rows  = self::get_all_rows( 'contact_forms' );
        $forms = array();

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['payload'] ) ) {
                continue;
            }

            $payload = maybe_unserialize( (string) $row['payload'] );
            if ( ! is_array( $payload ) ) {
                continue;
            }

            $id    = isset( $payload['id'] ) ? (int) $payload['id'] : 0;
            $title = isset( $payload['title'] ) ? (string) $payload['title'] : '';

            if ( $id <= 0 ) {
                continue;
            }

            $forms[] = array(
                'id'    => $id,
                'title' => $title,
            );
        }

        usort(
            $forms,
            static function ( array $a, array $b ): int {
                return $b['id'] <=> $a['id'];
            }
        );

        if ( count( $forms ) > $limit ) {
            $forms = array_slice( $forms, 0, $limit );
        }

        return $forms;
    }

    /**
     * Get newest contact form ID from custom table.
     *
     * @return int
     */
    public static function get_first_contact_form_id(): int {
        $forms = self::get_contact_forms( 1 );
        if ( empty( $forms ) ) {
            return 0;
        }

        return isset( $forms[0]['id'] ) ? (int) $forms[0]['id'] : 0;
    }

    /**
     * Check if contact CPT mirroring is enabled.
     *
     * When enabled, theme keeps writing contact form/message data to CPT/meta
     * in addition to custom tables. Default is disabled.
     *
     * @return bool
     */
    public static function is_contact_cpt_mirror_enabled(): bool {
        $raw = get_option( self::CONTACT_CPT_MIRROR_OPTION, '0' );

        if ( is_bool( $raw ) ) {
            return $raw;
        }

        $value = strtolower( (string) $raw );

        return in_array( $value, array( '1', 'on', 'true', 'yes' ), true );
    }

    /**
     * Save contact form directly into custom tables.
     *
     * @param int    $form_id Existing form ID or 0 for new.
     * @param string $title Form title.
     * @param array  $config Form config (settings + fields).
     * @param string $status Form status.
     * @return int Saved form ID or 0 on failure.
     */
    public static function save_contact_form( int $form_id, string $title, array $config, string $status = 'publish' ): int {
        $form_id = absint( $form_id );
        $status  = ( '' !== $status ) ? sanitize_key( $status ) : 'publish';
        $title   = sanitize_text_field( $title );

        $now      = current_time( 'mysql', true );
        $existing = ( $form_id > 0 ) ? self::get_contact_form( $form_id ) : array();

        if ( $form_id <= 0 ) {
            if ( self::is_contact_cpt_mirror_enabled() ) {
                $inserted = wp_insert_post( array(
                    'post_type'   => 'bs_contact_form',
                    'post_status' => $status,
                    'post_title'  => $title,
                ), true );

                if ( ! is_wp_error( $inserted ) && $inserted > 0 ) {
                    $form_id = (int) $inserted;
                }
            }

            if ( $form_id <= 0 ) {
                $form_id = self::allocate_numeric_record_id(
                    'contact_forms',
                    self::NEXT_CONTACT_FORM_ID_OPTION,
                    'bs_contact_form'
                );
            }
        }

        if ( $form_id <= 0 ) {
            return 0;
        }

        $created = ( isset( $existing['date'] ) && '' !== (string) $existing['date'] )
            ? (string) $existing['date']
            : $now;

        $payload = array(
            'id'      => $form_id,
            'title'   => $title,
            'status'  => $status,
            'date'    => $created,
            'updated' => $now,
            'config'  => $config,
        );

        $saved = self::upsert_row(
            'contact_forms',
            (string) $form_id,
            '',
            maybe_serialize( $payload ),
            self::extract_attachment_ids( $payload )
        );

        if ( ! $saved ) {
            return 0;
        }

        if ( self::is_contact_cpt_mirror_enabled() ) {
            self::mirror_contact_form_to_post( $form_id, $title, $status, $config );
        }

        return $form_id;
    }

    /**
     * Create contact message directly into custom tables.
     *
     * @param array $message Message payload with keys: title, status, meta.
     * @return int Saved message ID or 0 on failure.
     */
    public static function create_contact_message( array $message ): int {
        $title  = isset( $message['title'] ) ? sanitize_text_field( (string) $message['title'] ) : '';
        $status = isset( $message['status'] ) ? sanitize_key( (string) $message['status'] ) : 'publish';
        $meta   = isset( $message['meta'] ) && is_array( $message['meta'] ) ? $message['meta'] : array();

        $message_id = 0;

        if ( self::is_contact_cpt_mirror_enabled() ) {
            $inserted = wp_insert_post( array(
                'post_type'   => 'bs_contact_message',
                'post_status' => $status,
                'post_title'  => $title,
            ), true );

            if ( ! is_wp_error( $inserted ) && $inserted > 0 ) {
                $message_id = (int) $inserted;
            }
        }

        if ( $message_id <= 0 ) {
            $message_id = self::allocate_numeric_record_id(
                'contact_messages',
                self::NEXT_CONTACT_MESSAGE_ID_OPTION,
                'bs_contact_message'
            );
        }

        if ( $message_id <= 0 ) {
            return 0;
        }

        $now = current_time( 'mysql', true );

        $payload = array(
            'id'      => $message_id,
            'title'   => $title,
            'status'  => $status,
            'date'    => $now,
            'updated' => $now,
            'meta'    => $meta,
        );

        $saved = self::upsert_row(
            'contact_messages',
            (string) $message_id,
            '',
            maybe_serialize( $payload ),
            self::extract_attachment_ids( $payload )
        );

        if ( ! $saved ) {
            return 0;
        }

        if ( self::is_contact_cpt_mirror_enabled() ) {
            self::mirror_contact_message_to_post( $message_id, $title, $status, $meta );
        }

        return $message_id;
    }

    /**
     * Get one contact message from custom table.
     *
     * @param int $message_id Message ID.
     * @return array
     */
    public static function get_contact_message( int $message_id ): array {
        if ( $message_id <= 0 ) {
            return array();
        }

        $row = self::get_row( 'contact_messages', (string) $message_id, '' );
        if ( null === $row || ! isset( $row['payload'] ) ) {
            return array();
        }

        $payload = maybe_unserialize( (string) $row['payload'] );
        if ( ! is_array( $payload ) ) {
            return array();
        }

        return self::normalize_contact_message_payload( $payload );
    }

    /**
     * Query admin contact messages from custom table.
     *
     * @param int    $page    Page number.
     * @param int    $per_page Per-page count.
     * @param int    $form_id Optional form ID filter.
     * @param string $status  all|read|unread.
     * @return array
     */
    public static function get_contact_messages( int $page = 1, int $per_page = 20, int $form_id = 0, string $status = 'all' ): array {
        $page     = max( 1, $page );
        $per_page = max( 1, min( 100, $per_page ) );
        $status   = in_array( $status, array( 'all', 'read', 'unread' ), true ) ? $status : 'all';

        $rows     = self::get_all_rows( 'contact_messages' );
        $all_msgs = array();

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['payload'] ) ) {
                continue;
            }

            $payload = maybe_unserialize( (string) $row['payload'] );
            if ( ! is_array( $payload ) ) {
                continue;
            }

            $msg = self::normalize_contact_message_payload( $payload );
            if ( empty( $msg ) ) {
                continue;
            }

            $all_msgs[] = $msg;
        }

        $unread_count = 0;
        foreach ( $all_msgs as $msg ) {
            if ( ! empty( $msg['is_read'] ) ) {
                continue;
            }
            $unread_count++;
        }

        $filtered = array();
        foreach ( $all_msgs as $msg ) {
            if ( $form_id > 0 && (int) $msg['form_id'] !== $form_id ) {
                continue;
            }

            if ( 'read' === $status && empty( $msg['is_read'] ) ) {
                continue;
            }

            if ( 'unread' === $status && ! empty( $msg['is_read'] ) ) {
                continue;
            }

            $filtered[] = $msg;
        }

        usort(
            $filtered,
            static function ( array $a, array $b ): int {
                $at = strtotime( (string) $a['date'] );
                $bt = strtotime( (string) $b['date'] );
                if ( $at === $bt ) {
                    return (int) $b['id'] <=> (int) $a['id'];
                }
                return $bt <=> $at;
            }
        );

        $total      = count( $filtered );
        $total_pages = ( $total > 0 ) ? (int) ceil( $total / $per_page ) : 0;
        $offset     = ( $page - 1 ) * $per_page;
        $messages   = array_slice( $filtered, $offset, $per_page );

        return array(
            'messages'     => array_values( $messages ),
            'total'        => $total,
            'total_pages'  => $total_pages,
            'current_page' => $page,
            'unread_count' => $unread_count,
        );
    }

    /**
     * Query authenticated user's contact messages from custom table.
     *
     * @param int $user_id User ID.
     * @param int $page Page number.
     * @param int $per_page Per-page count.
     * @return array
     */
    public static function get_user_contact_messages( int $user_id, int $page = 1, int $per_page = 20 ): array {
        $user_id  = absint( $user_id );
        $page     = max( 1, $page );
        $per_page = max( 1, min( 100, $per_page ) );

        if ( $user_id <= 0 ) {
            return array(
                'messages'     => array(),
                'total'        => 0,
                'total_pages'  => 0,
                'current_page' => $page,
            );
        }

        $rows     = self::get_all_rows( 'contact_messages' );
        $messages = array();

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['payload'] ) ) {
                continue;
            }

            $payload = maybe_unserialize( (string) $row['payload'] );
            if ( ! is_array( $payload ) ) {
                continue;
            }

            $msg = self::normalize_contact_message_payload( $payload );
            if ( empty( $msg ) ) {
                continue;
            }

            if ( $user_id !== (int) $msg['user_id'] ) {
                continue;
            }

            $messages[] = $msg;
        }

        usort(
            $messages,
            static function ( array $a, array $b ): int {
                $at = strtotime( (string) $a['date'] );
                $bt = strtotime( (string) $b['date'] );
                if ( $at === $bt ) {
                    return (int) $b['id'] <=> (int) $a['id'];
                }
                return $bt <=> $at;
            }
        );

        $total       = count( $messages );
        $total_pages = ( $total > 0 ) ? (int) ceil( $total / $per_page ) : 0;
        $offset      = ( $page - 1 ) * $per_page;
        $subset      = array_slice( $messages, $offset, $per_page );

        return array(
            'messages'     => array_values( $subset ),
            'total'        => $total,
            'total_pages'  => $total_pages,
            'current_page' => $page,
        );
    }

    /**
     * Set message read/unread flag.
     *
     * @param int  $message_id Message ID.
     * @param bool $is_read Read state.
     * @return bool
     */
    public static function set_contact_message_read( int $message_id, bool $is_read ): bool {
        $row = self::get_row( 'contact_messages', (string) $message_id, '' );
        if ( null === $row || ! isset( $row['payload'] ) ) {
            return false;
        }

        $payload = maybe_unserialize( (string) $row['payload'] );
        if ( ! is_array( $payload ) ) {
            return false;
        }

        if ( ! isset( $payload['meta'] ) || ! is_array( $payload['meta'] ) ) {
            $payload['meta'] = array();
        }

        $payload['meta']['_ct_msg_is_read'] = $is_read ? '1' : '0';
        $payload['updated'] = current_time( 'mysql', true );

        return self::upsert_row(
            'contact_messages',
            (string) $message_id,
            '',
            maybe_serialize( $payload ),
            self::extract_attachment_ids( $payload )
        );
    }

    /**
     * Append a reply to contact message and mark it as read.
     *
     * @param int   $message_id Message ID.
     * @param array $reply Reply payload.
     * @return bool
     */
    public static function add_contact_message_reply( int $message_id, array $reply ): bool {
        $row = self::get_row( 'contact_messages', (string) $message_id, '' );
        if ( null === $row || ! isset( $row['payload'] ) ) {
            return false;
        }

        $payload = maybe_unserialize( (string) $row['payload'] );
        if ( ! is_array( $payload ) ) {
            return false;
        }

        if ( ! isset( $payload['meta'] ) || ! is_array( $payload['meta'] ) ) {
            $payload['meta'] = array();
        }

        $replies = array();
        if ( isset( $payload['meta']['_ct_msg_replies'] ) ) {
            $raw = $payload['meta']['_ct_msg_replies'];
            if ( is_array( $raw ) ) {
                $replies = $raw;
            } elseif ( is_string( $raw ) ) {
                $decoded = json_decode( $raw, true );
                if ( is_array( $decoded ) ) {
                    $replies = $decoded;
                }
            }
        }

        $replies[] = $reply;
        $payload['meta']['_ct_msg_replies'] = $replies;
        $payload['meta']['_ct_msg_is_read'] = '1';
        $payload['updated'] = current_time( 'mysql', true );

        return self::upsert_row(
            'contact_messages',
            (string) $message_id,
            '',
            maybe_serialize( $payload ),
            self::extract_attachment_ids( $payload )
        );
    }

    /**
     * Delete one contact message from custom table.
     *
     * @param int $message_id Message ID.
     * @return bool
     */
    public static function delete_contact_message( int $message_id ): bool {
        return self::delete_row( 'contact_messages', (string) $message_id, '' );
    }

    /**
     * Force-sync one post into BS tables by ID.
     *
     * @param int $post_id Post ID.
     * @return void
     */
    public static function sync_post_by_id( int $post_id ): void {
        if ( $post_id <= 0 ) {
            return;
        }

        $post = get_post( $post_id );
        if ( ! $post instanceof \WP_Post ) {
            return;
        }

        self::sync_post_payload( $post_id, $post );
    }

    /**
     * Normalize a message payload from stored row.
     *
     * @param array $payload Stored payload.
     * @return array
     */
    private static function normalize_contact_message_payload( array $payload ): array {
        $id = isset( $payload['id'] ) ? (int) $payload['id'] : 0;
        if ( $id <= 0 ) {
            return array();
        }

        $meta = isset( $payload['meta'] ) && is_array( $payload['meta'] ) ? $payload['meta'] : array();

        $fields = isset( $meta['_ct_msg_fields'] ) ? $meta['_ct_msg_fields'] : array();
        if ( is_string( $fields ) ) {
            $decoded = json_decode( $fields, true );
            $fields  = is_array( $decoded ) ? $decoded : array();
        }

        $attachments = isset( $meta['_ct_msg_attachments'] ) ? $meta['_ct_msg_attachments'] : array();
        if ( is_string( $attachments ) ) {
            $decoded     = json_decode( $attachments, true );
            $attachments = is_array( $decoded ) ? $decoded : array();
        }

        $replies = isset( $meta['_ct_msg_replies'] ) ? $meta['_ct_msg_replies'] : array();
        if ( is_string( $replies ) ) {
            $decoded = json_decode( $replies, true );
            $replies = is_array( $decoded ) ? $decoded : array();
        }

        return array(
            'id'           => $id,
            'subject'      => isset( $payload['title'] ) ? (string) $payload['title'] : '',
            'sender_name'  => isset( $meta['_ct_msg_sender_name'] ) ? (string) $meta['_ct_msg_sender_name'] : '',
            'sender_email' => isset( $meta['_ct_msg_sender_email'] ) ? (string) $meta['_ct_msg_sender_email'] : '',
            'sender_phone' => isset( $meta['_ct_msg_sender_phone'] ) ? (string) $meta['_ct_msg_sender_phone'] : '',
            'body'         => isset( $meta['_ct_msg_body'] ) ? (string) $meta['_ct_msg_body'] : '',
            'form_id'      => isset( $meta['_ct_msg_form_id'] ) ? (int) $meta['_ct_msg_form_id'] : 0,
            'form_label'   => isset( $meta['_ct_msg_form_label'] ) ? (string) $meta['_ct_msg_form_label'] : '',
            'pointer'      => isset( $meta['_ct_msg_pointer'] ) ? (string) $meta['_ct_msg_pointer'] : '',
            'fields'       => is_array( $fields ) ? $fields : array(),
            'attachments'  => is_array( $attachments ) ? $attachments : array(),
            'user_id'      => isset( $meta['_ct_msg_user_id'] ) ? (int) $meta['_ct_msg_user_id'] : 0,
            'is_read'      => ( isset( $meta['_ct_msg_is_read'] ) && '1' === (string) $meta['_ct_msg_is_read'] ),
            'replies'      => is_array( $replies ) ? $replies : array(),
            'date'         => isset( $payload['date'] ) && '' !== (string) $payload['date']
                ? (string) $payload['date']
                : ( isset( $payload['updated'] ) ? (string) $payload['updated'] : '' ),
        );
    }

    /**
     * Allocate next numeric record ID for custom-table-only entities.
     *
     * @param string $table_key Target table key.
     * @param string $option_key Option key that stores next ID.
     * @param string $post_type Optional CPT to inspect for max ID.
     * @return int
     */
    private static function allocate_numeric_record_id( string $table_key, string $option_key, string $post_type = '' ): int {
        $stored_next = absint( get_option( $option_key, 0 ) );

        if ( $stored_next <= 0 ) {
            $max_table   = self::get_max_numeric_record_key( $table_key );
            $max_post_id = self::get_max_post_id_by_type( $post_type );
            $stored_next = max( $max_table, $max_post_id );
        }

        $next_id = $stored_next + 1;
        update_option( $option_key, (string) $next_id, false );

        return $next_id;
    }

    /**
     * Get max numeric record_key in a BS table.
     *
     * @param string $table_key Table key.
     * @return int
     */
    private static function get_max_numeric_record_key( string $table_key ): int {
        $model_class = BsSchemaManager::modelForKey( $table_key );

        if ( $model_class === null ) {
            return 0;
        }

        if ( is_subclass_of( $model_class, \BSCustom\Models\AbstractBsModel::class ) ) {
            return $model_class::maxNumericRecordKey();
        }

        return 0;
    }

    /**
     * Get max post ID for a given post type.
     *
     * @param string $post_type Post type.
     * @return int
     */
    private static function get_max_post_id_by_type( string $post_type ): int {
        if ( '' === $post_type ) {
            return 0;
        }

        $value = Post::query()
            ->where( Post::TYPE, $post_type )
            ->max( Post::POST_ID );

        return absint( $value );
    }

    /**
     * Mirror contact form row into CPT/meta (optional compatibility mode).
     *
     * @param int    $form_id Form ID.
     * @param string $title Form title.
     * @param string $status Form status.
     * @param array  $config Form config.
     * @return void
     */
    private static function mirror_contact_form_to_post( int $form_id, string $title, string $status, array $config ): void {
        $post = get_post( $form_id );

        if ( $post && 'bs_contact_form' === $post->post_type ) {
            wp_update_post( array(
                'ID'          => $form_id,
                'post_title'  => $title,
                'post_status' => $status,
            ) );

            update_post_meta( $form_id, '_bs_contact_form_config', wp_json_encode( $config ) );
        }
    }

    /**
     * Mirror contact message row into CPT/meta (optional compatibility mode).
     *
     * @param int    $message_id Message ID.
     * @param string $title Message title.
     * @param string $status Message status.
     * @param array  $meta Message meta map.
     * @return void
     */
    private static function mirror_contact_message_to_post( int $message_id, string $title, string $status, array $meta ): void {
        $post = get_post( $message_id );

        if ( ! $post || 'bs_contact_message' !== $post->post_type ) {
            return;
        }

        wp_update_post( array(
            'ID'          => $message_id,
            'post_title'  => $title,
            'post_status' => $status,
        ) );

        $max = 100;
        $cnt = 0;

        foreach ( $meta as $key => $value ) {
            if ( $cnt >= $max ) {
                break;
            }
            $cnt++;

            $meta_key = sanitize_key( (string) $key );
            if ( '' === $meta_key ) {
                continue;
            }

            if ( is_array( $value ) ) {
                update_post_meta( $message_id, $meta_key, wp_json_encode( $value ) );
            } else {
                update_post_meta( $message_id, $meta_key, (string) $value );
            }
        }
    }

    /**
     * Export full custom-table bundle including referenced media binaries.
     *
     * @return array
     */
    public static function export_bundle(): array {
        self::maybe_install_schema();

        $tables = array();

        foreach ( self::$table_keys as $table_key ) {
            $tables[ $table_key ] = self::get_all_rows( $table_key );
        }

        $media = self::collect_media_bundle( $tables );

        return array(
            'schema_version' => self::SCHEMA_VERSION,
            'exported_at'    => current_time( 'mysql' ),
            'tables'         => $tables,
            'media'          => $media,
        );
    }

    /**
     * Import bundle created by export_bundle().
     *
     * @param array $bundle Exported bundle payload.
     * @return array{tables:int, rows:int, media:int}
     */
    public static function import_bundle( array $bundle ): array {
        self::maybe_install_schema();

        $table_count = 0;
        $row_count   = 0;
        $media_count = 0;

        $media_map = array();
        if ( isset( $bundle['media'] ) && is_array( $bundle['media'] ) ) {
            $media_map   = self::import_media_bundle( $bundle['media'] );
            $media_count = count( $media_map );
        }

        if ( ! isset( $bundle['tables'] ) || ! is_array( $bundle['tables'] ) ) {
            return array( 'tables' => 0, 'rows' => 0, 'media' => $media_count );
        }

        foreach ( $bundle['tables'] as $table_key => $rows ) {
            if ( ! self::is_valid_table_key( (string) $table_key ) || ! is_array( $rows ) ) {
                continue;
            }

            $table_count++;
            $max_rows = 10000;
            $count    = 0;

            foreach ( $rows as $row ) {
                if ( $count >= $max_rows ) {
                    break;
                }
                $count++;

                if ( ! is_array( $row ) ) {
                    continue;
                }

                if ( 'media_refs' === $table_key ) {
                    self::import_media_ref_row( $row, $media_map );
                    $row_count++;
                    continue;
                }

                $record_key = isset( $row['record_key'] ) ? (string) $row['record_key'] : '';
                if ( '' === $record_key ) {
                    continue;
                }

                $language_code = isset( $row['language_code'] ) ? (string) $row['language_code'] : '';
                $payload_raw   = isset( $row['payload'] ) ? (string) $row['payload'] : '';
                $attach_raw    = isset( $row['attachment_ids'] ) ? (string) $row['attachment_ids'] : '';

                if ( 'images' === (string) $table_key && ctype_digit( $record_key ) ) {
                    $record_int = (int) $record_key;
                    if ( isset( $media_map[ $record_int ] ) ) {
                        $record_key = (string) $media_map[ $record_int ];
                    }
                }

                $payload = self::remap_payload_media_ids( $payload_raw, $media_map );
                $attach  = self::remap_attachment_ids( $attach_raw, $media_map );

                self::upsert_row( (string) $table_key, $record_key, $language_code, $payload, $attach );
                $row_count++;
            }
        }

        self::rebuild_images_registry_from_media_refs();

        return array(
            'tables' => $table_count,
            'rows'   => $row_count,
            'media'  => $media_count,
        );
    }

    /**
     * Collect and serialize media files referenced from table rows.
     *
     * @param array<string, array<int, array<string, mixed>>> $tables Rows grouped by table key.
     * @return array<int, array<string, mixed>>
     */
    private static function collect_media_bundle( array $tables ): array {
        $ids = array();

        foreach ( $tables as $table_key => $rows ) {
            if ( ! is_array( $rows ) ) {
                continue;
            }

            foreach ( $rows as $row ) {
                if ( ! is_array( $row ) ) {
                    continue;
                }

                $attach_raw = isset( $row['attachment_ids'] ) ? (string) $row['attachment_ids'] : '';
                if ( '' === $attach_raw ) {
                    continue;
                }

                $decoded = json_decode( $attach_raw, true );
                if ( ! is_array( $decoded ) ) {
                    continue;
                }

                foreach ( $decoded as $id ) {
                    $aid = absint( $id );
                    if ( $aid > 0 ) {
                        $ids[ $aid ] = true;
                    }
                }
            }
        }

        $media = array();
        $count = 0;

        foreach ( array_keys( $ids ) as $attachment_id ) {
            if ( $count >= self::MAX_EXPORT_MEDIA ) {
                break;
            }
            $count++;

            $item = self::build_media_export_item( (int) $attachment_id );
            if ( ! empty( $item ) ) {
                $media[] = $item;
            }
        }

        return $media;
    }

    /**
     * Build export payload for one attachment.
     *
     * @param int $attachment_id Attachment post ID.
     * @return array<string, mixed>
     */
    private static function build_media_export_item( int $attachment_id ): array {
        if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
            return array();
        }

        $file = get_attached_file( $attachment_id );
        if ( ! is_string( $file ) || '' === $file || ! is_readable( $file ) ) {
            return array();
        }

        $binary = file_get_contents( $file );
        if ( false === $binary ) {
            return array();
        }

        return array(
            'id'          => $attachment_id,
            'filename'    => basename( $file ),
            'mime_type'   => get_post_mime_type( $attachment_id ),
            'title'       => get_the_title( $attachment_id ),
            'caption'     => wp_get_attachment_caption( $attachment_id ),
            'description' => get_post_field( 'post_content', $attachment_id ),
            'alt'         => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
            'binary'      => base64_encode( $binary ),
        );
    }

    /**
     * Import media bundle and return old=>new ID mapping.
     *
     * @param array<int, array<string, mixed>> $media_items Exported media payload.
     * @return array<int, int>
     */
    private static function import_media_bundle( array $media_items ): array {
        $map = array();
        $max = self::MAX_EXPORT_MEDIA;
        $cnt = 0;

        foreach ( $media_items as $item ) {
            if ( $cnt >= $max ) {
                break;
            }
            $cnt++;

            if ( ! is_array( $item ) ) {
                continue;
            }

            $old_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
            if ( $old_id <= 0 ) {
                continue;
            }

            $new_id = self::import_single_media_item( $item );
            if ( $new_id > 0 ) {
                $map[ $old_id ] = $new_id;
            }
        }

        return $map;
    }

    /**
     * Import one attachment payload.
     *
     * @param array<string, mixed> $item Media export item.
     * @return int New attachment ID or 0 on failure.
     */
    private static function import_single_media_item( array $item ): int {
        $binary_b64 = isset( $item['binary'] ) ? (string) $item['binary'] : '';
        $filename   = isset( $item['filename'] ) ? sanitize_file_name( (string) $item['filename'] ) : 'imported.bin';
        $mime_type  = isset( $item['mime_type'] ) ? (string) $item['mime_type'] : '';

        if ( '' === $binary_b64 ) {
            return 0;
        }

        $binary = base64_decode( $binary_b64, true );
        if ( false === $binary ) {
            return 0;
        }

        $upload = wp_upload_bits( $filename, null, $binary );
        if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
            return 0;
        }

        $file_path = (string) $upload['file'];
        $file_url  = isset( $upload['url'] ) ? (string) $upload['url'] : '';

        $attachment = array(
            'post_mime_type' => $mime_type,
            'post_title'     => isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : pathinfo( $filename, PATHINFO_FILENAME ),
            'post_content'   => isset( $item['description'] ) ? wp_kses_post( (string) $item['description'] ) : '',
            'post_excerpt'   => isset( $item['caption'] ) ? sanitize_text_field( (string) $item['caption'] ) : '',
            'guid'           => $file_url,
            'post_status'    => 'inherit',
        );

        $attachment_id = wp_insert_attachment( $attachment, $file_path );

        if ( is_wp_error( $attachment_id ) || $attachment_id <= 0 ) {
            return 0;
        }

        if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $meta = wp_generate_attachment_metadata( $attachment_id, $file_path );
        if ( is_array( $meta ) ) {
            wp_update_attachment_metadata( $attachment_id, $meta );
        }

        if ( isset( $item['alt'] ) ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $item['alt'] ) );
        }

        update_post_meta( $attachment_id, '_bs_theme_imported_media', '1' );
        update_post_meta( $attachment_id, '_bs_theme_imported_at', current_time( 'mysql', true ) );

        return (int) $attachment_id;
    }

    /**
     * Remap media IDs inside serialized payload.
     *
     * @param string        $payload Raw serialized payload.
     * @param array<int,int> $map    Old=>new IDs.
     * @return string
     */
    private static function remap_payload_media_ids( string $payload, array $map ): string {
        if ( empty( $map ) || '' === $payload ) {
            return $payload;
        }

        $value = maybe_unserialize( $payload );
        $value = self::replace_media_ids_recursive( $value, $map );

        return maybe_serialize( $value );
    }

    /**
     * Remap attachment_ids JSON list.
     *
     * @param string        $attachment_ids_json JSON string.
     * @param array<int,int> $map                Old=>new IDs.
     * @return array<int>
     */
    private static function remap_attachment_ids( string $attachment_ids_json, array $map ): array {
        if ( '' === $attachment_ids_json ) {
            return array();
        }

        $decoded = json_decode( $attachment_ids_json, true );
        if ( ! is_array( $decoded ) ) {
            return array();
        }

        $out = array();
        foreach ( $decoded as $id ) {
            $old = absint( $id );
            if ( $old <= 0 ) {
                continue;
            }
            $new = isset( $map[ $old ] ) ? (int) $map[ $old ] : $old;
            $out[ $new ] = true;
        }

        return array_keys( $out );
    }

    /**
     * Recursively replace attachment IDs in arrays/scalars.
     *
     * @param mixed         $value Value to inspect.
     * @param array<int,int> $map  Old=>new IDs.
     * @return mixed
     */
    private static function replace_media_ids_recursive( $value, array $map ) {
        if ( is_array( $value ) ) {
            foreach ( $value as $k => $v ) {
                $value[ $k ] = self::replace_media_ids_recursive( $v, $map );
            }
            return $value;
        }

        if ( is_int( $value ) && isset( $map[ $value ] ) ) {
            return (int) $map[ $value ];
        }

        if ( is_string( $value ) && ctype_digit( $value ) ) {
            $as_int = (int) $value;
            if ( isset( $map[ $as_int ] ) ) {
                return (string) $map[ $as_int ];
            }
        }

        return $value;
    }

    /**
     * Import one media_refs row.
     *
     * @param array<string, mixed> $row Row payload.
     * @param array<int, int>      $map Old=>new media ID map.
     * @return void
     */
    private static function import_media_ref_row( array $row, array $map ): void {
        $source_table = isset( $row['source_table'] ) ? sanitize_text_field( (string) $row['source_table'] ) : '';
        $source_key   = isset( $row['source_key'] ) ? sanitize_text_field( (string) $row['source_key'] ) : '';
        $attach_id    = isset( $row['attachment_id'] ) ? absint( $row['attachment_id'] ) : 0;

        if ( '' === $source_table || '' === $source_key || $attach_id <= 0 ) {
            return;
        }

        $mapped_id = isset( $map[ $attach_id ] ) ? (int) $map[ $attach_id ] : $attach_id;
        $now       = current_time( 'mysql', true );

        MediaRef::upsert(
            [
                [
                    MediaRef::COL_SOURCE_TABLE  => $source_table,
                    MediaRef::COL_SOURCE_KEY    => $source_key,
                    MediaRef::COL_ATTACHMENT_ID => $mapped_id,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ],
            ],
            [ MediaRef::COL_SOURCE_TABLE, MediaRef::COL_SOURCE_KEY, MediaRef::COL_ATTACHMENT_ID ],
            [ 'updated_at' ]
        );
    }

    /**
     * Upsert generic row in a BS data table.
     *
     * @param string     $table_key      Table suffix key.
     * @param string     $record_key     Row logical key.
     * @param string     $language_code  Optional language/locale discriminator.
     * @param string     $payload        Serialized payload.
     * @param array<int> $attachment_ids Attachment IDs linked to this row.
     * @return bool
     */
    public static function upsert_row(
        string $table_key,
        string $record_key,
        string $language_code,
        string $payload,
        array $attachment_ids = array()
    ): bool {
        self::maybe_install_schema();

        $model_class = BsSchemaManager::modelForKey( $table_key );
        if ( $model_class === null || 'media_refs' === $table_key ) {
            return false;
        }

        $record_key    = substr( sanitize_text_field( $record_key ), 0, 191 );
        $language_code = substr( sanitize_text_field( strtolower( $language_code ) ), 0, 20 );
        $now           = current_time( 'mysql', true );

        $attachment_ids  = self::normalize_attachment_ids( $attachment_ids );
        $attachment_json = empty( $attachment_ids ) ? '' : wp_json_encode( $attachment_ids );

        $result = $model_class::upsert(
            [
                [
                    'record_key'     => $record_key,
                    'language_code'  => $language_code,
                    'payload'        => $payload,
                    'attachment_ids' => $attachment_json,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ],
            ],
            [ 'record_key', 'language_code' ],
            [ 'payload', 'attachment_ids', 'updated_at' ]
        );

        self::clear_row_cache_key( $table_key, $record_key, $language_code );
        if ( 'images' !== $table_key ) {
            self::sync_media_refs( $table_key, $record_key, $attachment_ids );
        }

        return $result > 0;
    }

    /**
     * Delete one logical row by record_key + language_code.
     *
     * @param string $table_key     Table key.
     * @param string $record_key    Row key.
     * @param string $language_code Language code.
     * @return bool
     */
    public static function delete_row( string $table_key, string $record_key, string $language_code = '' ): bool {
        $model_class = BsSchemaManager::modelForKey( $table_key );
        if ( $model_class === null || 'media_refs' === $table_key ) {
            return false;
        }

        $deleted = $model_class::query()
            ->where( 'record_key', $record_key )
            ->where( 'language_code', $language_code )
            ->delete();

        self::clear_row_cache_key( $table_key, $record_key, $language_code );
        if ( 'images' !== $table_key ) {
            self::sync_media_refs( $table_key, $record_key, array() );
        }

        return $deleted > 0;
    }

    /**
     * Delete all rows from one BS table.
     *
     * @param string $table_key Table key.
     * @return void
     */
    public static function truncate_table( string $table_key ): void {
        $model_class = BsSchemaManager::modelForKey( $table_key );
        if ( $model_class === null ) {
            return;
        }

        $model_class::truncate();
        unset( self::$row_cache[ $table_key ] );
    }

    /**
     * Fetch one row from custom table.
     *
     * @param string $table_key     Table key.
     * @param string $record_key    Logical key.
     * @param string $language_code Optional language code.
     * @return array<string, mixed>|null
     */
    public static function get_row( string $table_key, string $record_key, string $language_code = '' ): ?array {
        self::maybe_install_schema();

        $model_class = BsSchemaManager::modelForKey( $table_key );
        if ( $model_class === null || 'media_refs' === $table_key ) {
            return null;
        }

        $cache_key = $record_key . '|' . $language_code;
        if ( isset( self::$row_cache[ $table_key ][ $cache_key ] ) ) {
            $cached = self::$row_cache[ $table_key ][ $cache_key ];
            return is_array( $cached ) ? $cached : null;
        }

        $model = $model_class::query()
            ->where( 'record_key', $record_key )
            ->where( 'language_code', $language_code )
            ->first( [ 'record_key', 'language_code', 'payload', 'attachment_ids' ] );

        $row = $model !== null
            ? [
                'record_key'     => $model->getAttribute( 'record_key' ),
                'language_code'  => $model->getAttribute( 'language_code' ),
                'payload'        => $model->getAttribute( 'payload' ),
                'attachment_ids' => $model->getAttribute( 'attachment_ids' ),
            ]
            : null;

        self::$row_cache[ $table_key ][ $cache_key ] = $row;

        return $row;
    }

    /**
     * Fetch all rows for a table (used by export).
     *
     * @param string $table_key Table key.
     * @return array<int, array<string, mixed>>
     */
    public static function get_all_rows( string $table_key ): array {
        self::maybe_install_schema();

        $model_class = BsSchemaManager::modelForKey( $table_key );
        if ( $model_class === null ) {
            return array();
        }

        if ( 'media_refs' === $table_key ) {
            return MediaRef::query()
                ->orderBy( MediaRef::COL_SOURCE_TABLE )
                ->orderBy( MediaRef::COL_SOURCE_KEY )
                ->orderBy( MediaRef::COL_ATTACHMENT_ID )
                ->get( [ 'source_table', 'source_key', 'attachment_id', 'created_at', 'updated_at' ] )
                ->map( fn( $m ) => $m->toArray() )
                ->all();
        }

        return $model_class::query()
            ->orderBy( 'record_key' )
            ->orderBy( 'language_code' )
            ->get( [ 'record_key', 'language_code', 'payload', 'attachment_ids', 'created_at', 'updated_at' ] )
            ->map( fn( $m ) => $m->toArray() )
            ->all();
    }

    /**
     * Read one option-like row from a custom table and deserialize payload.
     *
     * @param string $table_key Table key.
     * @param string $record_key Logical key.
     * @param mixed  $default Default value.
     * @param bool   $found Output flag set when row exists.
     * @return mixed
     */
    private static function get_option_value_from_table( string $table_key, string $record_key, $default, bool &$found ) {
        $found = false;

        $row = self::get_row( $table_key, $record_key, '' );

        if ( null === $row || ! isset( $row['payload'] ) ) {
            return $default;
        }

        $found = true;

        return maybe_unserialize( $row['payload'] );
    }

    /**
     * Build deterministic hash from translation folder state.
     *
     * @param string $trans_dir Translation directory.
     * @return string
     */
    private static function build_translation_files_hash( string $trans_dir ): string {
        $files = glob( $trans_dir . '/*.json' );
        if ( ! is_array( $files ) ) {
            return '';
        }

        sort( $files );

        $parts = array();
        foreach ( $files as $file ) {
            $mtime = @filemtime( $file );
            $size  = @filesize( $file );
            $parts[] = basename( $file ) . ':' . (string) $mtime . ':' . (string) $size;
        }

        return md5( implode( '|', $parts ) );
    }

    /**
     * Extract attachment IDs from mixed payload.
     *
     * @param mixed $value Input payload.
     * @return array<int>
     */
    private static function extract_attachment_ids( $value ): array {
        $ids = array();
        self::collect_attachment_ids_recursive( $value, $ids, '' );
        return array_keys( $ids );
    }

    /**
     * Recursive worker for extract_attachment_ids().
     *
     * @param mixed            $value Value to inspect.
     * @param array<int, bool> $ids   Collected IDs by key.
     * @param string           $hint  Parent key hint.
     * @return void
     */
    private static function collect_attachment_ids_recursive( $value, array &$ids, string $hint ): void {
        if ( is_array( $value ) ) {
            $max = 5000;
            $cnt = 0;

            foreach ( $value as $key => $child ) {
                if ( $cnt >= $max ) {
                    break;
                }
                $cnt++;
                self::collect_attachment_ids_recursive( $child, $ids, (string) $key );
            }

            return;
        }

        if ( is_object( $value ) ) {
            self::collect_attachment_ids_recursive( (array) $value, $ids, $hint );
            return;
        }

        if ( is_string( $value ) ) {
            $decoded = self::decode_structured_string( $value );
            if ( null !== $decoded ) {
                self::collect_attachment_ids_recursive( $decoded, $ids, $hint );
                return;
            }

            if ( ctype_digit( $value ) ) {
                $int_value = (int) $value;
                if ( $int_value > 0 && self::is_attachment_post( $int_value ) ) {
                    $ids[ $int_value ] = true;
                }
                return;
            }

            self::collect_attachment_ids_from_text( $value, $ids, $hint );
            return;
        }

        if ( is_int( $value ) || is_float( $value ) ) {
            $int_value = (int) $value;
            if ( $int_value > 0 && self::is_attachment_post( $int_value ) ) {
                $ids[ $int_value ] = true;
            }
        }
    }

    /**
     * Decode string when it appears to contain JSON or serialized data.
     *
     * @param string $value Input string.
     * @return mixed|null
     */
    private static function decode_structured_string( string $value ) {
        $trimmed = trim( $value );
        if ( '' === $trimmed ) {
            return null;
        }

        if ( ( '{' === $trimmed[0] || '[' === $trimmed[0] ) && null !== json_decode( $trimmed, true ) ) {
            $json = json_decode( $trimmed, true );
            if ( is_array( $json ) || is_object( $json ) ) {
                return $json;
            }
        }

        $maybe = maybe_unserialize( $value );
        if ( $maybe !== $value ) {
            return $maybe;
        }

        return null;
    }

    /**
     * Extract attachment IDs from raw text (block markup, HTML, JSON snippets, URL).
     *
     * @param string          $value Raw text value.
     * @param array<int,bool> $ids   Collected IDs.
     * @param string          $hint  Parent key hint.
     * @return void
     */
    private static function collect_attachment_ids_from_text( string $value, array &$ids, string $hint ): void {
        $trimmed = trim( $value );
        if ( '' === $trimmed ) {
            return;
        }

        if ( preg_match( '#^https?://#i', $trimmed ) && false !== strpos( $trimmed, '/uploads/' ) ) {
            $from_url = attachment_url_to_postid( $trimmed );
            if ( $from_url > 0 && self::is_attachment_post( $from_url ) ) {
                $ids[ $from_url ] = true;
            }
        }

        if ( false !== strpos( $value, '<!-- wp:' ) && function_exists( 'parse_blocks' ) ) {
            $blocks = parse_blocks( $value );
            if ( is_array( $blocks ) ) {
                foreach ( $blocks as $block ) {
                    if ( is_array( $block ) ) {
                        self::collect_attachment_ids_from_parsed_block( $block, $ids );
                    }
                }
            }
        }

        $patterns = array(
            '/\bwp-image-(\d+)\b/i',
            '/"(?:(?:image|media|background|featured|avatar|logo)_?id|id)"\s*:\s*(\d+)/i',
            '/\bdata-(?:id|attachment-id|image-id)\s*=\s*"(\d+)"/i',
            "/\\bdata-(?:id|attachment-id|image-id)\\s*=\\s*'(\\d+)'/i",
        );

        foreach ( $patterns as $pattern ) {
            if ( ! preg_match_all( $pattern, $value, $matches ) || empty( $matches[1] ) ) {
                continue;
            }

            foreach ( $matches[1] as $raw_id ) {
                $attachment_id = absint( $raw_id );
                if ( $attachment_id > 0 && self::is_attachment_post( $attachment_id ) ) {
                    $ids[ $attachment_id ] = true;
                }
            }
        }

        if ( preg_match_all( '/"ids"\s*:\s*\[([^\]]+)\]/i', $value, $list_matches ) && ! empty( $list_matches[1] ) ) {
            foreach ( $list_matches[1] as $raw_list ) {
                if ( ! preg_match_all( '/\d+/', (string) $raw_list, $id_matches ) || empty( $id_matches[0] ) ) {
                    continue;
                }

                foreach ( $id_matches[0] as $raw_id ) {
                    $attachment_id = absint( $raw_id );
                    if ( $attachment_id > 0 && self::is_attachment_post( $attachment_id ) ) {
                        $ids[ $attachment_id ] = true;
                    }
                }
            }
        }

        if ( in_array( strtolower( $hint ), array( 'featured_image_id', 'thumbnail_id', '_thumbnail_id' ), true ) ) {
            $from_hint = absint( $trimmed );
            if ( $from_hint > 0 && self::is_attachment_post( $from_hint ) ) {
                $ids[ $from_hint ] = true;
            }
        }
    }

    /**
     * Extract attachment IDs from one parsed block structure.
     *
     * @param array<string,mixed> $block Parsed block.
     * @param array<int,bool>     $ids   Collected IDs.
     * @return void
     */
    private static function collect_attachment_ids_from_parsed_block( array $block, array &$ids ): void {
        if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
            self::collect_attachment_ids_recursive( $block['attrs'], $ids, 'attrs' );
        }

        if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
            self::collect_attachment_ids_from_text( $block['innerHTML'], $ids, 'innerhtml' );
        }

        if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
            foreach ( $block['innerContent'] as $piece ) {
                if ( is_string( $piece ) ) {
                    self::collect_attachment_ids_from_text( $piece, $ids, 'innercontent' );
                }
            }
        }

        if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
            foreach ( $block['innerBlocks'] as $inner ) {
                if ( is_array( $inner ) ) {
                    self::collect_attachment_ids_from_parsed_block( $inner, $ids );
                }
            }
        }
    }

    /**
     * Sync media_refs entries for one source row.
     *
     * @param string     $table_key Table key.
     * @param string     $record_key Row key.
     * @param array<int> $attachment_ids Attachment IDs.
     * @return void
     */
    private static function sync_media_refs( string $table_key, string $record_key, array $attachment_ids ): void {
        $existing_ids   = self::get_media_ref_attachment_ids( $table_key, $record_key );
        $attachment_ids = self::normalize_attachment_ids( $attachment_ids );

        MediaRef::syncForSource( $table_key, $record_key, $attachment_ids );

        $affected = array_merge( $existing_ids, $attachment_ids );
        self::refresh_images_registry_rows( $affected );
    }

    /**
     * Read existing media_refs attachment IDs for one source row.
     *
     * @param string $table_key Source table key.
     * @param string $record_key Source record key.
     * @return array<int>
     */
    private static function get_media_ref_attachment_ids( string $table_key, string $record_key ): array {
        $rows = MediaRef::query()
            ->where( MediaRef::COL_SOURCE_TABLE, $table_key )
            ->where( MediaRef::COL_SOURCE_KEY, $record_key )
            ->pluck( MediaRef::COL_ATTACHMENT_ID )
            ->all();

        return self::normalize_attachment_ids( $rows );
    }

    /**
     * Refresh rows in `images` table for all affected attachment IDs.
     *
     * @param array<int> $attachment_ids IDs that changed usage refs.
     * @return void
     */
    private static function refresh_images_registry_rows( array $attachment_ids ): void {
        $attachment_ids = self::normalize_attachment_ids( $attachment_ids );
        if ( empty( $attachment_ids ) ) {
            return;
        }

        foreach ( $attachment_ids as $attachment_id ) {
            self::sync_single_image_registry_row( $attachment_id );
        }
    }

    /**
     * Rebuild entire `images` table from current media_refs.
     *
     * @return void
     */
    private static function rebuild_images_registry_from_media_refs(): void {
        $ids = MediaRef::query()
            ->where( MediaRef::COL_SOURCE_TABLE, '<>', 'images' )
            ->distinct()
            ->orderBy( MediaRef::COL_ATTACHMENT_ID )
            ->pluck( MediaRef::COL_ATTACHMENT_ID )
            ->all();

        $active_ids = self::normalize_attachment_ids( $ids );

        foreach ( $active_ids as $attachment_id ) {
            self::sync_single_image_registry_row( $attachment_id );
        }

        $current_rows = self::get_all_rows( 'images' );
        foreach ( $current_rows as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['record_key'] ) ) {
                continue;
            }

            $record_key = (string) $row['record_key'];
            if ( '' === $record_key || ! ctype_digit( $record_key ) ) {
                self::delete_row( 'images', $record_key, '' );
                continue;
            }

            $attachment_id = absint( $record_key );
            if ( $attachment_id <= 0 || ! in_array( $attachment_id, $active_ids, true ) ) {
                self::delete_row( 'images', $record_key, '' );
            }
        }
    }

    /**
     * Sync one attachment row in `images` table based on current refs.
     *
     * @param int $attachment_id Attachment post ID.
     * @return void
     */
    private static function sync_single_image_registry_row( int $attachment_id ): void {
        $attachment_id = absint( $attachment_id );
        if ( $attachment_id <= 0 || ! self::is_attachment_post( $attachment_id ) ) {
            return;
        }

        $sources = self::get_image_sources( $attachment_id );
        if ( empty( $sources ) ) {
            self::delete_row( 'images', (string) $attachment_id, '' );
            return;
        }

        $payload = array(
            'id'          => $attachment_id,
            'url'         => wp_get_attachment_url( $attachment_id ),
            'mime_type'   => get_post_mime_type( $attachment_id ),
            'title'       => get_the_title( $attachment_id ),
            'caption'     => wp_get_attachment_caption( $attachment_id ),
            'description' => get_post_field( 'post_content', $attachment_id ),
            'alt'         => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
            'sources'     => $sources,
            'updated_at'  => current_time( 'mysql', true ),
        );

        self::upsert_row(
            'images',
            (string) $attachment_id,
            '',
            maybe_serialize( $payload ),
            array( $attachment_id )
        );
    }

    /**
     * Build normalized source list for one attachment from media_refs.
     *
     * @param int $attachment_id Attachment post ID.
     * @return array<int, array<string, string>>
     */
    private static function get_image_sources( int $attachment_id ): array {
        $rows = MediaRef::query()
            ->where( MediaRef::COL_ATTACHMENT_ID, $attachment_id )
            ->where( MediaRef::COL_SOURCE_TABLE, '<>', 'images' )
            ->orderBy( MediaRef::COL_SOURCE_TABLE )
            ->orderBy( MediaRef::COL_SOURCE_KEY )
            ->get( [ MediaRef::COL_SOURCE_TABLE, MediaRef::COL_SOURCE_KEY ] );

        $sources = array();
        foreach ( $rows as $model ) {
            $source_table = sanitize_key( (string) $model->getAttribute( MediaRef::COL_SOURCE_TABLE ) );
            $source_key   = sanitize_text_field( (string) $model->getAttribute( MediaRef::COL_SOURCE_KEY ) );
            if ( '' === $source_table || '' === $source_key ) {
                continue;
            }

            $sources[] = array(
                'source_table' => $source_table,
                'source_key'   => $source_key,
            );
        }

        return $sources;
    }

    /**
     * Remove stale refs when an attachment is deleted.
     *
     * @param int $attachment_id Attachment ID.
     * @return void
     */
    private static function purge_attachment_references( int $attachment_id ): void {
        $attachment_id = absint( $attachment_id );
        if ( $attachment_id <= 0 ) {
            return;
        }

        MediaRef::purgeByAttachment( $attachment_id );
        self::delete_row( 'images', (string) $attachment_id, '' );
    }

    /**
     * Normalize and uniq positive attachment IDs.
     *
     * @param array<int> $attachment_ids IDs to normalize.
     * @return array<int>
     */
    private static function normalize_attachment_ids( array $attachment_ids ): array {
        $out = array();
        foreach ( $attachment_ids as $id ) {
            $aid = absint( $id );
            if ( $aid > 0 && self::is_attachment_post( $aid ) ) {
                $out[ $aid ] = true;
            }
        }

        return array_keys( $out );
    }

    /**
     * Check whether a post ID is an attachment.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private static function is_attachment_post( int $post_id ): bool {
        return ( $post_id > 0 && 'attachment' === get_post_type( $post_id ) );
    }

    /**
     * Discover existing option keys for automatic pre_option filter registration.
     *
     * @return array<int, string>
     */
    private static function discover_existing_theme_option_keys(): array {
        $rows = Option::query()
            ->where( function ( $q ) {
                $q->where( Option::NAME, 'theme_mods_ct-custom' )
                  ->orWhere( Option::NAME, 'sidebars_widgets' )
                  ->orWhereIn( Option::NAME, [ 'blogname', 'blogdescription', 'site_icon' ] )
                  ->orWhere( Option::NAME, 'like', 'bs\_%' )
                  ->orWhere( Option::NAME, 'like', 'widget\_%' );
            } )
            ->limit( self::MAX_SEED_OPTION_ROWS )
            ->pluck( Option::NAME )
            ->all();

        $out = array();
        foreach ( $rows as $option_name ) {
            if ( is_string( $option_name ) && self::is_theme_option( $option_name ) ) {
                $out[] = $option_name;
            }
        }

        return $out;
    }

    /**
     * Resolve target table for an option key.
     *
     * @param string $option Option key.
     * @return string|null
     */
    private static function resolve_table_for_option( string $option ): ?string {
        if ( isset( self::$option_table_map[ $option ] ) ) {
            return self::$option_table_map[ $option ];
        }

        foreach ( self::$option_prefix_table_map as $prefix => $table_key ) {
            if ( 0 === strpos( $option, $prefix ) ) {
                return $table_key;
            }
        }

        return null;
    }

    /**
     * Check if an option belongs to theme-owned storage.
     *
     * @param string $option Option key.
     * @return bool
     */
    private static function is_theme_option( string $option ): bool {
        return null !== self::resolve_table_for_option( $option );
    }

    /**
     * Validate table key against known list.
     *
     * @param string $table_key Candidate key.
     * @return bool
     */
    private static function is_valid_table_key( string $table_key ): bool {
        if ( '' === $table_key ) {
            return false;
        }

        if ( ! preg_match( '/^[a-z0-9_]+$/', $table_key ) ) {
            return false;
        }

        return in_array( $table_key, self::$table_keys, true );
    }

    /**
     * Clear one cache entry.
     *
     * @param string $table_key Table key.
     * @param string $record_key Row key.
     * @param string $language_code Language code.
     * @return void
     */
    private static function clear_row_cache_key( string $table_key, string $record_key, string $language_code ): void {
        $cache_key = $record_key . '|' . $language_code;
        if ( isset( self::$row_cache[ $table_key ][ $cache_key ] ) ) {
            unset( self::$row_cache[ $table_key ][ $cache_key ] );
        }
    }
}
