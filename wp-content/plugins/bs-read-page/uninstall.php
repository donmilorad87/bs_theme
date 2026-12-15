<?php
/**
 * Uninstall: deletes the generated audio files, drops the table and clears pending jobs.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

use BlazingSun\ReadPage\Database\Migrator;
use BlazingSun\ReadPage\Model\ReadPage;
use BlazingSun\ReadPage\Service\ReadPageService;
use BlazingSun\ReadPage\Service\Settings;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

global $wpdb;

foreach ( ReadPage::all_audio_files() as $bs_read_page_audio_file ) {
	wp_delete_file( trailingslashit( wp_upload_dir()['basedir'] ) . $bs_read_page_audio_file );
}

wp_unschedule_hook( ReadPageService::CRON_HOOK );
delete_option( Settings::OPTION );
delete_post_meta_by_key( Settings::META_INSTRUCTIONS );
( new Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
