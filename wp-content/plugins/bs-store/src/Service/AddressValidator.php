<?php
/**
 * The rules an address must follow for its country.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\State;

/**
 * Postcode against the country's format, state when the country has states, identification number when the country asks for one.
 */
final class AddressValidator {

	/**
	 * Errors of an address, in the format of ObjectModel::validate().
	 *
	 * @param Address      $address Address to check.
	 * @param Country|null $country Its country; null when it does not exist.
	 * @param State|null   $state   Its state; null when none is chosen or it does not exist.
	 * @return array<string,string> Column => 'required' | 'invalid'.
	 */
	public static function validate( Address $address, ?Country $country, ?State $state ): array {
		if ( null === $country ) {
			return array( 'id_country' => 'required' );
		}
		$errors   = array();
		$postcode = (string) $address->get( 'postcode' );
		if ( '' === $postcode && 1 === $country->get( 'need_zip_code' ) ) {
			$errors['postcode'] = 'required';
		} elseif ( '' !== $postcode && ! self::postcode_matches( $postcode, (string) $country->get( 'zip_code_format' ), (string) $country->get( 'iso_code' ) ) ) {
			$errors['postcode'] = 'invalid';
		}
		if ( 1 === $country->get( 'contains_states' ) && null === $state ) {
			$errors['id_state'] = 'required';
		} elseif ( null !== $state && $state->get( 'id_country' ) !== $country->id() ) {
			$errors['id_state'] = 'invalid';
		}
		if ( 1 === $country->get( 'need_identification_number' ) && '' === $address->get( 'dni' ) ) {
			$errors['dni'] = 'required';
		}

		return $errors;
	}

	/**
	 * Whether a postcode fits a format: N a digit, L a letter, C the country ISO code; spaces and hyphens may be left out.
	 *
	 * @param string $postcode Postcode as typed.
	 * @param string $format   Country format, e.g. NNNNN or LNL NLN; empty accepts anything.
	 * @param string $iso_code Country ISO code.
	 */
	public static function postcode_matches( string $postcode, string $format, string $iso_code ): bool {
		if ( '' === $format ) {
			return true;
		}
		$pattern = strtr(
			preg_quote( strtoupper( $format ), '/' ),
			array(
				' '  => '( |)',
				'\-' => '(-|)',
				'N'  => '[0-9]',
				'L'  => '[a-zA-Z]',
				'C'  => preg_quote( strtoupper( $iso_code ), '/' ),
			)
		);

		return 1 === preg_match( '/^' . $pattern . '$/i', $postcode );
	}
}
