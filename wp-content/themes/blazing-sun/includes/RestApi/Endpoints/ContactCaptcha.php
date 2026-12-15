<?php
/**
 * REST Contact Captcha Endpoint
 *
 * Generates a 6-character captcha code, returned as an image plus a token.
 * GET /wp-json/blazing-sun-auth/v1/contact/captcha
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

class ContactCaptcha {

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/contact/captcha';

	/**
	 * Register the route.
	 */
	public function register() {
		assert( function_exists( 'register_rest_route' ), 'register_rest_route must exist' );

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle captcha generation.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );
		$payload = self::create_challenge();

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $payload,
			),
			200
		);
	}

	/**
	 * Create a captcha challenge and store the hash transient.
	 *
	 * @return array{token:string,image:string,expires_in:int}
	 */
	public static function create_challenge(): array {
		$token = wp_generate_uuid4();
		$code  = self::generate_code( 6 );

		$hash = wp_hash_password( strtolower( $code ) );
		set_transient( 'bs_contact_captcha_' . $token, $hash, 10 * MINUTE_IN_SECONDS );

		/* The code leaves the server only as pixels: sending it as text
		 * would let any script read the answer and post it back. */
		return array(
			'token'      => $token,
			'image'      => self::render_image( $code ),
			'expires_in' => 600,
		);
	}

	/**
	 * Draw the code as a noisy PNG.
	 *
	 * shortcut: built-in GD font with light noise stops scripts that just
	 * replay the response, not OCR; switch to a captcha service if bots adapt.
	 *
	 * @param string $code Captcha code.
	 * @return string `data:image/png;base64,...` URI, or '' when GD is missing.
	 */
	private static function render_image( string $code ): string {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			bs_debug_log( 'ContactCaptcha: GD extension missing, captcha image cannot be drawn.' );
			return '';
		}

		/* Drawn small, then enlarged 4x to the 320x100 slot in the form. */
		$small = imagecreatetruecolor( 80, 25 );
		imagefill( $small, 0, 0, (int) imagecolorallocate( $small, 243, 244, 246 ) );

		for ( $i = 0; $i < 6; $i++ ) {
			$gray = wp_rand( 150, 210 );
			imageline( $small, wp_rand( 0, 80 ), wp_rand( 0, 25 ), wp_rand( 0, 80 ), wp_rand( 0, 25 ), (int) imagecolorallocate( $small, $gray, $gray, $gray ) );
		}

		$length = min( strlen( $code ), 6 );
		for ( $i = 0; $i < $length; $i++ ) {
			$ink = (int) imagecolorallocate( $small, wp_rand( 0, 90 ), wp_rand( 0, 90 ), wp_rand( 0, 90 ) );
			imagestring( $small, 5, 5 + ( $i * 12 ) + wp_rand( -1, 1 ), wp_rand( 1, 9 ), $code[ $i ], $ink );
		}

		for ( $i = 0; $i < 60; $i++ ) {
			$gray = wp_rand( 90, 190 );
			imagesetpixel( $small, wp_rand( 0, 79 ), wp_rand( 0, 24 ), (int) imagecolorallocate( $small, $gray, $gray, $gray ) );
		}

		$image = imagescale( $small, 320, 100 );
		if ( false === $image ) {
			bs_debug_log( 'ContactCaptcha: imagescale failed.' );
			return '';
		}

		ob_start();
		imagepng( $image );
		$png = (string) ob_get_clean();

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding a PNG for a data: URI, not obfuscation.
		return 'data:image/png;base64,' . base64_encode( $png );
	}

	/**
	 * Generate a random captcha code.
	 *
	 * @param int $length Length of the code.
	 * @return string
	 */
	private static function generate_code( int $length ): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
		$max      = strlen( $alphabet ) - 1;
		$code     = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$code .= $alphabet[ wp_rand( 0, $max ) ];
		}

		return $code;
	}
}
