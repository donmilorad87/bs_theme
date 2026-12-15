<?php
/**
 * Tests for CustomerThreadService: the reply email's headers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Contact;
use BlazingSun\Store\Service\CustomerThreadService;
use PHPUnit\Framework\TestCase;

final class CustomerThreadServiceTest extends TestCase {

	public function testReplyGoesToTheContactsAddress(): void {
		$contact = new Contact(
			array(
				'name'  => 'Customer service, "EU"',
				'email' => 'help@example.com',
			)
		);
		$this->assertSame( array( 'Reply-To: Customer service EU <help@example.com>' ), CustomerThreadService::headers( $contact ) );
	}

	public function testNoContactOrNoEmailAddsNoHeader(): void {
		$this->assertSame( array(), CustomerThreadService::headers( null ) );
		$this->assertSame( array(), CustomerThreadService::headers( new Contact( array( 'name' => 'Webmaster' ) ) ) );
	}
}
