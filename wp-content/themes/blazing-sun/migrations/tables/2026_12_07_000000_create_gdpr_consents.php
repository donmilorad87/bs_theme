<?php
/**
 * Creates the consent log table. Switching GDPR on in General settings
 * creates it too, so running this afterwards changes nothing.
 *
 * @package BlazingSun
 */

use BlazingSun\Database\Migrations\Migration;
use BlazingSun\Gdpr\ConsentLog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return new class() extends Migration {

	public function up(): void {
		( new ConsentLog() )->create_table();
	}

	public function down(): void {
		( new ConsentLog() )->drop_table();
	}
};
