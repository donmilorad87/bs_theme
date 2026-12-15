<?php
/**
 * Tests for SearchScorer: query words (accents, aliases, blacklist, minimum length), word matching (start / end of
 * word, close matches) and the weighted score of a product's fields.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\SearchScorer;
use PHPUnit\Framework\TestCase;

final class SearchScorerTest extends TestCase {

	private const WEIGHTS = array(
		'name'              => 6,
		'reference'         => 10,
		'description_short' => 1,
		'description'       => 1,
		'category'          => 3,
		'manufacturer'      => 3,
		'tag'               => 4,
		'attribute'         => 2,
		'feature'           => 2,
	);

	/**
	 * Scorer with the thirty bees defaults, changed by $settings.
	 *
	 * @param array<string,mixed>  $settings Settings to change.
	 * @param array<string,string> $aliases  Misspelling => word.
	 */
	private function scorer( array $settings = array(), array $aliases = array() ): SearchScorer {
		return new SearchScorer( $settings + array( 'weights' => self::WEIGHTS ), $aliases );
	}

	public function testWordsAreLowerCasedWithoutAccentsAndPunctuation(): void {
		$this->assertSame( array( 'creme', 'brulee', 'zuta', 'sljiva' ), $this->scorer()->words( 'Crème BRÛLÉE, žuta šljiva!' ) );
		$this->assertSame( array( 'demo1', 'tshirt' ), $this->scorer()->words( 'demo_1 T-shirt' ), 'dots, dashes and underscores inside a word join it' );
		$this->assertSame( array(), $this->scorer()->words( '   ' ) );
	}

	public function testShortAndBlacklistedWordsAreDropped(): void {
		$scorer = $this->scorer(
			array(
				'min_length' => 3,
				'blacklist'  => 'the|Für|and',
			)
		);
		$this->assertSame( array( 'shirt', 'blue' ), $scorer->words( 'the shirt in blue and fur' ) );
		$this->assertSame( array( 'go' ), $this->scorer( array( 'min_length' => 2 ) )->words( 'go a' ) );
	}

	public function testAliasesReplaceAMisspelledWord(): void {
		$scorer = $this->scorer(
			array(),
			array(
				'Blose' => 'blouse',
				'tee'   => 'T-shirt top',
			)
		);
		$this->assertSame( array( 'blouse', 'white' ), $scorer->words( 'blose white' ) );
		$this->assertSame( array( 'tshirt', 'top' ), $scorer->words( 'TEE' ) );
	}

	public function testEveryWordMustMatchAndWeightsAddUp(): void {
		$scorer  = $this->scorer();
		$product = array(
			'name'      => 'Printed summer dress',
			'reference' => 'demo_5',
			'category'  => 'Dresses Summer Dresses',
			'feature'   => 'Cotton',
		);
		$this->assertSame( 6 + 3, $scorer->score( $product, $scorer->words( 'summer' ) ) );
		$this->assertSame( 6 + 2, $scorer->score( $product, $scorer->words( 'printed cotton' ) ) );
		$this->assertSame( 0, $scorer->score( $product, $scorer->words( 'summer blouse' ) ), 'a word found nowhere rules the product out' );
		$this->assertSame( 10, $scorer->score( $product, $scorer->words( 'DEMO_5' ) ), 'a reference is found as typed' );
		$this->assertSame( 0, $scorer->score( $product, array() ) );
	}

	public function testWeightZeroLeavesAFieldOut(): void {
		$weights         = self::WEIGHTS;
		$weights['name'] = 0;
		$scorer          = $this->scorer( array( 'weights' => $weights ) );
		$this->assertSame( 0, $scorer->score( array( 'name' => 'Blouse' ), array( 'blouse' ) ) );
		$this->assertSame( array( 'reference', 'description_short', 'description', 'category', 'manufacturer', 'tag', 'attribute', 'feature' ), $scorer->fields() );
	}

	public function testWordBeginningOnlyByDefault(): void {
		$product = array( 'name' => 'Blouse bookcase' );
		$this->assertGreaterThan( 0, $this->scorer()->score( $product, array( 'blou' ) ) );
		$this->assertSame( 0, $this->scorer()->score( $product, array( 'lous' ) ) );
		$this->assertGreaterThan( 0, $this->scorer( array( 'within_word' => true ) )->score( $product, array( 'lous' ) ), 'search within word' );
	}

	public function testExactEndOfWord(): void {
		$product = array( 'name' => 'Bookcase' );
		$exact   = $this->scorer( array( 'exact_end' => true ) );
		$this->assertGreaterThan( 0, $this->scorer()->score( $product, array( 'book' ) ) );
		$this->assertSame( 0, $exact->score( $product, array( 'book' ) ), 'book no longer finds bookcase' );
		$this->assertGreaterThan( 0, $exact->score( array( 'name' => 'Book' ), array( 'book' ) ) );
		$both = $this->scorer(
			array(
				'exact_end'   => true,
				'within_word' => true,
			)
		);
		$this->assertGreaterThan( 0, $both->score( $product, array( 'case' ) ), 'both on: the word ends with what was typed' );
	}

	public function testCloseMatchesOnlyWhenAsked(): void {
		$scorer  = $this->scorer();
		$product = array( 'name' => 'Faded short sleeves t-shirt' );
		$this->assertSame( 0, $scorer->score( $product, array( 'sleves' ) ) );
		$this->assertSame( 6, $scorer->score( $product, array( 'sleves' ), true ), 'one letter missing' );
		$this->assertSame( 6, $scorer->score( $product, array( 'tshrit' ), true ), 'two letters swapped' );
		$this->assertSame( 0, $scorer->score( $product, array( 'shoes' ), true ), 'a different word is not close' );
		$this->assertSame( 0, $scorer->score( $product, array( 'ted' ), true ), 'short words must match exactly' );
	}

	public function testLikeTermsCoverJoinedWordsAndTheirParts(): void {
		$scorer = $this->scorer();
		$this->assertSame( array( 'demo5', 'demo' ), $scorer->like_terms( 'demo_5' ) );
		$this->assertSame( array( 'blouse', 'blo', 'use' ), $scorer->like_terms( 'blouse', true ), 'close matches add both halves of each word' );
		$this->assertSame( array(), $scorer->like_terms( 'a' ) );
	}

	public function testFieldTextIsCleaned(): void {
		$scorer = $this->scorer();
		$this->assertSame( 1, $scorer->score( array( 'description' => '<p>Soft&nbsp;<strong>cotton</strong></p>' ), array( 'cotton' ) ) );
		$this->assertSame( 2, $scorer->score( array( 'description' => 'cotton, Cotton' ), array( 'cotton' ) ), 'every occurrence counts, as in the thirty bees index' );
		$this->assertSame( 6, $scorer->score( array( 'name' => 'Crème brûlée' ), $scorer->words( 'creme' ) ) );
	}
}
