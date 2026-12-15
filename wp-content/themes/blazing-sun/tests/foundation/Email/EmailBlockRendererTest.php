<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Email;

use BlazingSun\Email\EmailBlockRenderer;
use BlazingSun\Email\EmailTemplates;
use PHPUnit\Framework\TestCase;

final class EmailBlockRendererTest extends TestCase {

	protected function tearDown(): void {
		EmailBlockRenderer::set_values( array() );
	}

	public function test_every_block_is_a_presentation_table_with_inline_styles(): void {
		foreach ( EmailTemplates::BLOCKS as $block ) {
			$html = EmailBlockRenderer::render( $block, array( 'url' => 'https://example.com/a.png' ) );

			$this->assertStringStartsWith( '<table role="presentation"', $html, $block );
			$this->assertStringNotContainsString( 'class=', $html, $block . ': email clients drop stylesheets, so no classes.' );
		}
	}

	public function test_text_keeps_simple_formatting_and_drops_everything_else(): void {
		$html = EmailBlockRenderer::render( 'text', array( 'content' => 'Hi <strong>there</strong><script>alert(1)</script> <a href="https://example.com" onclick="x()">link</a>' ) );

		$this->assertStringContainsString( '<strong>there</strong>', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertStringContainsString( 'href="https://example.com"', $html );
	}

	public function test_placeholders_are_replaced_with_escaped_values(): void {
		EmailBlockRenderer::set_values(
			array(
				'sender_name' => '<b>Eve</b>',
				'code'        => '123456',
			)
		);

		$text = EmailBlockRenderer::render( 'text', array( 'content' => 'Hello {sender_name}, {unknown}' ) );
		$box  = EmailBlockRenderer::render( 'box', array( 'content' => '{code}' ) );

		$this->assertStringContainsString( 'Hello &lt;b&gt;Eve&lt;/b&gt;, {unknown}', $text );
		$this->assertStringContainsString( '123456', $box );
		$this->assertStringContainsString( 'monospace', $box );
	}

	public function test_button_links_to_a_placeholder_address_and_refuses_script_links(): void {
		EmailBlockRenderer::set_values( array( 'site_url' => 'https://example.com' ) );

		$good = EmailBlockRenderer::render(
			'button',
			array(
				'text' => 'Open <site>',
				'url'  => '{site_url}/login/',
			)
		);
		$bad  = EmailBlockRenderer::render(
			'button',
			array(
				'text' => 'Bad',
				'url'  => 'javascript:alert(1)',
			)
		);

		$this->assertStringContainsString( 'href="https://example.com/login/"', $good );
		$this->assertStringContainsString( 'Open &lt;site&gt;', $good );
		$this->assertStringNotContainsString( 'javascript', $bad );
	}

	public function test_quote_box_keeps_line_breaks_and_image_width_stays_inside_the_email(): void {
		$quote = EmailBlockRenderer::render(
			'box',
			array(
				'content' => 'Line',
				'variant' => 'quote',
			)
		);
		$image = EmailBlockRenderer::render(
			'image',
			array(
				'url'   => 'https://example.com/a.png',
				'alt'   => 'A "logo"',
				'width' => 5000,
			)
		);

		$this->assertStringContainsString( 'white-space:pre-wrap', $quote );
		$this->assertStringContainsString( 'width="536"', $image );
		$this->assertStringContainsString( 'alt="A &quot;logo&quot;"', $image );
		$this->assertSame( '', EmailBlockRenderer::render( 'image', array( 'url' => '' ) ), 'An image block without a picture prints nothing.' );
	}

	public function test_every_email_of_the_theme_has_a_label_and_a_starter_made_of_email_blocks_only(): void {
		$events = EmailTemplates::events();

		$this->assertArrayHasKey( 'activation_code', $events );
		$this->assertContains( 'code', $events['activation_code']['placeholders'] );
		foreach ( array_keys( $events ) as $event ) {
			$starter = EmailTemplates::starter( $event );
			$this->assertNotSame( '', $starter, $event );
			$this->assertSame( 0, preg_match( '/<!-- wp:(?!blazing-sun\/email-)/', $starter ), $event );
		}
	}
}
