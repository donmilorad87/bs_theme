<?php
/**
 * Tests for TextExtractor.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Tests;

use BlazingSun\ReadPage\Service\TextExtractor;
use PHPUnit\Framework\TestCase;

final class TextExtractorTest extends TestCase {

	private TextExtractor $extractor;

	protected function setUp(): void {
		$this->extractor = new TextExtractor();
	}

	public function testEndsEveryBlockWithPunctuation(): void {
		$this->assertSame( 'Title. First paragraph. Second one!', $this->extractor->extract( '<h1>Title</h1><p>First paragraph</p><p>Second one!</p>' ) );
	}

	public function testSkipsCodeThePlayerAndMarkedNodes(): void {
		$html = '<p>Keep</p><script>alert(1)</script><style>p{}</style><noscript>no</noscript>'
			. '<div class="x bs-read-page y">Listen</div><div data-bs-no-read>Ad</div><p>this</p>';
		$this->assertSame( 'Keep. this.', $this->extractor->extract( $html ) );
	}

	public function testKeepsNonAsciiText(): void {
		$this->assertSame( 'Čitaj ovaj članak, šta god.', $this->extractor->extract( '<p>Čitaj ovaj članak, šta god</p>' ) );
	}

	public function testCollapsesWhitespace(): void {
		$this->assertSame( 'a b c.', $this->extractor->extract( "<p>a \n\t b   c</p>" ) );
	}

	public function testEmptyAndTagOnlyInputGivesEmptyString(): void {
		$this->assertSame( '', $this->extractor->extract( '' ) );
		$this->assertSame( '', $this->extractor->extract( "  \n " ) );
		$this->assertSame( '', $this->extractor->extract( '<div><img src="a.png"></div>' ) );
	}

	public function testPlainTextWithoutTags(): void {
		$this->assertSame( 'Just a title.', $this->extractor->extract( 'Just a title' ) );
	}

	public function testBrokenHtmlDoesNotThrow(): void {
		$this->assertSame( 'Open. tag.', $this->extractor->extract( '<p>Open<div>tag</p></span>' ) );
	}

	public function testChunksNeverCutWordsOrExceedTheLimit(): void {
		$text   = trim( str_repeat( 'word another ', 400 ) );
		$chunks = $this->extractor->chunks( $text, 100 );

		$this->assertGreaterThan( 1, count( $chunks ) );
		foreach ( $chunks as $chunk ) {
			$this->assertLessThanOrEqual( 100, mb_strlen( $chunk ) );
		}
		$this->assertSame( $text, implode( ' ', $chunks ) );
	}

	public function testChunkLimitCountsCharactersNotBytes(): void {
		$this->assertSame( array( 'ččč ččč', 'ččč' ), $this->extractor->chunks( 'ččč ččč ččč', 7 ) );
	}

	public function testShortTextIsOneChunkAndEmptyTextIsNone(): void {
		$this->assertSame( array( 'short text' ), $this->extractor->chunks( 'short text' ) );
		$this->assertSame( array(), $this->extractor->chunks( '   ' ) );
	}

	public function testWordLongerThanTheLimitBecomesItsOwnChunk(): void {
		$this->assertSame( array( 'a', 'bbbbbbbbbb', 'c' ), $this->extractor->chunks( 'a bbbbbbbbbb c', 5 ) );
	}
}
