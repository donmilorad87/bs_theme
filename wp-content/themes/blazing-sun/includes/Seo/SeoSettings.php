<?php
/**
 * SeoSettings — backward-compatible facade.
 *
 * The original 3,016-line god class has been decomposed into:
 *   - BlazingSun\Seo\Admin\*AjaxController       (one per topical tab)
 *   - BlazingSun\Seo\Admin\AjaxRequestParser     (shared verify/parse/input)
 *   - BlazingSun\Seo\Hreflang\*                  (language + post + URL + table services)
 *   - BlazingSun\Seo\Language\*                  (taxonomy / post / author / tag resolvers)
 *   - BlazingSun\Seo\Sitemap\*                   (noindex query + tree builders)
 *
 * Hook registration still runs via `new SeoSettings()` in functions.php +
 * `add_action('wp_ajax_X', [$seo, 'X'])`. Each public method below is a
 * one-line delegation to the container-resolved controller.
 *
 * Preserves three static helpers (get_redirects, remove_redirect, compute_score)
 * that external classes (RedirectManager, DashboardAjaxController, RedirectsAjaxController)
 * still call directly.
 *
 * @package BlazingSun\Seo
 */

declare(strict_types=1);

namespace BlazingSun\Seo;

use BlazingSun\Seo\Admin\BreadcrumbsAjaxController;
use BlazingSun\Seo\Admin\DashboardAjaxController;
use BlazingSun\Seo\Admin\GlobalAjaxController;
use BlazingSun\Seo\Admin\HreflangAjaxController;
use BlazingSun\Seo\Admin\LlmsAjaxController;
use BlazingSun\Seo\Admin\RedirectsAjaxController;
use BlazingSun\Seo\Admin\RobotsTxtAjaxController;
use BlazingSun\Seo\Admin\SitemapAjaxController;
use BlazingSun\Seo\Admin\SitemapPrioritiesAjaxController;
use BlazingSun\Seo\Admin\SocialAjaxController;
use WP_Post;

final class SeoSettings {

	public const MAX_REDIRECTS = 500;

	/* ═══ Global ═══════════════════════════════════════════ */

	public function bs_admin_save_seo_global(): void {
		bs_container()->get( GlobalAjaxController::class )->save();
	}

	public function bs_admin_load_seo_global(): void {
		bs_container()->get( GlobalAjaxController::class )->load();
	}

	/* ═══ Social ═══════════════════════════════════════════ */

	public function bs_admin_save_seo_social(): void {
		bs_container()->get( SocialAjaxController::class )->save_defaults();
	}

	public function bs_admin_save_seo_social_icons(): void {
		bs_container()->get( SocialAjaxController::class )->save_icons();
	}

	public function bs_admin_save_seo_contact_point(): void {
		bs_container()->get( SocialAjaxController::class )->save_contact_point();
	}

	/* ═══ Sitemap ══════════════════════════════════════════ */

	public function bs_admin_save_seo_sitemap(): void {
		bs_container()->get( SitemapAjaxController::class )->save_settings();
	}

	public function bs_admin_get_sitemap_tree_types(): void {
		bs_container()->get( SitemapAjaxController::class )->tree_types();
	}

	public function bs_admin_get_sitemap_tree_items(): void {
		bs_container()->get( SitemapAjaxController::class )->tree_items();
	}

	public function bs_admin_get_sitemap_lang_counts(): void {
		bs_container()->get( SitemapAjaxController::class )->lang_counts();
	}

	public function bs_admin_save_sitemap_order(): void {
		bs_container()->get( SitemapAjaxController::class )->save_order();
	}

	public function bs_admin_save_sitemap_item(): void {
		bs_container()->get( SitemapAjaxController::class )->save_item();
	}

	public function bs_admin_regenerate_sitemap(): void {
		bs_container()->get( SitemapAjaxController::class )->regenerate();
	}

	public function bs_admin_get_sitemap_priorities(): void {
		bs_container()->get( SitemapPrioritiesAjaxController::class )->get_list();
	}

	public function bs_admin_save_sitemap_priorities(): void {
		bs_container()->get( SitemapPrioritiesAjaxController::class )->save_bulk();
	}

	/* ═══ LLMs + Robots ═══════════════════════════════════ */

	public function bs_admin_save_seo_llms(): void {
		bs_container()->get( LlmsAjaxController::class )->save();
	}

