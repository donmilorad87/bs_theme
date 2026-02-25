<?php
/**
 * hreflang Service.
 *
 * Outputs <link rel="alternate" hreflang="xx" href="..."> tags
 * in <head> for pages that belong to a translation group.
 *
 * @package BS_Custom
 */

namespace BSCustom\Multilang;

class HreflangService {

    /** @var int Maximum alternate links to output per page. */
    const MAX_ALTERNATES = 20;

    /**
     * Register the wp_head hook.
     *
     * @return void
     */
    public function init(): void {
        add_action( 'wp_head', array( $this, 'output_hreflang_tags' ), 5 );
    }

    /**
     * Output hreflang link tags for the current singular page.
     *
     * Only fires on singular pages that have a translation_group.
     *
     * @return void
     */
    public function output_hreflang_tags(): void {
        if ( ! is_singular() ) {
            return;
        }

        $post_id = get_queried_object_id();

        assert( is_int( $post_id ), 'Post ID must be an integer' );

        if ( $post_id <= 0 ) {
            return;
        }

        if ( ! function_exists( 'bs_languages_enabled' ) || ! bs_languages_enabled() ) {
            return;
        }

        if ( ! function_exists( 'bs_get_language_manager' ) ) {
            return;
        }

        $mgr        = bs_get_language_manager();
        $default    = $mgr->get_default();
        $default_iso = $default ? $default['iso2'] : 'en';
        $enabled     = $this->get_enabled_language_iso2( $mgr );

        /* Prefer hreflang table overrides when present */
        $override_row = $this->find_hreflang_row_for_post( $post_id, $enabled );
        if ( null !== $override_row ) {
            $alternates = $this->build_alternates_from_row( $override_row, $enabled, $default_iso );
            if ( ! empty( $alternates ) ) {
                $this->output_alternates( $alternates, $default_iso );
                return;
            }
        }

        $group = get_post_meta( $post_id, 'bs_translation_group', true );

        if ( empty( $group ) ) {
            return;
        }

        /* Query all pages sharing this translation group */
        $query_args = array(
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => self::MAX_ALTERNATES,
            'meta_key'       => 'bs_translation_group',
            'meta_value'     => $group,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        );

        $page_ids = get_posts( $query_args );

        assert( is_array( $page_ids ), 'Page IDs must be an array' );

        if ( empty( $page_ids ) ) {
            return;
        }

        $alternates = array();
        $count      = 0;

        foreach ( $page_ids as $pid ) {
            if ( $count >= self::MAX_ALTERNATES ) {
                break;
            }
            $count++;

            $lang = $this->resolve_post_language( $pid, $enabled, $default_iso );

            $url = get_permalink( $pid );

            if ( ! $url ) {
                continue;
            }

            $alternates[ $lang ] = $url;
        }

        if ( count( $alternates ) < 2 ) {
            return;
        }

        $this->output_alternates( $alternates, $default_iso );
    }

