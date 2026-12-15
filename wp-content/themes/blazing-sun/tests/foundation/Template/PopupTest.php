<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Template;

use BlazingSun\Template\Popup;
use PHPUnit\Framework\TestCase;

final class PopupTest extends TestCase {

	public function test_default_popup_is_a_centred_dialog_with_heading_close_button_and_swipe_bar(): void {
		$html = Popup::render(
			array(
				'id'      => 'bs-pop-1',
				'title'   => 'Size <guide>',
				'content' => '<p>Body</p>',
			)
		);

		$this->assertStringContainsString( '<dialog id="bs-pop-1" class="bs-pop" data-bs-popup="center" aria-labelledby="bs-pop-1-t">', $html );
		$this->assertStringContainsString( '<h2 id="bs-pop-1-t" class="bs-pop-t">Size &lt;guide&gt;</h2>', $html );
		$this->assertStringContainsString( 'data-bs-popup-close', $html );
		$this->assertStringContainsString( 'data-bs-popup-drag', $html );
		$this->assertStringContainsString( '<div class="bs-pop-bd"><p>Body</p></div>', $html );
		$this->assertStringNotContainsString( 'data-bs-popup-open', $html );
		$this->assertStringNotContainsString( 'data-bs-popup-auto', $html );
	}

	public function test_locked_popup_has_no_close_button_and_no_swipe_bar(): void {
		$html = Popup::render(
			array(
				'id'      => 'gdpr',
				'title'   => 'Cookies',
				'content' => '',
				'locked'  => true,
				'auto'    => true,
			)
		);

		$this->assertStringContainsString( ' data-bs-popup-locked data-bs-popup-auto>', $html );
		$this->assertStringNotContainsString( 'data-bs-popup-close', $html );
		$this->assertStringNotContainsString( 'data-bs-popup-drag', $html );
	}

	public function test_corner_position_is_kept_and_an_unknown_one_falls_back_to_centre(): void {
		$corner  = Popup::render(
			array(
				'id'       => 'a',
				'title'    => 't',
				'content'  => '',
				'position' => 'bottom-left',
			)
		);
		$unknown = Popup::render(
			array(
				'id'       => 'a',
				'title'    => 't',
				'content'  => '',
				'position' => '"><script>',
			)
		);

		$this->assertStringContainsString( 'data-bs-popup="bottom-left"', $corner );
		$this->assertStringContainsString( 'data-bs-popup="center"', $unknown );
	}

	public function test_button_label_prints_an_escaped_opener_for_the_same_id(): void {
		$html = Popup::render(
			array(
				'id'      => 'a',
				'title'   => 't',
				'content' => '',
				'button'  => 'Open "it"',
			)
		);

		$this->assertStringStartsWith( '<button type="button" class="bs-pop-open wp-element-button" data-bs-popup-open="a"', $html );
		$this->assertStringContainsString( '>Open &quot;it&quot;</button><dialog id="a"', $html );
	}

	public function test_empty_or_unusable_id_renders_nothing(): void {
		$this->assertSame(
			'',
			Popup::render(
				array(
					'title'   => 't',
					'content' => 'c',
				)
			)
		);
		$this->assertSame(
			'',
			Popup::render(
				array(
					'id'      => '"> <',
					'title'   => 't',
					'content' => 'c',
				)
			)
		);
	}
}
