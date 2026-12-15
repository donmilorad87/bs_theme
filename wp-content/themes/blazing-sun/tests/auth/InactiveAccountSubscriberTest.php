<?php

namespace BlazingSun\Tests\Auth;

use BlazingSun\Theme\Auth\InactiveAccountSubscriber;

/**
 * wp-login.php must refuse accounts that have not confirmed their email,
 * the same way the REST login endpoint does.
 */
class InactiveAccountSubscriberTest extends AuthTestCase {

	private function user_with_active_flag( string $flag ): \WP_User {
		$user     = new \WP_User();
		$user->ID = 77;
		\update_user_meta( 77, 'bs_account_active', $flag );
		return $user;
	}

	public function test_hooks_after_the_core_password_check(): void {
		$hooks = ( new InactiveAccountSubscriber() )->get_subscribed_hooks();

		$this->assertGreaterThan( 20, $hooks['authenticate'][1] );
	}

	public function test_inactive_account_is_refused(): void {
		$result = ( new InactiveAccountSubscriber() )->block_inactive( $this->user_with_active_flag( '0' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( InactiveAccountSubscriber::ERROR_CODE, $result->get_error_code() );
	}

	public function test_active_account_passes(): void {
		$user = $this->user_with_active_flag( '1' );

		$this->assertSame( $user, ( new InactiveAccountSubscriber() )->block_inactive( $user ) );
	}

	public function test_failed_login_is_left_untouched(): void {
		$error = new \WP_Error( 'incorrect_password', 'Wrong password.' );

		$this->assertSame( $error, ( new InactiveAccountSubscriber() )->block_inactive( $error ) );
		$this->assertNull( ( new InactiveAccountSubscriber() )->block_inactive( null ) );
	}
}
