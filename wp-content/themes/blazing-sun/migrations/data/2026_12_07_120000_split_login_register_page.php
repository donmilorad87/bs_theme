<?php
/**
 * The "Login Register" page became three pages: login, register, forgot-password.
 *
 * @package BlazingSun
 */

use BlazingSun\Database\Migrations\Migration;
use BlazingSun\Theme\Admin\AuthPagesManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return new class() extends Migration {

	public function up(): void {
		if ( function_exists( 'bs_user_management_enabled' ) && ! bs_user_management_enabled() ) {
			return;
		}
		( new AuthPagesManager() )->ensure();
	}

	public function down(): void {
		// Nothing to undo: the old combined template no longer exists.
	}
};
