<?php
/**
 * Auth REST Controller
 *
 * Registers all authentication REST API routes on rest_api_init.
 * Instantiates each endpoint class and calls its register() method.
 *
 * @package BlazingSun\RestApi
 */

namespace BlazingSun\RestApi;

use BlazingSun\RestApi\Endpoints\Login;
use BlazingSun\RestApi\Endpoints\RegisterEndpoint;
use BlazingSun\RestApi\Endpoints\Logout;
use BlazingSun\RestApi\Endpoints\ForgotPassword;
use BlazingSun\RestApi\Endpoints\VerifyActivation;
use BlazingSun\RestApi\Endpoints\ResendActivation;
use BlazingSun\RestApi\Endpoints\VerifyResetCode;
use BlazingSun\RestApi\Endpoints\ResetPassword;
use BlazingSun\RestApi\Endpoints\FormTemplate;
use BlazingSun\RestApi\Endpoints\ProfileUpdate;
use BlazingSun\RestApi\Endpoints\ProfileChangePassword;
use BlazingSun\RestApi\Endpoints\ProfileUploadAvatar;
use BlazingSun\RestApi\Endpoints\ContactSubmit;
use BlazingSun\RestApi\Endpoints\ContactCaptcha;
use BlazingSun\RestApi\Endpoints\ContactMessages;
use BlazingSun\RestApi\Endpoints\ContactMarkRead;
use BlazingSun\RestApi\Endpoints\ContactDelete;
use BlazingSun\RestApi\Endpoints\ContactReply;
use BlazingSun\RestApi\Endpoints\ContactUserMessages;
use BlazingSun\RestApi\Endpoints\GdprConsent;
use BlazingSun\RestApi\Endpoints\GdprRequest;
use BlazingSun\RestApi\Endpoints\GdprRequestVerify;
use BlazingSun\RestApi\Endpoints\ProfileAccept;
use BlazingSun\RestApi\Endpoints\ProfileData;
use BlazingSun\RestApi\Endpoints\ProfileDelete;
use BlazingSun\RestApi\Endpoints\ProfileDetailsUpdate;
use BlazingSun\RestApi\Endpoints\ProfileExport;
use BlazingSun\RestApi\Endpoints\ProfilePrivacy;
use BlazingSun\RestApi\Endpoints\ProfileRequest;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\Gdpr\RequestService;

class AuthRestController {

	const MAX_ENDPOINTS = 40;

	/**
	 * Boot the controller: hook into rest_api_init.
	 */
	public function __construct() {
		assert( function_exists( 'add_action' ), 'add_action must exist' );
		assert( class_exists( Login::class ), 'Login must be loaded' );

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register all auth endpoint routes.
	 */
	public function register_routes() {
		assert( did_action( 'rest_api_init' ) > 0, 'Must be called during rest_api_init' );

		$auth_enabled = true;
		if ( function_exists( 'bs_user_management_enabled' ) ) {
			$auth_enabled = bs_user_management_enabled();
		} elseif ( function_exists( 'get_theme_mod' ) ) {
			$auth_enabled = (bool) get_theme_mod( 'bs_user_management_enabled', true );
		}

		$endpoints = array();

		if ( $auth_enabled ) {
			$endpoints = array(
				new Login(),
				new RegisterEndpoint(),
				new Logout(),
				new ForgotPassword(),
				new VerifyActivation(),
				new ResendActivation(),
				new VerifyResetCode(),
				new ResetPassword(),
				new FormTemplate(),
				new ProfileUpdate(),
				new ProfileChangePassword(),
				new ProfileUploadAvatar(),
			);
		}

		$contact_endpoints = array(
			new ContactSubmit(),
			new ContactCaptcha(),
			new ContactMessages(),
			new ContactMarkRead(),
			new ContactDelete(),
		);

		if ( $auth_enabled ) {
			$contact_endpoints[] = new ContactReply();
			$contact_endpoints[] = new ContactUserMessages();
		}

		$endpoints = array_merge( $endpoints, $contact_endpoints );

		if ( GdprSettings::enabled() ) {
			$container   = bs_container();
			$requests    = $container->get( RequestService::class );
			$endpoints[] = new GdprConsent();
			$endpoints[] = new GdprRequest( $requests );
			$endpoints[] = new GdprRequestVerify( $requests );
			if ( $auth_enabled ) {
				$personal_data = $container->get( PersonalData::class );
				$endpoints[]   = new ProfileData( $personal_data );
				$endpoints[]   = new ProfileDelete( $personal_data );
				$endpoints[]   = $container->get( ProfilePrivacy::class );
				$endpoints[]   = new ProfileDetailsUpdate();
				$endpoints[]   = new ProfileRequest( $requests );
				$endpoints[]   = new ProfileExport( $personal_data );
				$endpoints[]   = $container->get( ProfileAccept::class );
			}
		}

		assert( count( $endpoints ) <= self::MAX_ENDPOINTS, 'Endpoint count must be within bounds' );

		$count = 0;
		foreach ( $endpoints as $endpoint ) {
			if ( $count >= self::MAX_ENDPOINTS ) {
				break;
			}
			$endpoint->register();
			++$count;
		}
	}
}