    /**
     * Output hreflang alternates with x-default.
     *
     * @param array<string, string> $alternates Hreflang => URL.
     * @param string $default_iso Default language ISO2.
     * @return void
     */
    private function output_alternates( array $alternates, string $default_iso ): void {
        $output_count = 0;

        foreach ( $alternates as $iso2 => $url ) {
            if ( $output_count >= self::MAX_ALTERNATES ) {
                break;
            }
            $output_count++;

            echo '<link rel="alternate" hreflang="' . esc_attr( $iso2 ) . '" href="' . esc_url( $url ) . '" />' . "\n";
        }

        if ( isset( $alternates[ $default_iso ] ) ) {
            echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $alternates[ $default_iso ] ) . '" />' . "\n";
        }
    }

    /**
     * Get enabled language ISO2 codes.
     *
     * @param \BSCustom\Multilang\LanguageManager $mgr Language manager.
     * @return array<int, string>
     */
    private function get_enabled_language_iso2( $mgr ): array {
        $enabled = $mgr->get_enabled();
        $iso2 = array();
        $max  = 50;
        $i    = 0;

        foreach ( $enabled as $lang ) {
            if ( $i >= $max ) {
                break;
            }
            $i++;
            if ( ! empty( $lang['iso2'] ) ) {
                $iso2[] = sanitize_key( $lang['iso2'] );
            }
        }

        $iso2 = array_values( array_unique( array_filter( $iso2 ) ) );

        return ! empty( $iso2 ) ? $iso2 : array( 'en' );
    }

    /**
     * Resolve language for a post with fallbacks.
     *
     * @param int $post_id Post ID.
     * @param array<int, string> $enabled Enabled iso2 list.
     * @param string $default_iso Default language iso2.
     * @return string
     */
    private function resolve_post_language( int $post_id, array $enabled, string $default_iso ): string {
        $lang = get_post_meta( $post_id, 'bs_language', true );
        $lang = is_string( $lang ) ? sanitize_key( $lang ) : '';

        if ( '' !== $lang && in_array( $lang, $enabled, true ) ) {
            return $lang;
        }

        $post = get_post( $post_id );
        if ( $post instanceof \WP_Post ) {
            if ( 'page' === $post->post_type && $post->post_parent ) {
                $parent = get_post( $post->post_parent );
                if ( $parent instanceof \WP_Post ) {
                    $candidate = sanitize_key( $parent->post_name );
                    if ( '' !== $candidate && in_array( $candidate, $enabled, true ) ) {
                        return $candidate;
                    }
                }
            }

            $slug_candidate = sanitize_key( $post->post_name );
            if ( '' !== $slug_candidate && in_array( $slug_candidate, $enabled, true ) ) {
                return $slug_candidate;
            }
        }

        return $default_iso;
    }

    /**
     * Find hreflang table row containing the given post ID.
     *
     * @param int $post_id Post ID.
     * @param array<int, string> $enabled Enabled iso2 list.
     * @return array|null
     */
    private function find_hreflang_row_for_post( int $post_id, array $enabled ): ?array {
        $raw = get_option( 'bs_seo_hreflang_table', '' );
        $rows = array();

        if ( is_string( $raw ) && '' !== $raw ) {
            $decoded = json_decode( $raw, true );
            if ( is_array( $decoded ) && isset( $decoded['rows'] ) && is_array( $decoded['rows'] ) ) {
                $rows = $decoded['rows'];
            }
        } elseif ( is_array( $raw ) && isset( $raw['rows'] ) && is_array( $raw['rows'] ) ) {
            $rows = $raw['rows'];
        }

        if ( empty( $rows ) ) {
            return null;
        }

        $max = 1500;
        $count = 0;
        foreach ( $rows as $row ) {
            if ( $count >= $max ) {
                break;
            }
            $count++;

            if ( empty( $row['cells'] ) || ! is_array( $row['cells'] ) ) {
                continue;
            }

            foreach ( $enabled as $iso2 ) {
                if ( empty( $row['cells'][ $iso2 ] ) || ! is_array( $row['cells'][ $iso2 ] ) ) {
                    continue;
                }
                $cell = $row['cells'][ $iso2 ];
                if ( isset( $cell['post_id'] ) && (int) $cell['post_id'] === $post_id ) {
                    return $row;
                }
            }
        }

        return null;
    }

    /**
     * Build alternate URLs from a hreflang row.
     *
     * @param array $row Hreflang row.
     * @param array<int, string> $enabled Enabled iso2 list.
     * @param string $default_iso Default iso2.
     * @return array<string, string>
     */
    private function build_alternates_from_row( array $row, array $enabled, string $default_iso ): array {
        $alternates = array();

        foreach ( $enabled as $iso2 ) {
            $href = '';
            $hreflang = $iso2;

            if ( isset( $row['cells'][ $iso2 ] ) && is_array( $row['cells'][ $iso2 ] ) ) {
                $cell = $row['cells'][ $iso2 ];
                $custom_url = isset( $cell['custom_url'] ) && is_string( $cell['custom_url'] ) ? trim( $cell['custom_url'] ) : '';
                $custom_lang = isset( $cell['custom_lang'] ) && is_string( $cell['custom_lang'] ) ? trim( $cell['custom_lang'] ) : '';

                if ( '' !== $custom_lang ) {
                    $hreflang = sanitize_key( $custom_lang );
                }

                if ( '' !== $custom_url ) {
                    $href = $custom_url;
                } elseif ( isset( $cell['post_id'] ) && (int) $cell['post_id'] > 0 ) {
                    $href = get_permalink( (int) $cell['post_id'] );
                }
            }

            if ( '' === $href ) {
                $href = ( $iso2 === $default_iso ) ? home_url( '/' ) : home_url( '/' . $iso2 . '/' );
            }

            if ( is_string( $href ) && '' !== $href && '/' === $href[0] ) {
                $href = home_url( $href );
            }

            if ( '' !== $href ) {
                $alternates[ $hreflang ] = $href;
            }
        }

        return $alternates;
    }
}
