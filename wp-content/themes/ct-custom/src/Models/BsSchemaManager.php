<?php
/**
 * Schema manager for BS custom tables.
 *
 * Uses Illuminate Schema Builder (via wp-orm) instead of WordPress dbDelta.
 *
 * @package BSCustom\Models
 */

namespace BSCustom\Models;

use Dbout\WpOrm\Orm\Database;
use Illuminate\Database\Schema\Blueprint;

class BsSchemaManager
{
    /**
     * All standard BS table classes (same schema structure).
     *
     * @var array<string, class-string<AbstractBsModel>>
     */
    private static array $standard_models = [
        'general_configurations' => GeneralConfiguration::class,
        'optimizations'          => Optimization::class,
        'blog_configurations'    => BlogConfiguration::class,
        'contact_messages'       => ContactMessage::class,
        'contact_forms'          => ContactForm::class,
        'languages'              => Language::class,
        'translations'           => Translation::class,
        'translation_values'     => TranslationValue::class,
        'email_configurations'   => EmailConfiguration::class,
        'jwt_auth'               => JwtAuth::class,
        'seo_global_settings'    => SeoGlobalSetting::class,
        'seo_social_defaults'    => SeoSocialDefault::class,
        'seo_social_icons'       => SeoSocialIcon::class,
        'seo_contact_point'      => SeoContactPoint::class,
        'seo_sitemap'            => SeoSitemap::class,
        'seo_llms_txt'           => SeoLlmsTxt::class,
        'seo_redirects'          => SeoRedirect::class,
        'seo_hreflangs'          => SeoHreflang::class,
        'seo_breadcrumbs'        => SeoBreadcrumb::class,
        'dashboard'              => Dashboard::class,
        'widgets'                => Widget::class,
        'blocks'                 => Block::class,
        'patterns'               => Pattern::class,
        'customizer'             => Customizer::class,
        'images'                 => Image::class,
    ];

    /**
     * Mapping from old table_key names to model classes (includes media_refs).
     *
     * @return array<string, class-string<\Dbout\WpOrm\Orm\AbstractModel>>
     */
    public static function allModelMap(): array {
        $map = self::$standard_models;
        $map['media_refs'] = MediaRef::class;

        return $map;
    }

    /**
     * Get the model class for a given table key.
     *
     * @return class-string<\Dbout\WpOrm\Orm\AbstractModel>|null
     */
    public static function modelForKey( string $table_key ): ?string {
        $map = self::allModelMap();

        return $map[ $table_key ] ?? null;
    }

    /**
     * Install or upgrade all BS tables using Illuminate Schema Builder.
     */
    public static function installSchema(): void {
        $schema = Database::getInstance()->getSchemaBuilder();

        foreach ( self::$standard_models as $model_class ) {
            $instance   = new $model_class();
            $table_name = $instance->getTable();

            if ( $schema->hasTable( $table_name ) ) {
                continue;
            }

            $schema->create( $table_name, function ( Blueprint $table ) {
                $table->bigIncrements( 'id' );
                $table->string( 'record_key', 191 );
                $table->string( 'language_code', 20 )->default( '' );
                $table->longText( 'payload' );
                $table->longText( 'attachment_ids' )->nullable();
                $table->dateTime( 'created_at' );
                $table->dateTime( 'updated_at' );
                $table->unique( [ 'record_key', 'language_code' ], 'record_lang' );
                $table->index( 'language_code' );
            } );
        }

        self::createMediaRefsTable( $schema );
    }

    /**
     * Create the media_refs table if it does not exist.
     */
    private static function createMediaRefsTable( \Illuminate\Database\Schema\Builder $schema ): void {
        $instance   = new MediaRef();
        $table_name = $instance->getTable();

        if ( $schema->hasTable( $table_name ) ) {
            return;
        }

        $schema->create( $table_name, function ( Blueprint $table ) {
            $table->bigIncrements( 'id' );
            $table->string( 'source_table', 191 );
            $table->string( 'source_key', 191 );
            $table->unsignedBigInteger( 'attachment_id' );
            $table->dateTime( 'created_at' );
            $table->dateTime( 'updated_at' );
            $table->unique(
                [ 'source_table', 'source_key', 'attachment_id' ],
                'source_attachment'
            );
            $table->index( 'attachment_id' );
        } );
    }

    /**
     * Get the full table name for a given table key (backwards compatibility).
     */
    public static function tableName( string $table_key ): string {
        $model_class = self::modelForKey( $table_key );

        if ( $model_class === null ) {
            return '';
        }

        $instance = new $model_class();

        return $instance->getTable();
    }

    /**
     * Get all full table names.
     *
     * @return array<string>
     */
    public static function allTableNames(): array {
        $names = [];

        foreach ( self::allModelMap() as $model_class ) {
            $instance = new $model_class();
            $names[]  = $instance->getTable();
        }

        return $names;
    }

    /**
     * Drop all BS tables (for cleanup/uninstall).
     */
    public static function dropAllTables(): void {
        $schema = Database::getInstance()->getSchemaBuilder();

        foreach ( self::allModelMap() as $model_class ) {
            $instance = new $model_class();
            $schema->dropIfExists( $instance->getTable() );
        }
    }
}
