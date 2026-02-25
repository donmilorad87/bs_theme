<?php
/**
 * Model for the BS media_refs table.
 *
 * Schema:
 *   id, source_table, source_key, attachment_id, created_at, updated_at
 *
 * @package BSCustom\Models
 */

namespace BSCustom\Models;

use Dbout\WpOrm\Orm\AbstractModel;
use Illuminate\Database\Eloquent\Builder;

class MediaRef extends AbstractModel
{
    public const COL_ID            = 'id';
    public const COL_SOURCE_TABLE  = 'source_table';
    public const COL_SOURCE_KEY    = 'source_key';
    public const COL_ATTACHMENT_ID = 'attachment_id';

    protected $table      = 'bs_media_refs';
    protected $primaryKey = self::COL_ID;

    public $incrementing = true;

    protected $fillable = [
        self::COL_SOURCE_TABLE,
        self::COL_SOURCE_KEY,
        self::COL_ATTACHMENT_ID,
    ];

    protected $casts = [
        self::COL_ID            => 'integer',
        self::COL_ATTACHMENT_ID => 'integer',
        'created_at'            => 'datetime',
        'updated_at'            => 'datetime',
    ];

    /* ── Scopes ──────────────────────────────────────────────────────── */

    /**
     * Scope: filter by source (table + key).
     */
    public function scopeBySource( Builder $query, string $table, string $key ): Builder {
        return $query
            ->where( self::COL_SOURCE_TABLE, $table )
            ->where( self::COL_SOURCE_KEY, $key );
    }

    /**
     * Scope: filter by attachment_id.
     */
    public function scopeByAttachment( Builder $query, int $attachment_id ): Builder {
        return $query->where( self::COL_ATTACHMENT_ID, $attachment_id );
    }

    /* ── Convenience Methods ─────────────────────────────────────────── */

    /**
     * Get attachment IDs for a specific source row.
     *
     * @return array<int>
     */
    public static function attachmentIdsForSource( string $table, string $key ): array {
        return static::query()
            ->where( self::COL_SOURCE_TABLE, $table )
            ->where( self::COL_SOURCE_KEY, $key )
            ->pluck( self::COL_ATTACHMENT_ID )
            ->map( 'intval' )
            ->all();
    }

    /**
     * Get normalized source list for one attachment.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function sourcesForAttachment( int $attachment_id ): \Illuminate\Database\Eloquent\Collection {
        return static::query()
            ->where( self::COL_ATTACHMENT_ID, $attachment_id )
            ->orderBy( self::COL_SOURCE_TABLE )
            ->orderBy( self::COL_SOURCE_KEY )
            ->get();
    }

    /**
     * Sync media refs for one source: delete old, insert new.
     *
     * @param string    $table         Source table name.
     * @param string    $key           Source record key.
     * @param array<int> $attachment_ids New attachment IDs.
     */
    public static function syncForSource( string $table, string $key, array $attachment_ids ): void {
        $now = current_time( 'mysql', true );

        static::query()
            ->where( self::COL_SOURCE_TABLE, $table )
            ->where( self::COL_SOURCE_KEY, $key )
            ->delete();

        $rows = [];
        foreach ( $attachment_ids as $aid ) {
            $rows[] = [
                self::COL_SOURCE_TABLE  => $table,
                self::COL_SOURCE_KEY    => $key,
                self::COL_ATTACHMENT_ID => (int) $aid,
                'created_at'            => $now,
                'updated_at'            => $now,
            ];
        }

        if ( $rows !== [] ) {
            static::insert( $rows );
        }
    }

    /**
     * Purge all references for a given attachment (used on attachment delete).
     */
    public static function purgeByAttachment( int $attachment_id ): int {
        return static::query()
            ->where( self::COL_ATTACHMENT_ID, $attachment_id )
            ->delete();
    }

    /**
     * Get distinct attachment IDs from all refs except the 'images' source table.
     *
     * @return array<int>
     */
    public static function distinctAttachmentIdsExcluding( string $excluded_table = 'images' ): array {
        return static::query()
            ->where( self::COL_SOURCE_TABLE, '<>', $excluded_table )
            ->distinct()
            ->pluck( self::COL_ATTACHMENT_ID )
            ->map( 'intval' )
            ->all();
    }
}
