<?php
/**
 * Creates the public "Privacy request" page holding the [bs_privacy_request]
 * form, where people without an account send data-subject requests.
 *
 * @package BlazingSun
 */

use BlazingSun\Database\Migrations\Migration;
use BlazingSun\Gdpr\GdprSchema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return new class() extends Migration {

	public function up(): void {
		if ( 0 === GdprSchema::ensure_request_page() ) {
			throw new RuntimeException( 'The privacy request page could not be created.' );
		}
	}

	public function down(): void {
		$page = (int) get_option( GdprSchema::REQUEST_PAGE_OPTION, 0 );
		if ( $page > 0 ) {
			wp_trash_post( $page );
		}
		delete_option( GdprSchema::REQUEST_PAGE_OPTION );
	}
};
