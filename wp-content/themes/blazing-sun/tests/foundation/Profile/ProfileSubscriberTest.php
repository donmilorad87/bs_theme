<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Profile;

use BlazingSun\Profile\ProfileSections;
use BlazingSun\Profile\ProfileSubscriber;
use PHPUnit\Framework\TestCase;

final class ProfileSubscriberTest extends TestCase {

	public function test_each_profile_page_gets_a_rule_for_its_sub_paths(): void {
		$rules = ProfileSubscriber::rules( array( 'profile', 'en/profile' ) );

		$this->assertSame(
			array(
				'^profile/(.+?)/?$'    => 'index.php?pagename=profile&' . ProfileSections::QUERY_VAR . '=$matches[1]',
				'^en/profile/(.+?)/?$' => 'index.php?pagename=en/profile&' . ProfileSections::QUERY_VAR . '=$matches[1]',
			),
			$rules
		);
	}

	public function test_page_paths_are_quoted_and_empty_ones_skipped(): void {
		$rules = ProfileSubscriber::rules( array( '', 'my.profile' ) );

		$this->assertSame( array( '^my\.profile/(.+?)/?$' ), array_keys( $rules ) );
		$this->assertMatchesRegularExpression( '#' . array_key_first( $rules ) . '#', 'my.profile/orders/12/' );
		$this->assertDoesNotMatchRegularExpression( '#' . array_key_first( $rules ) . '#', 'myxprofile/orders/' );
	}

	public function test_query_var_is_public(): void {
		$this->assertContains( ProfileSections::QUERY_VAR, ( new ProfileSubscriber() )->query_vars( array( 'p' ) ) );
	}
}
