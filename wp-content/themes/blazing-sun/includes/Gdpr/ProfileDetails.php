<?php
/**
 * ProfileDetails — the personal details a user edits on the profile page
 * (Art. 16): full name, phone, address, free-text info (e.g. for prize
 * delivery) and the marketing opt-in with the time it was given.
 * Stored as user meta; exported and erased with the rest of the account.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class ProfileDetails {

	/** Field => longest value kept. */
	public const FIELDS       = array(
		'full_name' => 200,
		'phone'     => 40,
		'address'   => 500,
		'info'      => 2000,
	);
	public const MARKETING    = 'bs_marketing_opt_in';
	public const MARKETING_AT = 'bs_marketing_opt_in_at';
	private const META_PREFIX = 'bs_';

	/**
	 * @return array{full_name:string,phone:string,address:string,info:string,marketing_opt_in:bool,marketing_opt_in_at:string}
	 */
	public static function get( int $user_id ): array {
		$details = array();
		foreach ( array_keys( self::FIELDS ) as $field ) {
			$details[ $field ] = (string) get_user_meta( $user_id, self::META_PREFIX . $field, true );
		}
		$details['marketing_opt_in']    = '1' === (string) get_user_meta( $user_id, self::MARKETING, true );
		$details['marketing_opt_in_at'] = (string) get_user_meta( $user_id, self::MARKETING_AT, true );

		return $details;
	}

	/**
	 * Saves the submitted fields; a field that was not sent is left as it is.
	 *
	 * @param array<string,mixed> $raw Submitted values.
	 */
	public static function save( int $user_id, array $raw ): void {
		foreach ( self::FIELDS as $field => $max ) {
			if ( ! array_key_exists( $field, $raw ) || ! is_scalar( $raw[ $field ] ) ) {
				continue;
			}
			$value = (string) $raw[ $field ];
			$value = match ( $field ) {
				'phone'           => (string) preg_replace( '/[^0-9+()\-\s.]/', '', $value ),
				'address', 'info' => sanitize_textarea_field( $value ),
				default           => sanitize_text_field( $value ),
			};
			update_user_meta( $user_id, self::META_PREFIX . $field, substr( trim( $value ), 0, $max ) );
		}
		if ( array_key_exists( 'marketing_opt_in', $raw ) ) {
			self::set_marketing( $user_id, ! empty( $raw['marketing_opt_in'] ) && 'false' !== $raw['marketing_opt_in'] );
		}
	}

	/** Records the opt-in with its time, or the withdrawal. */
	public static function set_marketing( int $user_id, bool $opt_in ): void {
		if ( self::get( $user_id )['marketing_opt_in'] === $opt_in ) {
			return;
		}
		update_user_meta( $user_id, self::MARKETING, $opt_in ? '1' : '0' );
		update_user_meta( $user_id, self::MARKETING_AT, gmdate( 'Y-m-d H:i:s' ) );
	}

	/** @return bool Whether anything was stored. */
	public static function erase( int $user_id ): bool {
		$had = false;
		foreach ( array_merge( array_map( static fn( string $field ): string => self::META_PREFIX . $field, array_keys( self::FIELDS ) ), array( self::MARKETING, self::MARKETING_AT ) ) as $key ) {
			$had = '' !== (string) get_user_meta( $user_id, $key, true ) || $had;
			delete_user_meta( $user_id, $key );
		}

		return $had;
	}

	/**
	 * @return array<string,string> Field => label.
	 */
	public static function labels(): array {
		return array(
			'full_name'           => __( 'Full name', 'blazing-sun' ),
			'phone'               => __( 'Phone', 'blazing-sun' ),
			'address'             => __( 'Address', 'blazing-sun' ),
			'info'                => __( 'Additional information', 'blazing-sun' ),
			'marketing_opt_in'    => __( 'News and offers by email', 'blazing-sun' ),
			'marketing_opt_in_at' => __( 'Marketing choice made (UTC)', 'blazing-sun' ),
		);
	}
}
