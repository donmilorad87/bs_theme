<?php
/**
 * Who is the author and the fact checker of a page.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

use BlazingSun\Authors\Service\AuthorshipService;
use BlazingSun\Authors\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers AuthorshipService.
 */
final class AuthorshipServiceTest extends TestCase {

	private AuthorshipService $service;

	protected function setUp(): void {
		$GLOBALS['bs_authors_test_posts']   = array();
		$GLOBALS['bs_authors_test_options'] = array(
			Settings::OPTION => array(
				'default_author'       => 1,
				'default_fact_checker' => 2,
			),
		);
		bs_authors_test_add_author( 1, 'Default Author' );
		bs_authors_test_add_author( 2, 'Default Checker', array( 'roles' => array( 'fact_checker' ) ) );
		bs_authors_test_add_author( 3, 'Other Author', array( 'roles' => array( 'author', 'fact_checker' ) ) );
		$this->service = new AuthorshipService();
	}

	public function test_a_page_without_its_own_choice_gets_the_defaults(): void {
		bs_authors_test_add_page( 10 );

		$this->assertSame( 'Default Author', $this->service->author( 10 )->get_name() );
		$this->assertSame( 'Default Checker', $this->service->fact_checker( 10 )->get_name() );
	}

	public function test_a_page_can_choose_its_own_author_and_fact_checker(): void {
		bs_authors_test_add_page(
			10,
			'post',
			array(
				Settings::META_AUTHOR       => 3,
				Settings::META_FACT_CHECKER => 3,
			)
		);

		$this->assertSame( 'Other Author', $this->service->author( 10 )->get_name() );
		$this->assertSame( 'Other Author', $this->service->fact_checker( 10 )->get_name() );
	}

	public function test_a_choice_that_is_gone_or_has_the_wrong_role_falls_back_to_the_default(): void {
		bs_authors_test_add_page(
			10,
			'post',
			array(
				Settings::META_AUTHOR       => 99,
				// Author 1 is not a fact checker.
				Settings::META_FACT_CHECKER => 1,
			)
		);

		$this->assertSame( 'Default Author', $this->service->author( 10 )->get_name() );
		$this->assertSame( 'Default Checker', $this->service->fact_checker( 10 )->get_name() );
	}

	public function test_fact_checkers_can_be_switched_off_for_the_whole_site_but_authors_cannot(): void {
		$GLOBALS['bs_authors_test_options'][ Settings::OPTION ]['show_fact_checker'] = '0';
		bs_authors_test_add_page( 10, 'post', array( Settings::META_FACT_CHECKER => 3 ) );

		$this->assertNull( $this->service->fact_checker( 10 ) );
		$this->assertNotNull( $this->service->author( 10 ) );
	}

	public function test_only_the_chosen_content_types_have_authors(): void {
		bs_authors_test_add_page( 10, 'product' );

		$this->assertNull( $this->service->author( 10 ) );
		$this->assertNull( $this->service->fact_checker( 10 ) );
		$this->assertNull( $this->service->author( 404 ) );
	}

	public function test_no_default_means_no_author(): void {
		$GLOBALS['bs_authors_test_options'] = array();
		bs_authors_test_add_page( 10 );

		$this->assertNull( $this->service->author( 10 ) );
	}
}
