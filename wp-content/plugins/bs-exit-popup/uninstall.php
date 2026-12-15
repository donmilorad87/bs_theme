<?php
/**
 * Uninstall: deletes the popups, the settings and the per-page choices.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

use BlazingSun\ExitPopup\Service\PopupService;
use BlazingSun\ExitPopup\Service\Settings;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

// Bounded: 50 batches of 100 popups.
for ( $bs_exit_popup_batch = 0; $bs_exit_popup_batch < 50; $bs_exit_popup_batch++ ) {
	$bs_exit_popup_ids = get_posts(
		array(
			'post_type'        => PopupService::POST_TYPE,
			'post_status'      => 'any',
			'posts_per_page'   => 100,
			'fields'           => 'ids',
			'suppress_filters' => false,
		)
	);
	if ( array() === $bs_exit_popup_ids ) {
		break;
	}
	foreach ( $bs_exit_popup_ids as $bs_exit_popup_id ) {
		wp_delete_post( (int) $bs_exit_popup_id, true );
	}
}

delete_option( Settings::OPTION );
delete_post_meta_by_key( Settings::META_POPUP );
