<?php
/**
 * Tests of the notification channels: request building and response reading for every provider, with fixtures
 * shaped like each provider's documented answers. No network.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Notify\Channels\BloomreachChannel;
use BlazingSun\Store\Notify\Channels\EmailChannel;
use BlazingSun\Store\Notify\Channels\FcmChannel;
use BlazingSun\Store\Notify\Channels\HttpSmsChannel;
use BlazingSun\Store\Notify\Channels\InfobipChannel;
use BlazingSun\Store\Notify\Channels\TwilioChannel;
use BlazingSun\Store\Notify\Channels\VonageChannel;
use BlazingSun\Store\Notify\Channels\WebhookChannel;
use BlazingSun\Store\Notify\Channels\WebPushChannel;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Token;
use BlazingSun\Store\Notify\WebPushCrypto;
use PHPUnit\Framework\TestCase;

final class NotifyChannelsTest extends TestCase {

	private static function message(): Message {
		return new Message( 'cart_abandoned_1', 'Your cart', '<p>Hi</p>', 'Hi', 'Vaša korpa čeka', 'Cart', 'Come back', 'https://shop.test/r?t=1', '', 'cart_abandoned', array( 'cart_total' => '10.00' ) );
	}

	private static function recipient( array $push = array() ): Recipient {
		return new Recipient( 5, 'ana@example.com', '+381641234567', $push, 'sr_RS', 'Ana', 9 );
	}

	public function test_twilio_builds_a_form_post_with_basic_auth(): void {
		$channel = new TwilioChannel(
			array(
				'account_sid' => 'AC0123',
				'auth_token'  => 'tok',
				'from'        => '+15550001111',
			)
		);
		$request = $channel->requests( self::message(), self::recipient() )[0];
		$this->assertSame( 'https://api.twilio.com/2010-04-01/Accounts/AC0123/Messages.json', $request['url'] );
		$this->assertSame( 'POST', $request['method'] );
		$this->assertSame( 'Basic ' . base64_encode( 'AC0123:tok' ), $request['headers']['Authorization'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth expects base64.
		parse_str( $request['body'], $body );
		$this->assertSame(
			array(
				'To'   => '+381641234567',
				'Body' => 'Vaša korpa čeka',
				'From' => '+15550001111',
			),
			$body
		);
	}

	public function test_twilio_uses_a_messaging_service_and_reads_answers(): void {
		$channel = new TwilioChannel(
			array(
				'account_sid' => 'AC0123',
				'auth_token'  => 'tok',
				'from'        => 'MG0123456789abcdef0123456789abcdef',
			)
		);
		parse_str( $channel->requests( self::message(), self::recipient() )[0]['body'], $body );
		$this->assertSame( 'MG0123456789abcdef0123456789abcdef', $body['MessagingServiceSid'] );
		$this->assertArrayNotHasKey( 'From', $body );
		$this->assertSame( 'SM123', $channel->parse( 201, '{"sid":"SM123","status":"queued"}', array() )->provider_id );
		$failed = $channel->parse( 400, '{"status":400,"message":"The \'To\' number is not valid.","code":21211}', array() );
		$this->assertFalse( $failed->ok() );
		$this->assertStringContainsString( '21211', $failed->error );
		$this->assertFalse( $failed->retry );
		$this->assertTrue( $channel->parse( 429, '{"code":20429,"message":"Too Many Requests"}', array() )->retry );
	}

	public function test_sms_channels_skip_a_recipient_without_phone(): void {
		$channel = new TwilioChannel(
			array(
				'account_sid' => 'AC1',
				'auth_token'  => 't',
				'from'        => '+1',
			),
			static fn(): array => array(
				'status' => 500,
				'body'   => '',
				'error'  => '',
			)
		);
		$result  = $channel->send( self::message(), new Recipient( 1, 'a@b.c' ) );
		$this->assertSame( 'skipped', $result->status );
		$this->assertSame( 'no_address', $result->error );
		$this->assertSame( 'not_configured', ( new TwilioChannel( array() ) )->send( self::message(), self::recipient() )->error );
	}

	public function test_infobip_v3_request_and_answers(): void {
		$channel = new InfobipChannel(
			array(
				'base_url' => 'https://abc12.api.infobip.com/',
				'api_key'  => 'key1',
				'sender'   => 'Prodavnica',
			)
		);
		$request = $channel->requests( self::message(), self::recipient() )[0];
		$this->assertSame( 'https://abc12.api.infobip.com/sms/3/messages', $request['url'] );
		$this->assertSame( 'App key1', $request['headers']['Authorization'] );
		$this->assertSame(
			array(
				'messages' => array(
					array(
						'sender'       => 'Prodavnica',
						'destinations' => array( array( 'to' => '381641234567' ) ),
						'content'      => array( 'text' => 'Vaša korpa čeka' ),
					),
				),
			),
			json_decode( $request['body'], true )
		);
		$ok = $channel->parse( 200, '{"bulkId":"b1","messages":[{"messageId":"m1","status":{"groupId":1,"groupName":"PENDING","id":26,"name":"PENDING_ACCEPTED"},"destination":"381641234567"}]}', array() );
		$this->assertSame( 'm1', $ok->provider_id );
		$rejected = $channel->parse( 200, '{"messages":[{"messageId":"m2","status":{"groupId":5,"groupName":"REJECTED","name":"REJECTED_DESTINATION","description":"Invalid destination"}}]}', array() );
		$this->assertFalse( $rejected->ok() );
		$this->assertStringContainsString( 'REJECTED_DESTINATION', $rejected->error );
		$this->assertStringContainsString( 'Unauthorized', $channel->parse( 401, '{"requestError":{"serviceException":{"messageId":"UNAUTHORIZED","text":"Unauthorized"}}}', array() )->error );
		$this->assertStringContainsString( 'Bad sender', $channel->parse( 400, '{"errorCode":"E400","description":"Bad sender"}', array() )->error );
	}

	public function test_vonage_sends_unicode_for_serbian_letters_and_reads_status(): void {
		$channel = new VonageChannel(
			array(
				'api_key'    => 'k',
				'api_secret' => 's',
				'from'       => 'Shop',
			)
		);
		$request = $channel->requests( self::message(), self::recipient() )[0];
		$this->assertSame( 'https://rest.nexmo.com/sms/json', $request['url'] );
		$this->assertSame( 'Basic ' . base64_encode( 'k:s' ), $request['headers']['Authorization'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth expects base64.
		parse_str( $request['body'], $body );
		$this->assertSame( '381641234567', $body['to'] );
		$this->assertSame( 'unicode', $body['type'] );
		$plain = new Message( '', '', '', '', 'Hello' );
		parse_str( $channel->requests( $plain, self::recipient() )[0]['body'], $body2 );
		$this->assertSame( 'text', $body2['type'] );
		$this->assertSame( 'id-1', $channel->parse( 200, '{"message-count":"1","messages":[{"to":"381641234567","message-id":"id-1","status":"0"}]}', array() )->provider_id );
		$bad = $channel->parse( 200, '{"message-count":"1","messages":[{"status":"4","error-text":"Bad Credentials"}]}', array() );
		$this->assertStringContainsString( 'Bad Credentials', $bad->error );
		$this->assertFalse( $bad->retry );
		$this->assertTrue( $channel->parse( 200, '{"messages":[{"status":"1"}]}', array() )->retry, 'status 1 = throttled' );
	}

	public function test_generic_gateway_escapes_placeholders_for_its_body_type(): void {
		$json    = new HttpSmsChannel(
			array(
				'url'          => 'https://sms.local/send?to={to}',
				'method'       => 'POST',
				'content_type' => 'json',
				'headers'      => "X-Api-Key: abc\nBad header line",
				'body'         => '{"to":"{to}","text":"{text}","from":"{sender}"}',
				'sender'       => 'Shop "1"',
				'success_text' => '"ok":true',
				'id_path'      => 'data.id',
			)
		);
		$message = new Message( '', '', '', '', "Line \"1\"\nčao & <b>" );
		$request = $json->requests( $message, self::recipient() )[0];
		$this->assertSame( 'https://sms.local/send?to=%2B381641234567', $request['url'] );
		$this->assertSame( 'abc', $request['headers']['X-Api-Key'] );
		$this->assertSame( 'application/json', $request['headers']['Content-Type'] );
		$this->assertSame(
			array(
				'to'   => '+381641234567',
				'text' => "Line \"1\"\nčao & <b>",
				'from' => 'Shop "1"',
			),
			json_decode( $request['body'], true )
		);
		$this->assertSame( 'g-7', $json->parse( 200, '{"ok":true,"data":{"id":"g-7"}}', array() )->provider_id );
		$this->assertFalse( $json->parse( 200, '{"ok":false}', array() )->ok(), 'success text missing' );
		$this->assertTrue( $json->parse( 503, '', array() )->retry );

		$form = new HttpSmsChannel(
			array(
				'url'          => 'https://sms.local/send',
				'method'       => 'GET',
				'content_type' => 'form',
				'body'         => 'to={to_digits}&msg={text}',
			)
		);
		$get  = $form->requests( new Message( '', '', '', '', 'a&b=c' ), self::recipient() )[0];
		$this->assertSame( 'https://sms.local/send?to=381641234567&msg=a%26b%3Dc', $get['url'] );
		$this->assertSame( '', $get['body'] );
	}

	public function test_web_push_encrypts_for_each_subscription_and_drops_dead_ones(): void {
		$keys     = WebPushCrypto::generate_keys();
		$ua       = WebPushCrypto::generate_keys();
		$channel  = new WebPushChannel(
			array(
				'public_key'  => Token::b64( $keys['public'] ),
				'private_key' => $keys['private'],
				'subject'     => 'mailto:shop@example.com',
			)
		);
		$sub      = array(
			'id'       => 3,
			'type'     => 'webpush',
			'endpoint' => 'https://push.example.net/p/abc',
			'p256dh'   => Token::b64( $ua['public'] ),
			'auth'     => Token::b64( random_bytes( 16 ) ),
		);
		$fcm      = array(
			'id'       => 4,
			'type'     => 'fcm',
			'endpoint' => 'tok',
		);
		$requests = $channel->requests( self::message(), self::recipient( array( $sub, $fcm ) ) );
		$this->assertCount( 1, $requests, 'only Web Push subscriptions' );
		$request = $requests[0];
		$this->assertSame( 'https://push.example.net/p/abc', $request['url'] );
		$this->assertSame( 'aes128gcm', $request['headers']['Content-Encoding'] );
		$this->assertStringStartsWith( 'vapid t=', $request['headers']['Authorization'] );
		$this->assertSame( 3, $request['subscription'] );
		$this->assertSame( 4096, unpack( 'N', substr( $request['body'], 16, 4 ) )[1] );
		$this->assertTrue( $channel->parse( 201, '', $request )->ok() );
		$gone = $channel->parse( 410, '', $request );
		$this->assertSame( array( 3 ), $gone->gone );
		$this->assertFalse( $gone->retry );
		$this->assertSame( array( 3 ), $channel->parse( 404, '', $request )->gone );
	}

	public function test_fcm_signs_a_service_account_jwt_and_sends_with_the_token(): void {
		$key = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
				'private_key_bits' => 2048,
			)
		);
		openssl_pkey_export( $key, $pem );
		$account = (string) json_encode(
			array(
				'type'         => 'service_account',
				'project_id'   => 'shop-123',
				'private_key'  => $pem,
				'client_email' => 'push@shop-123.iam.gserviceaccount.com',
				'token_uri'    => 'https://oauth2.googleapis.com/token',
			)
		);
		$calls   = array();
		$cache   = array();
		$http    = static function ( array $request ) use ( &$calls ): array {
			$calls[] = $request;
			return str_contains( $request['url'], 'oauth2' )
				? array(
					'status' => 200,
					'body'   => '{"access_token":"ya29.x","expires_in":3599,"token_type":"Bearer"}',
					'error'  => '',
				)
				: array(
					'status' => 200,
					'body'   => '{"name":"projects/shop-123/messages/0:1"}',
					'error'  => '',
				);
		};
		$store   = static function ( string $name, ?array $value = null ) use ( &$cache ): ?array {
			if ( null !== $value ) {
				$cache[ $name ] = $value;
			}
			return $cache[ $name ] ?? null;
		};
		$channel = new FcmChannel( array( 'service_account' => $account ), $http, $store );

		$jwt                         = $channel->assertion( 1000 );
		list( $head, $claims, $sig ) = explode( '.', $jwt );
		$this->assertSame(
			array(
				'alg' => 'RS256',
				'typ' => 'JWT',
			),
			json_decode( Token::unb64( $head ), true )
		);
		$this->assertSame(
			array(
				'iss'   => 'push@shop-123.iam.gserviceaccount.com',
				'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
				'aud'   => 'https://oauth2.googleapis.com/token',
				'iat'   => 1000,
				'exp'   => 4600,
			),
			json_decode( Token::unb64( $claims ), true )
		);
		$public = openssl_pkey_get_details( $key )['key'];
		$this->assertSame( 1, openssl_verify( $head . '.' . $claims, Token::unb64( $sig ), $public, OPENSSL_ALGO_SHA256 ) );

		$result = $channel->send(
			self::message(),
			self::recipient(
				array(
					array(
						'id'       => 8,
						'type'     => 'fcm',
						'endpoint' => 'device-token',
					),
				)
			)
		);
		$this->assertTrue( $result->ok() );
		$this->assertSame( 'projects/shop-123/messages/0:1', $result->provider_id );
		$this->assertCount( 2, $calls );
		parse_str( $calls[0]['body'], $form );
		$this->assertSame( 'urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type'] );
		$this->assertSame( 'https://fcm.googleapis.com/v1/projects/shop-123/messages:send', $calls[1]['url'] );
		$this->assertSame( 'Bearer ya29.x', $calls[1]['headers']['Authorization'] );
		$sent = json_decode( $calls[1]['body'], true )['message'];
		$this->assertSame( 'device-token', $sent['token'] );
		$this->assertSame(
			array(
				'title' => 'Cart',
				'body'  => 'Come back',
			),
			$sent['notification']
		);
		$this->assertSame( 'https://shop.test/r?t=1', $sent['data']['url'] );
		$this->assertSame( 'https://shop.test/r?t=1', $sent['webpush']['fcm_options']['link'] );

		$channel->send(
			self::message(),
			self::recipient(
				array(
					array(
						'id'       => 8,
						'type'     => 'fcm',
						'endpoint' => 'device-token',
					),
				)
			)
		);
		$this->assertCount( 3, $calls, 'the access token is cached until it expires' );

		$dead = $channel->parse( 404, '{"error":{"code":404,"status":"NOT_FOUND","details":[{"@type":"type.googleapis.com/google.firebase.fcm.v1.FcmError","errorCode":"UNREGISTERED"}]}}', array( 'subscription' => 8 ) );
		$this->assertSame( array( 8 ), $dead->gone );
		$this->assertFalse( $channel->parse( 400, '{"error":{"code":400,"message":"Invalid JSON payload","status":"INVALID_ARGUMENT"}}', array( 'subscription' => 8 ) )->ok() );
		$this->assertSame( array(), $channel->parse( 400, '{"error":{"code":400,"status":"INVALID_ARGUMENT"}}', array( 'subscription' => 8 ) )->gone, 'a bad payload is not a dead token' );
	}

	public function test_fcm_with_a_broken_service_account_is_not_configured(): void {
		$this->assertFalse( ( new FcmChannel( array( 'service_account' => '{"project_id":"x"}' ) ) )->is_configured() );
	}

	public function test_bloomreach_tracks_the_event_for_the_customer(): void {
		$channel = new BloomreachChannel(
			array(
				'base_url'      => 'https://api.exponea.com',
				'project_token' => 'proj-1',
				'api_key_id'    => 'kid',
				'api_secret'    => 'sec',
			)
		);
		$request = $channel->requests( self::message(), self::recipient() )[0];
		$this->assertSame( 'https://api.exponea.com/track/v2/projects/proj-1/customers/events', $request['url'] );
		$this->assertSame( 'Basic ' . base64_encode( 'kid:sec' ), $request['headers']['Authorization'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth expects base64.
		$body = json_decode( $request['body'], true );
		$this->assertSame( array( 'registered' => 'ana@example.com' ), $body['customer_ids'] );
		$this->assertSame( 'cart_abandoned', $body['event_type'] );
		$this->assertSame( '10.00', $body['properties']['cart_total'] );
		$this->assertIsInt( $body['timestamp'] );
		$this->assertTrue( $channel->parse( 200, '{"success":true}', array() )->ok() );
		$this->assertStringContainsString( 'At least one id', $channel->parse( 400, '{"success":false,"errors":["At least one id should be specified."]}', array() )->error );
		$this->assertStringContainsString( 'access key not provided', $channel->parse( 401, '{"success":false,"error":"access key not provided"}', array() )->error );
		$this->assertSame( array(), $channel->requests( new Message( '', 'no event' ), self::recipient() ), 'connectors need an event' );
	}

	public function test_webhook_signs_the_body_with_hmac_sha256(): void {
		$channel = new WebhookChannel(
			array(
				'url'    => 'https://hooks.example.com/x',
				'secret' => 's3cret',
			)
		);
		$request = $channel->requests( self::message(), self::recipient() )[0];
		$stamp   = $request['headers']['X-BS-Timestamp'];
		$this->assertSame( 'sha256=' . hash_hmac( 'sha256', $stamp . '.' . $request['body'], 's3cret' ), $request['headers']['X-BS-Signature'] );
		$body = json_decode( $request['body'], true );
		$this->assertSame( 'cart_abandoned', $body['event'] );
		$this->assertSame( 'ana@example.com', $body['recipient']['email'] );
		$this->assertTrue( $channel->parse( 204, '', array() )->ok() );
		$this->assertTrue( $channel->parse( 500, '', array() )->retry );
	}

	public function test_email_puts_the_message_in_the_layout_with_an_unsubscribe_header(): void {
		$mails   = array();
		$channel = new EmailChannel(
			static fn( Message $m ): string => '<html>' . $m->html . '</html>',
			static function ( string $to, string $subject, string $html, array $headers ) use ( &$mails ): bool {
				$mails[] = array( $to, $subject, $html, $headers );
				return true;
			}
		);
		$message = new Message( 't', 'Subject', '<p>Hi</p>', 'Hi', '', '', '', '', '', '', array( 'unsubscribe_url' => 'https://shop.test/u?t=1' ) );
		$this->assertTrue( $channel->send( $message, self::recipient() )->ok() );
		$this->assertSame( 'ana@example.com', $mails[0][0] );
		$this->assertSame( '<html><p>Hi</p></html>', $mails[0][2] );
		$this->assertContains( 'List-Unsubscribe: <https://shop.test/u?t=1>', $mails[0][3] );
		$this->assertContains( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $mails[0][3] );
		$this->assertSame( 'skipped', $channel->send( $message, new Recipient( 1, 'not-an-email' ) )->status );
	}
}
