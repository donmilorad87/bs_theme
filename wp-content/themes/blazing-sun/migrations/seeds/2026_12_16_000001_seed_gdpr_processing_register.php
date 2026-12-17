<?php
/**
 * Fills the Art. 30 processing register with what the site itself does
 * (accounts, content, contact form, consent log, server logs, emails),
 * when the register is still empty.
 *
 * @package BlazingSun
 */

use BlazingSun\Database\Migrations\Migration;
use BlazingSun\Gdpr\ProcessingRegister;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return new class() extends Migration {

	public function up(): void {
		( new ProcessingRegister() )->seed();
	}

	public function down(): void {
		// Rows may have been edited by the owner since; they are kept.
	}
};
