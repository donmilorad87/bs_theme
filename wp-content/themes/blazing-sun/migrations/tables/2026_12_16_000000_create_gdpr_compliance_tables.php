<?php
/**
 * GDPR v1: adds the proof columns to the consent log (action, categories,
 * policy version, banner hash, locale, page, user agent; user id and IP
 * may be empty after erasure) and creates the requests, request events,
 * processing register, breach log, policies and acceptances tables.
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
		GdprSchema::install();
	}

	public function down(): void {
		// The consent log keeps its new columns: dropping them would destroy proof of consent.
		GdprSchema::drop();
	}
};
