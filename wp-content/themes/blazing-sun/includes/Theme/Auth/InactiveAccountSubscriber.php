<?php
/**
 * Blocks sign-in for accounts that have not confirmed their email.
 *
 * The REST login endpoint checks `bs_account_active` itself, but
 * wp-login.php and every other WordPress sign-in path do not. Hooking
 * `authenticate` closes all of them at once.
 *
 * @package BlazingSun\Theme\Auth
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Auth;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Error;
use WP_User;

final class InactiveAccountSubscriber implements HookSubscriberInterface {

	public const ERROR_CODE = 'bs_account_inactive';

	public function get_subscribed_hooks(): array {
		/* Priority 30: after core has checked the password (20), so the
		 * error never reveals an account's state to someone without it. */
		return array(
			'authenticate' => array( 'block_inactive', 30, 1 ),
		);
	}

	/**
	 * @param mixed $user WP_User when the credentials were correct, otherwise null or WP_Error.
	 * @return mixed The unchanged value, or WP_Error for an inactive account.
	 */
	public function block_inactive( mixed $user ): mixed {
		if ( ! $user instanceof WP_User ) {
			return $user;
		}

		if ( '0' !== get_user_meta( $user->ID, 'bs_account_active', true ) ) {
			return $user;
		}

		/* With email off no activation code can be sent; the login endpoint activates the account instead. */
		if ( function_exists( 'bs_email_enabled' ) && ! bs_email_enabled() ) {
			return $user;
		}

		return new WP_Error(
			self::ERROR_CODE,
			__( 'Please activate your account. Check your email for the activation code.', 'blazing-sun' )
		);
	}
}
