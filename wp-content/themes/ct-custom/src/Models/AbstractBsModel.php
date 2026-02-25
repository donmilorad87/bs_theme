<?php
/**
 * Base model for standard BS theme data tables.
 *
 * All 25 standard BS tables share an identical schema:
 *   id, record_key, language_code, payload, attachment_ids, created_at, updated_at
 *
 * This base class provides common scopes, accessors, and constants
 * so each concrete model is a thin one-liner defining only $table.
 *
 * @package BSCustom\Models
 */

namespace BSCustom\Models;

use Dbout\WpOrm\Orm\AbstractModel;
use Illuminate\Database\Eloquent\Builder;

abstract class AbstractBsModel extends AbstractModel
{
    public const COL_ID              = 'id';
    public const COL_RECORD_KEY     = 'record_key';
    public const COL_LANGUAGE_CODE  = 'language_code';
    public const COL_PAYLOAD        = 'payload';
    public const COL_ATTACHMENT_IDS = 'attachment_ids';

    protected $primaryKey = self::COL_ID;

    public $incrementing = true;

    protected $fillable = [
        self::COL_RECORD_KEY,
        self::COL_LANGUAGE_CODE,
        self::COL_PAYLOAD,
        self::COL_ATTACHMENT_IDS,
    ];

    protected $casts = [
        self::COL_ID         => 'integer',
        'created_at'         => 'datetime',
        'updated_at'         => 'datetime',
    ];

    /* ── Scopes ──────────────────────────────────────────────────────── */

    /**
     * Scope to find a row by record_key and optional language_code.
     */
    public function scopeByRecord( Builder $query, string $key, string $lang = '' ): Builder {
        return $query
            ->where( self::COL_RECORD_KEY, $key )
            ->where( self::COL_LANGUAGE_CODE, $lang );
    }

    /**
     * Scope to filter by language_code.
     */
    public function scopeByLanguage( Builder $query, string $lang ): Builder {
        return $query->where( self::COL_LANGUAGE_CODE, $lang );
    }

    /* ── Convenience Finders ─────────────────────────────────────────── */

    /**
     * Find a single row by record_key + language_code.
     */
    public static function findByRecord( string $key, string $lang = '' ): ?static {
        /** @var static|null $row */
        $row = static::query()
            ->where( self::COL_RECORD_KEY, $key )
            ->where( self::COL_LANGUAGE_CODE, $lang )
            ->first();

        return $row;
    }

    /**
     * Upsert a row (insert or update on duplicate record_key + language_code).
     *
     * @param array<string, mixed> $attributes Row data.
     * @return static
     */
    public static function upsertRow( array $attributes ): static {
        assert( isset( $attributes[ self::COL_RECORD_KEY ] ), 'record_key is required' );

        $lang = $attributes[ self::COL_LANGUAGE_CODE ] ?? '';
        $now  = current_time( 'mysql', true );

        $attributes[ self::COL_LANGUAGE_CODE ] = $lang;
        $attributes['updated_at']              = $now;

        $existing = static::findByRecord( $attributes[ self::COL_RECORD_KEY ], $lang );

        if ( $existing !== null ) {
            $existing->update( $attributes );
            return $existing;
        }

        $attributes['created_at'] = $now;

        return static::create( $attributes );
    }

    /**
     * Delete a single logical row by record_key + language_code.
     */
    public static function deleteByRecord( string $key, string $lang = '' ): int {
        return static::query()
            ->where( self::COL_RECORD_KEY, $key )
            ->where( self::COL_LANGUAGE_CODE, $lang )
            ->delete();
    }

    /**
     * Get all rows ordered by record_key, language_code.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function allOrdered(): \Illuminate\Database\Eloquent\Collection {
        return static::query()
            ->orderBy( self::COL_RECORD_KEY )
            ->orderBy( self::COL_LANGUAGE_CODE )
            ->get();
    }

    /**
     * Get the maximum numeric record_key value.
     */
    public static function maxNumericRecordKey(): int {
        $result = static::query()
            ->whereRaw( 'record_key REGEXP \'^[0-9]+$\'' )
            ->max( \Illuminate\Support\Facades\DB::raw( 'CAST(record_key AS UNSIGNED)' ) );

        return (int) $result;
    }

    /* ── Payload Helpers ─────────────────────────────────────────────── */

    /**
     * Decode the JSON payload column.
     *
     * @return array<string, mixed>
     */
    public function decodedPayload(): array {
        $raw = $this->getAttribute( self::COL_PAYLOAD );

        if ( ! is_string( $raw ) || $raw === '' ) {
            return [];
        }

        $decoded = json_decode( $raw, true );

        return is_array( $decoded ) ? $decoded : [];
    }

    /**
     * Decode the attachment_ids column.
     *
     * @return array<int>
     */
    public function decodedAttachmentIds(): array {
        $raw = $this->getAttribute( self::COL_ATTACHMENT_IDS );

        if ( ! is_string( $raw ) || $raw === '' ) {
            return [];
        }

        $decoded = json_decode( $raw, true );

        return is_array( $decoded ) ? array_map( 'intval', $decoded ) : [];
    }
}
