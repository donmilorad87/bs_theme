<?php
/**
 * Tests for AddressValidator: postcode format, state and identification number per country.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Service\AddressValidator;
use PHPUnit\Framework\TestCase;

final class AddressValidatorTest extends TestCase {

	private function country( array $row = array() ): Country {
		return new Country(
			$row + array(
				'id_country'      => 4,
				'iso_code'        => 'CA',
				'need_zip_code'   => 1,
				'zip_code_format' => 'LNL NLN',
			)
		);
	}

	private function address( array $row = array() ): Address {
		return new Address( $row + array( 'id_country' => 4 ) );
	}

	public function testPostcodeFormat(): void {
		$this->assertTrue( AddressValidator::postcode_matches( 'K1A 0B1', 'LNL NLN', 'CA' ) );
		$this->assertTrue( AddressValidator::postcode_matches( 'k1a0b1', 'LNL NLN', 'CA' ), 'space and case are optional' );
		$this->assertFalse( AddressValidator::postcode_matches( 'K1A 0B', 'LNL NLN', 'CA' ) );
		$this->assertFalse( AddressValidator::postcode_matches( '11000x', 'NNNNN', 'RS' ) );
		$this->assertTrue( AddressValidator::postcode_matches( '11000', 'NNNNN', 'RS' ) );
		$this->assertTrue( AddressValidator::postcode_matches( 'AD500', 'CNNN', 'AD' ) );
		$this->assertTrue( AddressValidator::postcode_matches( '1234-567', 'NNNN-NNN', 'PT' ) );
		$this->assertTrue( AddressValidator::postcode_matches( '1234567', 'NNNN-NNN', 'PT' ), 'hyphen is optional' );
		$this->assertTrue( AddressValidator::postcode_matches( 'anything', '', 'XX' ), 'no format accepts anything' );
		$this->assertFalse( AddressValidator::postcode_matches( '.*', 'N', 'XX' ), 'input is never a pattern' );
	}

	public function testValidAddressHasNoErrors(): void {
		$this->assertSame( array(), AddressValidator::validate( $this->address( array( 'postcode' => 'K1A 0B1' ) ), $this->country(), null ) );
	}

	public function testUnknownCountryIsRequired(): void {
		$this->assertSame( array( 'id_country' => 'required' ), AddressValidator::validate( $this->address(), null, null ) );
	}

	public function testPostcodeRequiredAndChecked(): void {
		$this->assertSame( array( 'postcode' => 'required' ), AddressValidator::validate( $this->address(), $this->country(), null ) );
		$this->assertSame( array( 'postcode' => 'invalid' ), AddressValidator::validate( $this->address( array( 'postcode' => '12345' ) ), $this->country(), null ) );
		$no_zip = $this->country( array( 'need_zip_code' => 0 ) );
		$this->assertSame( array(), AddressValidator::validate( $this->address(), $no_zip, null ) );
	}

	public function testStateRequiredAndMustBelongToCountry(): void {
		$country = $this->country( array( 'contains_states' => 1 ) );
		$address = $this->address( array( 'postcode' => 'K1A 0B1' ) );
		$this->assertSame( array( 'id_state' => 'required' ), AddressValidator::validate( $address, $country, null ) );

		$address->set( 'id_state', 9 );
		$this->assertSame(
			array( 'id_state' => 'invalid' ),
			AddressValidator::validate(
				$address,
				$country,
				new State(
					array(
						'id_state'   => 9,
						'id_country' => 1,
					)
				)
			)
		);
		$this->assertSame(
			array(),
			AddressValidator::validate(
				$address,
				$country,
				new State(
					array(
						'id_state'   => 9,
						'id_country' => 4,
					)
				)
			)
		);
	}

	public function testIdentificationNumberRequired(): void {
		$country = $this->country( array( 'need_identification_number' => 1 ) );
		$this->assertSame( array( 'dni' => 'required' ), AddressValidator::validate( $this->address( array( 'postcode' => 'K1A 0B1' ) ), $country, null ) );
		$this->assertSame(
			array(),
			AddressValidator::validate(
				$this->address(
					array(
						'postcode' => 'K1A 0B1',
						'dni'      => '12345678Z',
					)
				),
				$country,
				null
			)
		);
	}
}
