<?php
/**
 * Uninstall: deletes the authors, the settings and the per-page choices.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

use BlazingSun\Authors\Model\Author;
use BlazingSun\Authors\Service\Settings;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

// Bounded: 50 batches of 100 authors.
for ( $bs_authors_batch = 0; $bs_authors_batch < 50; $bs_authors_batch++ ) {
	$bs_authors_ids = get_posts(
		array(
			'post_type'        => Author::POST_TYPE,
			'post_status'      => 'any',
			'posts_per_page'   => 100,
			'fields'           => 'ids',
			'suppress_filters' => false,
		)
	);
	if ( array() === $bs_authors_ids ) {
		break;
	}
	foreach ( $bs_authors_ids as $bs_authors_id ) {
		wp_delete_post( (int) $bs_authors_id, true );
	}
}

delete_option( Settings::OPTION );
delete_post_meta_by_key( Settings::META_AUTHOR );
delete_post_meta_by_key( Settings::META_FACT_CHECKER );
delete_option( 'rewrite_rules' );
