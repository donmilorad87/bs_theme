<?php
/**
 * Image Auto-Converter - Converts uploads to WebP/AVIF, keeps smallest.
 *
 * Hooks into wp_generate_attachment_metadata to convert the full-size image
 * and all WordPress-generated thumbnails. The smallest file wins; losers
 * are deleted. Animated GIFs are detected and skipped.
 *
 * @package BS_Custom
 */

namespace BSCustom\Optimization;

class ImageAutoConverter {

    const ENABLED_OPTION      = 'bs_image_autoconvert_enabled';
    const WEBP_QUALITY_OPTION = 'bs_image_webp_quality';
    const AVIF_QUALITY_OPTION = 'bs_image_avif_quality';

    const ALLOWED_MIMES  = array( 'image/jpeg', 'image/png', 'image/gif' );
    const MAX_THUMBNAILS = 50;

    /**
     * Register hooks if the feature is enabled.
     */
    public static function boot() {
        assert( function_exists( 'add_filter' ), 'WordPress must be loaded' );
        assert( function_exists( 'get_option' ), 'get_option must exist' );

        if ( ! self::is_enabled() ) {
            return;
        }

        add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_generate_metadata' ), 10, 2 );
        add_filter( 'upload_mimes', array( __CLASS__, 'add_modern_mimes' ) );
    }

    /**
     * Check if auto-conversion is enabled.
     */
    public static function is_enabled(): bool {
        return '1' === get_option( self::ENABLED_OPTION, '0' );
    }

    /**
     * Add webp and avif to allowed upload MIME types.
     *
     * @param array $mimes Existing allowed MIME types.
     * @return array Modified MIME types.
     */
    public static function add_modern_mimes( array $mimes ): array {
        assert( is_array( $mimes ), 'Mimes must be an array' );

        $mimes['webp'] = 'image/webp';
        $mimes['avif'] = 'image/avif';

        assert( isset( $mimes['webp'] ), 'WebP mime must be set' );
        return $mimes;
    }

    /**
     * Main hook: convert full image + thumbnails after WP generates metadata.
     *
     * @param array $metadata  Attachment metadata from WP.
     * @param int   $attachment_id Post ID of the attachment.
     * @return array Modified metadata with updated file paths and MIME types.
     */
    public static function on_generate_metadata( array $metadata, int $attachment_id ): array {
        assert( is_array( $metadata ), 'Metadata must be an array' );
        assert( $attachment_id > 0, 'Attachment ID must be positive' );

        $mime = get_post_mime_type( $attachment_id );
        if ( ! in_array( $mime, self::ALLOWED_MIMES, true ) ) {
            return $metadata;
        }

        $upload_dir = wp_upload_dir();
        if ( empty( $upload_dir['basedir'] ) || empty( $metadata['file'] ) ) {
            return $metadata;
        }

        $base_dir  = $upload_dir['basedir'];
        $full_path = $base_dir . '/' . $metadata['file'];

        if ( ! is_readable( $full_path ) ) {
            return $metadata;
        }

        $webp_q = self::get_webp_quality();
        $avif_q = self::get_avif_quality();

        // --- Convert full-size image ---
        $result = self::convert_single_file( $full_path, $webp_q, $avif_q );
        if ( ! empty( $result ) ) {
            $dir_part   = dirname( $metadata['file'] );
            $new_name   = basename( $result['path'] );
            $new_rel    = ( '.' === $dir_part ) ? $new_name : $dir_part . '/' . $new_name;

            $metadata['file'] = $new_rel;

            wp_update_post( array(
                'ID'             => $attachment_id,
                'post_mime_type' => $result['mime'],
            ) );
            update_post_meta( $attachment_id, '_wp_attached_file', $new_rel );
        }

        // --- Convert each thumbnail ---
        if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
            $thumb_dir = dirname( $full_path );
            $count     = 0;

            foreach ( $metadata['sizes'] as $size_key => $size_data ) {
                if ( $count >= self::MAX_THUMBNAILS ) {
                    break;
                }
                $count++;

                if ( empty( $size_data['file'] ) ) {
                    continue;
                }

                $thumb_path = $thumb_dir . '/' . $size_data['file'];
                if ( ! is_readable( $thumb_path ) ) {
                    continue;
                }

                $thumb_result = self::convert_single_file( $thumb_path, $webp_q, $avif_q );
                if ( ! empty( $thumb_result ) ) {
                    $metadata['sizes'][ $size_key ]['file']      = basename( $thumb_result['path'] );
                    $metadata['sizes'][ $size_key ]['mime-type']  = $thumb_result['mime'];
                }
            }
        }

