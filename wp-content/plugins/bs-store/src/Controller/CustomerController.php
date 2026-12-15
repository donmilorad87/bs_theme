<?php
/**
 * Keeps store customers in step with their WordPress users.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Service\CustomerService;

/**
 * A changed name or email of a user is copied to its customer; a deleted user's customer is marked deleted.
 */
final class CustomerController {

	/**
	 * Constructor.
	 *
	 * @param CustomerService $customers Customer service.
	 */
	public function __construct( private readonly CustomerService $customers ) {}

	/**
	 * Hooks into WordPress (front end and wp-admin: profiles change in both).
	 */
	public function register(): void {
		add_action( 'profile_update', array( $this->customers, 'sync_from_user' ) );
		add_action( 'delete_user', array( $this->customers, 'remove_user' ) );
	}
}
