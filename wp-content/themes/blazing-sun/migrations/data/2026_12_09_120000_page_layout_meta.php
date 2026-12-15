<?php
/**
 * Page layout settings: the old on/off meta (bs_sidebar_left, bs_sidebar_right,
 * bs_page_full_width) become the new ones (bs_layout_*: as the global setting /
 * show / hide, content source, full width). See LayoutRules::from_legacy().
 *
 * @package BlazingSun
 */

use BlazingSun\Database\Migrations\Migration;
use BlazingSun\Sidebar\LayoutRules;
use BlazingSun\Sidebar\SidebarMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return new class() extends Migration {

	private const OLD_KEYS = array( 'bs_sidebar_left', 'bs_sidebar_right', 'bs_page_full_width' );

	public function up(): void {
		foreach ( $this->posts_with( self::OLD_KEYS ) as $post_id ) {
			$old = array();
			foreach ( self::OLD_KEYS as $key ) {
				$old[ $key ] = (string) get_post_meta( $post_id, $key, true );
			}
			$this->write( $post_id, LayoutRules::from_legacy( $old, $this->own_content_sides( $post_id ) ), self::OLD_KEYS );
		}
	}

	public function down(): void {
		$new_keys = array_keys( SidebarMeta::KEYS );
		foreach ( $this->posts_with( $new_keys ) as $post_id ) {
			$new = array();
			foreach ( $new_keys as $key ) {
				$new[ $key ] = (string) get_post_meta( $post_id, $key, true );
			}
			$this->write( $post_id, LayoutRules::to_legacy( $new ), $new_keys );
		}
	}

	/**
	 * Stores the non-empty values and removes the replaced keys.
	 *
	 * @param array<string,string> $values   New values.
	 * @param string[]             $replaced Keys to remove.
	 */
	private function write( int $post_id, array $values, array $replaced ): void {
		foreach ( $replaced as $key ) {
			delete_post_meta( $post_id, $key );
		}
		foreach ( $values as $key => $value ) {
			if ( '' !== $value ) {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	/**
	 * @param string[] $keys Meta keys.
	 * @return int[]
	 */
	private function posts_with( array $keys ): array {
		global $wpdb;
		$ids = array();
		foreach ( $keys as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off migration.
			$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ) ) );
		}

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Sides the page has a "BS Sidebar Content" block for.
	 *
	 * @return string[]
	 */
	private function own_content_sides( int $post_id ): array {
		$sides = array();
		foreach ( parse_blocks( (string) get_post_field( 'post_content', $post_id ) ) as $block ) {
			if ( 'blazing-sun/sidebar-content' === ( $block['blockName'] ?? '' ) ) {
				$sides[] = (string) ( $block['attrs']['position'] ?? 'left' );
			}
		}

		return $sides;
	}
};