        return $metadata;
    }

    /**
     * Convert a single file to WebP and AVIF, keep the smallest.
     *
     * @param string $path   Absolute path to the source image.
     * @param int    $webp_q WebP quality (1-100).
     * @param int    $avif_q AVIF quality (1-100).
     * @return array Winner info ['path', 'mime', 'ext'] or empty array on failure.
     */
    public static function convert_single_file( string $path, int $webp_q, int $avif_q ): array {
        assert( is_string( $path ) && strlen( $path ) > 0, 'Path must be non-empty string' );
        assert( $webp_q >= 1 && $webp_q <= 100, 'WebP quality must be 1-100' );

        if ( self::is_animated_gif( $path ) ) {
            return array();
        }

        $webp_path = self::create_variant( $path, 'webp', $webp_q );
        $avif_path = self::create_variant( $path, 'avif', $avif_q );

        $winner = self::pick_smallest( $path, $webp_path, $avif_path );

        $candidates = array_filter( array( $path, $webp_path, $avif_path ) );
        self::cleanup_losers( $candidates, $winner['path'] );

        return $winner;
    }

    /**
     * Create a WebP or AVIF variant of the source image using GD.
     *
     * @param string $source  Absolute path to source image.
     * @param string $format  Target format: 'webp' or 'avif'.
     * @param int    $quality Encoding quality (1-100).
     * @return string|false Output path on success, false on failure.
     */
    public static function create_variant( string $source, string $format, int $quality ) {
        assert( in_array( $format, array( 'webp', 'avif' ), true ), 'Format must be webp or avif' );
        assert( $quality >= 1 && $quality <= 100, 'Quality must be 1-100' );

        if ( 'avif' === $format && ! function_exists( 'imageavif' ) ) {
            return false;
        }

        $gd = self::load_gd_image( $source );
        if ( false === $gd ) {
            return false;
        }

        $out_path = self::change_extension( $source, $format );

        if ( 'webp' === $format ) {
            $ok = imagewebp( $gd, $out_path, $quality );
        } else {
            $ok = imageavif( $gd, $out_path, $quality );
        }

        unset( $gd );

        if ( ! $ok || ! is_readable( $out_path ) ) {
            if ( is_file( $out_path ) ) {
                @unlink( $out_path );
            }
            return false;
        }

        return $out_path;
    }

    /**
     * Load an image file into a GD resource. Preserves PNG alpha.
     *
     * @param string $path Absolute path to image.
     * @return \GdImage|false GD image or false on failure.
     */
    public static function load_gd_image( string $path ) {
        assert( is_string( $path ) && strlen( $path ) > 0, 'Path must be non-empty string' );

        $info = @getimagesize( $path );
        if ( ! is_array( $info ) ) {
            return false;
        }

        $type = $info[2];

        switch ( $type ) {
            case IMAGETYPE_JPEG:
                $gd = @imagecreatefromjpeg( $path );
                break;
            case IMAGETYPE_PNG:
                $gd = @imagecreatefrompng( $path );
                if ( false !== $gd ) {
                    imagealphablending( $gd, false );
                    imagesavealpha( $gd, true );
                }
                break;
            case IMAGETYPE_GIF:
                $gd = @imagecreatefromgif( $path );
                break;
            default:
                return false;
        }

        return ( false !== $gd ) ? $gd : false;
    }

    /**
     * Compare file sizes and return info about the smallest file.
     *
     * @param string       $original Original file path.
     * @param string|false $webp     WebP variant path or false.
     * @param string|false $avif     AVIF variant path or false.
     * @return array Winner info ['path', 'mime', 'ext'].
     */
    public static function pick_smallest( string $original, $webp, $avif ): array {
        assert( is_string( $original ), 'Original path must be a string' );

        $candidates = array();

        $orig_size = @filesize( $original );
        if ( false !== $orig_size ) {
            $info = @getimagesize( $original );
            $mime = is_array( $info ) ? image_type_to_mime_type( $info[2] ) : 'application/octet-stream';
            $candidates[] = array(
                'path' => $original,
                'size' => $orig_size,
                'mime' => $mime,
                'ext'  => pathinfo( $original, PATHINFO_EXTENSION ),
            );
        }

        if ( is_string( $webp ) && is_readable( $webp ) ) {
            $size = @filesize( $webp );
            if ( false !== $size ) {
                $candidates[] = array(
                    'path' => $webp,
                    'size' => $size,
                    'mime' => 'image/webp',
                    'ext'  => 'webp',
                );
            }
        }

        if ( is_string( $avif ) && is_readable( $avif ) ) {
            $size = @filesize( $avif );
            if ( false !== $size ) {
                $candidates[] = array(
                    'path' => $avif,
                    'size' => $size,
                    'mime' => 'image/avif',
                    'ext'  => 'avif',
                );
            }
        }

        if ( empty( $candidates ) ) {
            return array(
                'path' => $original,
                'mime' => 'application/octet-stream',
                'ext'  => pathinfo( $original, PATHINFO_EXTENSION ),
            );
        }

        $winner = $candidates[0];
        $max    = count( $candidates );
        for ( $i = 1; $i < $max; $i++ ) {
            if ( $candidates[ $i ]['size'] < $winner['size'] ) {
                $winner = $candidates[ $i ];
            }
        }

        assert( ! empty( $winner['path'] ), 'Winner path must not be empty' );

        return array(
            'path' => $winner['path'],
            'mime' => $winner['mime'],
            'ext'  => $winner['ext'],
        );
    }

    /**
     * Delete all candidate files except the winner.
     *
     * @param array  $candidates All file paths (original + variants).
     * @param string $winner     Path of the winning file to keep.
     * @return int Number of files deleted.
     */
    public static function cleanup_losers( array $candidates, string $winner ): int {
        assert( is_string( $winner ), 'Winner must be a string' );

        $deleted = 0;
        $max     = count( $candidates );
        for ( $i = 0; $i < $max; $i++ ) {
            if ( $candidates[ $i ] === $winner ) {
                continue;
            }
            if ( is_string( $candidates[ $i ] ) && is_file( $candidates[ $i ] ) ) {
                @unlink( $candidates[ $i ] );
                $deleted++;
            }
        }

        assert( $deleted >= 0, 'Deleted count must be non-negative' );
        return $deleted;
    }

    /**
     * Detect if a GIF file is animated (contains multiple frames).
     *
     * Scans raw bytes for multiple GIF graphic control extension blocks.
     *
     * @param string $path Absolute path to the file.
     * @return bool True if the GIF is animated.
     */
    public static function is_animated_gif( string $path ): bool {
        assert( is_string( $path ), 'Path must be a string' );

        if ( ! is_readable( $path ) ) {
            return false;
        }

        $info = @getimagesize( $path );
        if ( ! is_array( $info ) || IMAGETYPE_GIF !== $info[2] ) {
            return false;
        }

        $fh = @fopen( $path, 'rb' );
        if ( ! $fh ) {
            return false;
        }

        $frames = 0;
        $max_bytes = 1024 * 1024; // scan up to 1 MB
        $read = 0;

        while ( ! feof( $fh ) && $read < $max_bytes ) {
            $chunk = fread( $fh, 4096 );
            if ( false === $chunk ) {
                break;
            }
            $read += strlen( $chunk );

            // Count graphic control extension blocks: 0x21 0xF9
            $offset = 0;
            $len    = strlen( $chunk );
            for ( $i = 0; $i < $len - 1; $i++ ) {
                if ( "\x21\xF9" === $chunk[ $i ] . $chunk[ $i + 1 ] ) {
                    $frames++;
                }
                if ( $frames > 1 ) {
                    fclose( $fh );
                    return true;
                }
            }
        }

        fclose( $fh );
        return false;
    }

    /**
     * Replace the file extension of a path.
     *
     * @param string $path Absolute file path.
     * @param string $ext  New extension (without dot).
     * @return string Path with new extension.
     */
    public static function change_extension( string $path, string $ext ): string {
        assert( is_string( $path ) && strlen( $path ) > 0, 'Path must be non-empty' );
        assert( is_string( $ext ) && strlen( $ext ) > 0, 'Extension must be non-empty' );

        $dir  = dirname( $path );
        $name = pathinfo( $path, PATHINFO_FILENAME );

        return $dir . '/' . $name . '.' . $ext;
    }

    /**
     * Get the WebP quality setting, clamped to 1-100.
     */
    public static function get_webp_quality(): int {
        $val = (int) get_option( self::WEBP_QUALITY_OPTION, 82 );
        if ( $val < 1 ) {
            $val = 1;
        }
        if ( $val > 100 ) {
            $val = 100;
        }

        assert( $val >= 1 && $val <= 100, 'WebP quality must be 1-100' );
        return $val;
    }

    /**
     * Get the AVIF quality setting, clamped to 1-100.
     */
    public static function get_avif_quality(): int {
        $val = (int) get_option( self::AVIF_QUALITY_OPTION, 60 );
        if ( $val < 1 ) {
            $val = 1;
        }
        if ( $val > 100 ) {
            $val = 100;
        }

        assert( $val >= 1 && $val <= 100, 'AVIF quality must be 1-100' );
        return $val;
    }
}
