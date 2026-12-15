<?php
/**
 * One-time rename of stored data to the bs_ prefix.
 *
 * Older versions saved options as blazing_sun_*, contact-message meta as
 * _ct_*, and wrote ct-* CSS classes into page content. The code now reads
 * only the bs_ names, so existing sites are converted once, before anything
 * reads those values.
 *
 * @package BlazingSun\Theme
 */

declare(strict_types=1);

namespace BlazingSun\Theme;

final class PrefixMigration {

	private const DONE_OPTION = 'bs_prefix_migration_done';

	private const MAX_POSTS = 5000;

	public static function run(): void {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-time bulk key rename; no WordPress API renames keys.
		$options = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'blazing\\_sun\\_%'" );
		foreach ( $options as $old ) {
			$new = 'bs_' . substr( (string) $old, strlen( 'blazing_sun_' ) );
			/* Never overwrite a value the new code has already saved. */
			if ( null === $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $new ) ) ) {
				$wpdb->update( $wpdb->options, array( 'option_name' => $new ), array( 'option_name' => $old ) );
			}
		}

		$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = CONCAT('_bs_', SUBSTRING(meta_key, 5)) WHERE meta_key LIKE '\\_ct\\_%'" );

		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type NOT IN ('revision', 'customize_changeset') LIMIT %d",
				'%ct-%',
				self::MAX_POSTS
			)
		);
		foreach ( $posts as $post ) {
			$content = self::rename_classes( (string) $post->post_content );
			if ( $content !== $post->post_content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => (int) $post->ID ) );
				clean_post_cache( (int) $post->ID );
			}
		}
		// phpcs:enable

		wp_cache_flush();
		update_option( self::DONE_OPTION, '1' );
	}

	/**
	 * Old "ct-" class prefix to "bs-", without touching words such as "object-fit".
	 */
	public static function rename_classes( string $content ): string {
		return (string) preg_replace( '/(?<![A-Za-z0-9_])ct-(?=[a-z])/', 'bs-', $content );
	}
}
