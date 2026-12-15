<?php
/**
 * Tests of the pure text helpers of the notifications: E.164 phone numbers, SMS segments, placeholders, signed tokens.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Notify\Phone;
use BlazingSun\Store\Notify\Placeholders;
use BlazingSun\Store\Notify\SmsText;
use BlazingSun\Store\Notify\Token;
use PHPUnit\Framework\TestCase;

final class NotifyTextTest extends TestCase {

	public function test_phone_numbers_become_e164_with_the_country_calling_code(): void {
		$this->assertSame( '+381641234567', Phone::e164( '064 123 4567', 381 ) );
		$this->assertSame( '+381641234567', Phone::e164( '(064) 123-45-67', 381 ) );
		$this->assertSame( '+381641234567', Phone::e164( '+381 64 123 4567', 49 ), 'an international number keeps its own code' );
		$this->assertSame( '+381641234567', Phone::e164( '00381641234567', 49 ) );
		$this->assertSame( '+381641234567', Phone::e164( '381641234567', 381 ), 'digits that already start with the code' );
		$this->assertSame( '+4915112345678', Phone::e164( '0151 1234 5678', 49 ) );
		$this->assertSame( '+12025550123', Phone::e164( '202-555-0123', 1 ) );
	}

	public function test_invalid_phone_numbers_give_an_empty_string(): void {
		$this->assertSame( '', Phone::e164( '', 381 ) );
		$this->assertSame( '', Phone::e164( 'call me', 381 ) );
		$this->assertSame( '', Phone::e164( '123', 381 ), 'too short' );
		$this->assertSame( '', Phone::e164( '+1234567890123456', 381 ), 'longer than 15 digits' );
		$this->assertSame( '', Phone::e164( '064 123 4567', 0 ), 'a national number without a country code' );
		$this->assertSame( '', Phone::e164( '+0641234567', 381 ), 'a country code never starts with 0' );
	}

	public function test_sms_in_gsm7_counts_160_then_153_per_part(): void {
		$this->assertSame(
			array(
				'encoding'    => 'GSM-7',
				'units'       => 5,
				'segments'    => 1,
				'per_segment' => 160,
			),
			SmsText::analyse( 'Hello' )
		);
		$this->assertSame( 1, SmsText::analyse( str_repeat( 'a', 160 ) )['segments'] );
		$this->assertSame( 2, SmsText::analyse( str_repeat( 'a', 161 ) )['segments'] );
		$this->assertSame( 153, SmsText::analyse( str_repeat( 'a', 161 ) )['per_segment'] );
		$this->assertSame( 3, SmsText::analyse( str_repeat( 'a', 307 ) )['segments'] );
		$this->assertSame( 0, SmsText::analyse( '' )['segments'] );
	}

	public function test_extension_characters_count_twice(): void {
		$this->assertSame( 4, SmsText::analyse( '€[]' )['units'] - 2 );
		$this->assertSame( 'GSM-7', SmsText::analyse( 'Cena: 10€ {popust}' )['encoding'] );
	}

	public function test_serbian_letters_switch_to_ucs2_with_70_then_67(): void {
		$text = 'Vaša korpa čeka: ćevapi, šljive, žito, đak';
		$info = SmsText::analyse( $text );
		$this->assertSame( 'UCS-2', $info['encoding'] );
		$this->assertSame( mb_strlen( $text ), $info['units'] );
		$this->assertSame( 1, $info['segments'] );
		$this->assertSame( 70, $info['per_segment'] );
		$this->assertSame( 2, SmsText::analyse( str_repeat( 'š', 71 ) )['segments'] );
		$this->assertSame( 67, SmsText::analyse( str_repeat( 'š', 71 ) )['per_segment'] );
		$this->assertSame( 2, SmsText::analyse( '😀' )['units'], 'an emoji takes two UTF-16 units' );
	}

	public function test_placeholders_are_escaped_for_each_channel(): void {
		$values = array(
			'firstname' => 'Ana <b>"&\'',
			'cart_url'  => 'https://shop.test/r?a=1&b=2',
		);
		$this->assertSame( 'Hi Ana &lt;b&gt;&quot;&amp;&#039;', Placeholders::fill( 'Hi {firstname}', $values, Placeholders::HTML ) );
		$this->assertSame( '<a href="https://shop.test/r?a=1&amp;b=2">x</a>', Placeholders::fill( '<a href="{cart_url}">x</a>', $values, Placeholders::HTML ) );
		$this->assertSame( 'Hi Ana "&\'', Placeholders::fill( 'Hi {firstname}', $values, Placeholders::TEXT ), 'plain text drops tags only' );
		$this->assertSame( '{"name":"Ana <b>\"&\'"}', Placeholders::fill( '{"name":"{firstname}"}', $values, Placeholders::JSON ) );
		$this->assertSame( 'to=Ana%20%3Cb%3E%22%26%27', Placeholders::fill( 'to={firstname}', $values, Placeholders::FORM ) );
		$this->assertSame( '<t>Ana &lt;b&gt;&quot;&amp;&apos;</t>', Placeholders::fill( '<t>{firstname}</t>', $values, Placeholders::XML ) );
	}

	public function test_unknown_placeholders_stay_and_values_are_not_filled_twice(): void {
		$values = array(
			'a' => '{b}',
			'b' => 'B',
		);
		$this->assertSame( '{b} B {c}', Placeholders::fill( '{a} {b} {c}', $values, Placeholders::TEXT ) );
	}

	public function test_json_placeholders_escape_newlines_and_unicode_safely(): void {
		$out = Placeholders::fill( '{"t":"{text}"}', array( 'text' => "line1\nčao \u{2028}" ), Placeholders::JSON );
		$this->assertSame( array( 't' => "line1\nčao \u{2028}" ), json_decode( $out, true ) );
	}

	public function test_signed_tokens_verify_and_expire(): void {
		$token = Token::sign( array( 'cart', '12', 'r5' ), 2000, 'secret' );
		$this->assertSame( array( 'cart', '12', 'r5' ), Token::verify( $token, 1999, 'secret' ) );
		$this->assertNull( Token::verify( $token, 2001, 'secret' ), 'expired' );
		$this->assertNull( Token::verify( $token, 1999, 'other' ), 'another key' );
		$other = Token::sign( array( 'cart', '13', 'r5' ), 2000, 'secret' );
		$this->assertNull( Token::verify( explode( '.', $other )[0] . '.' . explode( '.', $token )[1], 1999, 'secret' ), 'changed payload' );
		$this->assertNull( Token::verify( 'garbage', 1999, 'secret' ) );
		$this->assertNull( Token::verify( '', 1999, 'secret' ) );
	}

	public function test_tokens_without_expiry_never_expire(): void {
		$token = Token::sign( array( 'email', 'a@b.c' ), 0, 'k' );
		$this->assertSame( array( 'email', 'a@b.c' ), Token::verify( $token, PHP_INT_MAX, 'k' ) );
	}
}
