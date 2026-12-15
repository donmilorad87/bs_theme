<?php
/**
 * Sanitizer — Customizer setting sanitize_callback implementations.
 *
 * Carved out of the legacy ThemeCustomizer god class. Every method here is
 * called as a WP setting's `sanitize_callback`. Pure transformations — no
 * storage, no hook side-effects.
 *
 * @package BlazingSun\Customizer\Support
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Support;

final class Sanitizer {

	private const MAX_SOCIAL_ENTRIES = 50;
	private const MAX_ADDRESS_FIELDS = 6;

	public function __construct( private readonly PositionChoices $positions ) {}

	public function position( mixed $value ): string {
		$cleaned = sanitize_text_field( (string) $value );
		return $this->positions->contains( $cleaned ) ? $cleaned : 'top_header';
	}

	public function toggle_position( mixed $value ): string {
		$cleaned = sanitize_text_field( (string) $value );
		return $this->positions->contains( $cleaned ) ? $cleaned : 'header';
	}

	public function theme_mode( mixed $value ): string {
		$cleaned = sanitize_text_field( (string) $value );
		return 'dark' === $cleaned ? 'dark' : 'light';
	}

	public function checkbox( mixed $value ): bool {
		return isset( $value ) && (bool) $value;
	}

	public function float( mixed $value ): float {
		return (float) $value;
	}

	public function contact_point( mixed $value ): string {
		$decoded = json_decode( is_string( $value ) ? $value : '', true );
		if ( ! is_array( $decoded ) ) {
			return '{}';
		}

		$sanitized = array(
			'telephone'    => isset( $decoded['telephone'] ) ? sanitize_text_field( $decoded['telephone'] ) : '',
			'fax_number'   => isset( $decoded['fax_number'] ) ? sanitize_text_field( $decoded['fax_number'] ) : '',
			'email'        => isset( $decoded['email'] ) ? sanitize_email( $decoded['email'] ) : '',
			'contact_type' => isset( $decoded['contact_type'] ) ? sanitize_text_field( $decoded['contact_type'] ) : '',
		);

		$address = array();
		if ( isset( $decoded['address'] ) && is_array( $decoded['address'] ) ) {
			$fields = array( 'street_address', 'street_number', 'city', 'state', 'postal_code', 'country' );
			$count  = 0;
			foreach ( $fields as $field ) {
				if ( $count >= self::MAX_ADDRESS_FIELDS ) {
					break;
				}
				$address[ $field ] = isset( $decoded['address'][ $field ] ) ? sanitize_text_field( $decoded['address'][ $field ] ) : '';
				++$count;
			}
		}
		$sanitized['address'] = $address;

		return (string) wp_json_encode( $sanitized );
	}

	public function social_networks( mixed $value ): string {
		$decoded = json_decode( is_string( $value ) ? $value : '', true );
		if ( ! is_array( $decoded ) ) {
			return '[]';
		}

		$sanitized = array();
		$count     = 0;
		foreach ( $decoded as $entry ) {
			if ( $count >= self::MAX_SOCIAL_ENTRIES ) {
				break;
			}
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$name = isset( $entry['name'] ) ? sanitize_text_field( $entry['name'] ) : '';
			$url  = isset( $entry['url'] ) ? esc_url_raw( $entry['url'] ) : '';
			if ( '' === $name || '' === $url ) {
				continue;
			}
			$sanitized[] = array(
				'name'     => $name,
				'url'      => $url,
				'icon_id'  => isset( $entry['icon_id'] ) ? absint( $entry['icon_id'] ) : 0,
				'icon_url' => isset( $entry['icon_url'] ) ? esc_url_raw( $entry['icon_url'] ) : '',
			);
			++$count;
		}

		return (string) wp_json_encode( $sanitized );
	}
}
