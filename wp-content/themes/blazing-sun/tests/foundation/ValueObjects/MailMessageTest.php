<?php
/**
 * Tests for the MailMessage value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\ValueObjects;

use BlazingSun\ValueObjects\MailMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MailMessageTest extends TestCase {

	public function test_constructor_accepts_minimum_valid_message(): void {
		$msg = new MailMessage( 'a@b.com', 'Hello', '<p>Body</p>' );
		$this->assertSame( 'a@b.com', $msg->to_email );
		$this->assertSame( 'Hello', $msg->subject );
		$this->assertSame( '<p>Body</p>', $msg->body_html );
		$this->assertSame( array(), $msg->attachments );
		$this->assertNull( $msg->reply_to );
	}

	public function test_constructor_accepts_attachments_and_reply_to(): void {
		$msg = new MailMessage(
			'to@example.com',
			'Subj',
			'Body',
			array( '/tmp/a.pdf', '/tmp/b.pdf' ),
			'reply@example.com',
		);
		$this->assertSame( array( '/tmp/a.pdf', '/tmp/b.pdf' ), $msg->attachments );
		$this->assertSame( 'reply@example.com', $msg->reply_to );
	}

	public function test_constructor_rejects_invalid_email(): void {
		$this->expectException( InvalidArgumentException::class );
		new MailMessage( 'not-an-email', 'S', 'B' );
	}

	public function test_constructor_rejects_empty_subject(): void {
		$this->expectException( InvalidArgumentException::class );
		new MailMessage( 'a@b.com', '', 'B' );
	}

	public function test_constructor_rejects_empty_body(): void {
		$this->expectException( InvalidArgumentException::class );
		new MailMessage( 'a@b.com', 'S', '' );
	}

	public function test_constructor_rejects_invalid_reply_to(): void {
		$this->expectException( InvalidArgumentException::class );
		new MailMessage( 'a@b.com', 'S', 'B', array(), 'not-an-email' );
	}

	public function test_constructor_rejects_empty_attachment_path(): void {
		$this->expectException( InvalidArgumentException::class );
		new MailMessage( 'a@b.com', 'S', 'B', array( '' ) );
	}
}
