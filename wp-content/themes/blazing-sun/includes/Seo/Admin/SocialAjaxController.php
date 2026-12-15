<?php
/**
 * SocialAjaxController — Social defaults + Social Icons + Contact Point save handlers.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

final class SocialAjaxController {

	private const MAX_SOCIAL_ENTRIES = 50;

	private const SOCIAL_FIELD_MAP = array(
		'og_image'          => 'default_og_image',
		'og_sitename'       => 'og_site_name',
		'facebook_app_id'   => 'facebook_app_id',
		'facebook_admins'   => 'facebook_admins',
		'facebook_page'     => 'facebook_page',
		'twitter_username'  => 'twitter_username',
		'twitter_card_type' => 'default_twitter_card',
		'pinterest_verify'  => 'pinterest_verify',
		'social_profiles'   => 'social_profiles',
	);

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save_defaults(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$count = 0;
		foreach ( self::SOCIAL_FIELD_MAP as $js_key => $option_suffix ) {
			if ( $count >= 20 ) {
				break;
			}
			++$count;
			update_option( 'bs_seo_global_' . $option_suffix, $this->parser->string( $input, $js_key ) );
		}

		wp_send_json_success( array( 'message' => __( 'Social settings saved.', 'blazing-sun' ) ) );
	}

	public function save_icons(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$enabled = 'off' === $this->parser->string( $input, 'social_icons_enabled' ) ? 'off' : 'on';
		update_option( 'bs_social_icons_enabled', $enabled );

		$share_raw = $input['share_enabled'] ?? false;
		$share_val = filter_var( $share_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		set_theme_mod( 'bs_social_share_enabled', null === $share_val ? false : $share_val );

		update_option( 'bs_social_networks', wp_json_encode( $this->sanitize_networks( $input['networks'] ?? null ) ) );

		wp_send_json_success( array( 'message' => __( 'Social icons saved.', 'blazing-sun' ) ) );
	}

	public function save_contact_point(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$address = is_array( $input['address'] ?? null ) ? $input['address'] : array();

		$payload = array(
			'company'            => isset( $input['company'] ) ? sanitize_text_field( (string) $input['company'] ) : '',
			'telephone'          => isset( $input['telephone'] ) ? sanitize_text_field( (string) $input['telephone'] ) : '',
			'fax_number'         => isset( $input['fax_number'] ) ? sanitize_text_field( (string) $input['fax_number'] ) : '',
			'email'              => isset( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '',
			'contact_type'       => isset( $input['contact_type'] ) ? sanitize_text_field( (string) $input['contact_type'] ) : '',
			'area_served'        => isset( $input['area_served'] ) ? sanitize_text_field( (string) $input['area_served'] ) : '',
			'available_language' => isset( $input['available_language'] ) ? sanitize_text_field( (string) $input['available_language'] ) : '',
			'contact_option'     => isset( $input['contact_option'] ) ? sanitize_text_field( (string) $input['contact_option'] ) : '',
			'address'            => array(
				'street_number'  => isset( $address['street_number'] ) ? sanitize_text_field( (string) $address['street_number'] ) : '',
				'street_address' => isset( $address['street_address'] ) ? sanitize_text_field( (string) $address['street_address'] ) : '',
				'city'           => isset( $address['city'] ) ? sanitize_text_field( (string) $address['city'] ) : '',
				'state'          => isset( $address['state'] ) ? sanitize_text_field( (string) $address['state'] ) : '',
				'postal_code'    => isset( $address['postal_code'] ) ? sanitize_text_field( (string) $address['postal_code'] ) : '',
				'country'        => isset( $address['country'] ) ? sanitize_text_field( (string) $address['country'] ) : '',
			),
		);

		update_option( 'bs_contact_point', wp_json_encode( $payload ) );

		wp_send_json_success( array( 'message' => __( 'Contact point saved.', 'blazing-sun' ) ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_networks( mixed $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out   = array();
		$count = 0;
		foreach ( $raw as $entry ) {
			if ( $count >= self::MAX_SOCIAL_ENTRIES ) {
				break;
			}
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$name = isset( $entry['name'] ) ? sanitize_text_field( (string) $entry['name'] ) : '';
			$url  = isset( $entry['url'] ) ? esc_url_raw( (string) $entry['url'] ) : '';
			if ( '' === $name || '' === $url ) {
				continue;
			}
			$out[] = array(
				'name'     => $name,
				'url'      => $url,
				'icon_id'  => isset( $entry['icon_id'] ) ? absint( $entry['icon_id'] ) : 0,
				'icon_url' => isset( $entry['icon_url'] ) ? esc_url_raw( (string) $entry['icon_url'] ) : '',
			);
			++$count;
		}
		return $out;
	}
}
