<?php
/**
 * Form defaults of the checkout: the customer's name in an empty address form, a lone carrier chosen already.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CheckoutPages;
use PHPUnit\Framework\TestCase;

final class CheckoutPagesTest extends TestCase {

	/**
	 * A customer as the pages read it.
	 */
	private function customer(): object {
		return new class() {
			/**
			 * Column value.
			 *
			 * @param string $column Column.
			 */
			public function get( string $column ): string {
				return array(
					'firstname' => 'Ana',
					'lastname'  => 'Ilić',
				)[ $column ] ?? '';
			}
		};
	}

	public function testEmptyAddressFormGetsTheCustomersName(): void {
		$values = CheckoutPages::with_name( CheckoutPages::address_values( null, array() ), $this->customer() );

		$this->assertSame( 'Ana', $values['firstname'] );
		$this->assertSame( 'Ilić', $values['lastname'] );
	}

	public function testTypedOrMissingNameIsKept(): void {
		$typed = CheckoutPages::address_values( null, array( 'firstname' => 'Marko' ) );

		$this->assertSame( 'Marko', CheckoutPages::with_name( $typed, $this->customer() )['firstname'] );
		$this->assertSame( '', CheckoutPages::with_name( CheckoutPages::address_values( null, array() ), null )['firstname'] );
	}

	public function testLoneCarrierIsChosenAlready(): void {
		$one = CheckoutPages::mark_chosen( array( array( 'id_carrier' => 4 ) ), 0, 0 );
		$two = CheckoutPages::mark_chosen( array( array( 'id_carrier' => 4 ), array( 'id_carrier' => 5 ) ), 5, 0 );

		$this->assertTrue( $one[0]['selected'] );
		$this->assertFalse( $two[0]['selected'] || $two[1]['selected'], 'nothing saved on the cart yet' );
		$this->assertTrue( CheckoutPages::mark_chosen( array( array( 'id_carrier' => 4 ), array( 'id_carrier' => 5 ) ), 5, 5 )[1]['selected'] );
	}
}