	public function bs_admin_generate_llms_txt(): void {
		bs_container()->get( LlmsAjaxController::class )->regenerate();
	}

	public function bs_admin_save_seo_robots_txt(): void {
		bs_container()->get( RobotsTxtAjaxController::class )->save();
	}

	public function bs_admin_load_seo_robots_txt(): void {
		bs_container()->get( RobotsTxtAjaxController::class )->load();
	}

	/* ═══ Redirects ═══════════════════════════════════════ */

	public function bs_admin_save_seo_redirect(): void {
		bs_container()->get( RedirectsAjaxController::class )->save();
	}

	public function bs_admin_load_seo_redirects(): void {
		bs_container()->get( RedirectsAjaxController::class )->load();
	}

	/* ═══ Breadcrumbs ═════════════════════════════════════ */

	public function bs_admin_save_seo_breadcrumbs(): void {
		bs_container()->get( BreadcrumbsAjaxController::class )->save();
	}

	/* ═══ Hreflang ════════════════════════════════════════ */

	public function bs_admin_get_seo_hreflang_table(): void {
		bs_container()->get( HreflangAjaxController::class )->get_table();
	}

	public function bs_admin_save_seo_hreflang_table(): void {
		bs_container()->get( HreflangAjaxController::class )->save_table();
	}

	public function bs_admin_get_seo_hreflang_candidates(): void {
		bs_container()->get( HreflangAjaxController::class )->get_candidates();
	}

	/* ═══ Dashboard ═══════════════════════════════════════ */

	public function bs_admin_get_seo_dashboard(): void {
		bs_container()->get( DashboardAjaxController::class )->get();
	}

	public function bs_admin_bulk_analyze_seo(): void {
		bs_container()->get( DashboardAjaxController::class )->bulk_analyze();
	}

	public function bs_admin_ping_search_engines(): void {
		bs_container()->get( DashboardAjaxController::class )->ping_search_engines();
	}

	/* ═══ Static helpers used by external classes ═════════ */

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_redirects(): array {
		$raw     = get_option( 'bs_seo_redirects', '[]' );
		$decoded = json_decode( is_string( $raw ) ? $raw : '[]', true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @param array<int, array<string, mixed>> $redirects
	 * @return array<int, array<string, mixed>>
	 */
	public static function remove_redirect( array $redirects, string $from ): array {
		$filtered = array();
		$count    = 0;
		foreach ( $redirects as $redirect ) {
			if ( $count >= self::MAX_REDIRECTS + 1 ) {
				break;
			}
			++$count;
			if ( isset( $redirect['from'] ) && $redirect['from'] === $from ) {
				continue;
			}
			$filtered[] = $redirect;
		}
		return $filtered;
	}

	public static function compute_score( WP_Post $post ): int {
		$seo_title = (string) get_post_meta( $post->ID, 'bs_seo_title', true );
		$seo_desc  = (string) get_post_meta( $post->ID, 'bs_seo_description', true );
		$focus_kw  = (string) get_post_meta( $post->ID, 'bs_seo_focus_keyword', true );
		$content   = (string) $post->post_content;
		$title     = (string) $post->post_title;

		$effective_title = '' !== $seo_title ? $seo_title : $title;
		$title_len       = mb_strlen( $effective_title );
		$desc_len        = mb_strlen( $seo_desc );
		$word_count      = str_word_count( wp_strip_all_tags( $content ) );

		$score = 0;
		if ( '' !== $seo_title ) {
			$score += 10;
		}
		if ( $title_len >= 30 && $title_len <= 60 ) {
			$score += 10;
		}
		if ( '' !== $seo_desc ) {
			$score += 10;
		}
		if ( $desc_len >= 120 && $desc_len <= 160 ) {
			$score += 10;
		}
		if ( '' !== $focus_kw ) {
			$score += 10;
		}
		if ( '' !== $focus_kw && false !== mb_stripos( $effective_title, $focus_kw ) ) {
			$score += 10;
		}
		if ( '' !== $focus_kw && '' !== $seo_desc && false !== mb_stripos( $seo_desc, $focus_kw ) ) {
			$score += 10;
		}
		if ( $word_count >= 300 ) {
			$score += 10;
		}
		if ( has_post_thumbnail( $post->ID ) ) {
			$score += 10;
		}
		if ( '' !== $focus_kw && false !== mb_stripos( $content, $focus_kw ) ) {
			$score += 10;
		}

		return min( $score, 100 );
	}
}
