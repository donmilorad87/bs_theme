<?php
/**
 * Author model.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

use BlazingSun\Authors\Model\Author;
use PHPUnit\Framework\TestCase;

/**
 * Covers Author.
 */
final class AuthorTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['bs_authors_test_posts'] = array();
	}

	public function test_a_published_author_is_loaded_with_its_profile(): void {
		bs_authors_test_add_author(
			5,
			'Jack Campion',
			array(
				'job_title' => 'Casino Editor',
				'roles'     => array( 'author', 'fact_checker' ),
				'socials'   => array( 'linkedin' => 'https://linkedin.com/in/jack' ),
			)
		);
		$GLOBALS['bs_authors_test_posts'][5]['image'] = 'https://example.com/jack.png';

		$author = Author::find( 5 );

		$this->assertNotNull( $author );
		$this->assertSame( 'Jack Campion', $author->get_name() );
		$this->assertSame( 'Casino Editor', $author->get_job_title() );
		$this->assertTrue( $author->has_role( Author::ROLE_FACT_CHECKER ) );
		$this->assertSame( array( 'linkedin' => 'https://linkedin.com/in/jack' ), $author->get_socials() );
		$this->assertSame( 'https://example.com/jack.png', $author->get_image() );
		$this->assertSame( 'https://example.com/authors/5/', $author->get_url() );
	}

	public function test_drafts_other_post_types_and_missing_posts_are_not_authors(): void {
		bs_authors_test_add_author( 5, 'Draft', array(), 'draft' );
		bs_authors_test_add_page( 6, 'page' );

		$this->assertNull( Author::find( 5 ) );
		$this->assertNull( Author::find( 6 ) );
		$this->assertNull( Author::find( 7 ) );
		$this->assertNull( Author::find( 0 ) );
	}

	public function test_profile_is_whitelisted(): void {
		$clean = Author::sanitize_profile(
			array(
				'job_title'   => '<b>Editor</b>',
				'description' => "Line one\n<script>x</script>",
				'roles'       => array( 'fact_checker', 'admin' ),
				'socials'     => array(
					'linkedin' => 'https://linkedin.com/in/x',
					'x'        => 'javascript:alert(1)',
					'myspace'  => 'https://myspace.com/x',
				),
				'expertise'   => "Slots\n\n <i>Poker</i> \n",
				'evil'        => 'x',
			)
		);

		$this->assertSame( 'Editor', $clean['job_title'] );
		$this->assertStringNotContainsString( '<', $clean['description'] );
		$this->assertSame( array( 'fact_checker' ), $clean['roles'] );
		$this->assertSame( array( 'linkedin' => 'https://linkedin.com/in/x' ), $clean['socials'] );
		$this->assertSame( array( 'Slots', 'Poker' ), $clean['expertise'] );
		$this->assertArrayNotHasKey( 'evil', $clean );
	}

	public function test_a_profile_without_a_role_is_an_author(): void {
		$this->assertSame( array( 'author' ), Author::sanitize_profile( array() )['roles'] );
		$this->assertSame( array( 'author' ), Author::sanitize_profile( array( 'roles' => array( '' ) ) )['roles'] );
	}
}
