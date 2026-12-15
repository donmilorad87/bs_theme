<?php
/**
 * Tests for the decisions of CustomerService: which WordPress user a customer belongs to, and what is copied from it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\GroupReduction;
use BlazingSun\Store\Service\CustomerService;
use PHPUnit\Framework\TestCase;

final class CustomerServiceTest extends TestCase {

	public function testNewCustomerWithUnknownEmailCreatesUser(): void {
		$this->assertSame( CustomerService::CREATE_USER, CustomerService::user_action( 0, 0, false ) );
	}

	public function testNewCustomerWithKnownEmailLinksThatUser(): void {
		$this->assertSame( CustomerService::LINK_USER, CustomerService::user_action( 0, 12, false ) );
	}

	public function testNewCustomerForUserWhoIsAlreadyCustomerIsRefused(): void {
		$this->assertSame( CustomerService::CONFLICT, CustomerService::user_action( 0, 12, true ) );
	}

	public function testExistingCustomerUpdatesOwnUser(): void {
		$this->assertSame( CustomerService::UPDATE_USER, CustomerService::user_action( 12, 12, true ) );
		$this->assertSame( CustomerService::UPDATE_USER, CustomerService::user_action( 12, 0, false ), 'new email nobody uses' );
	}

	public function testExistingCustomerCannotTakeAnotherUsersEmail(): void {
		$this->assertSame( CustomerService::CONFLICT, CustomerService::user_action( 12, 13, false ) );
	}

	public function testFieldsFromUser(): void {
		$this->assertSame(
			array(
				'firstname' => 'Ana',
				'lastname'  => 'Petrović',
				'email'     => 'ana@example.com',
			),
			CustomerService::fields_from_user( 'Ana', 'Petrović', 'ana', 'ana@example.com' )
		);
	}

	public function testFieldsFromUserWithoutNameUseLoginAndFitColumns(): void {
		$fields = CustomerService::fields_from_user( '', '', str_repeat( 'x', 40 ), 'x@example.com' );
		$this->assertSame( str_repeat( 'x', 32 ), $fields['firstname'] );
		$this->assertSame( '', $fields['lastname'] );
	}

	public function testReductionAbove100IsRefused(): void {
		$this->assertSame(
			array(),
			( new Group(
				array(
					'name'      => 'VIP',
					'reduction' => '100',
				)
			) )->validate()
		);
		$this->assertSame(
			array( 'reduction' => 'invalid' ),
			( new Group(
				array(
					'name'      => 'VIP',
					'reduction' => '100.5',
				)
			) )->validate()
		);
		$this->assertSame(
			array( 'reduction' => 'invalid' ),
			( new GroupReduction(
				array(
					'id_group'    => 1,
					'id_category' => 2,
					'reduction'   => '101',
				)
			) )->validate()
		);
	}
}
