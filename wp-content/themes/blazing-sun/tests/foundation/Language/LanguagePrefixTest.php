<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Language;

use BlazingSun\Theme\Language\LanguageRoutingSubscriber;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A link that already sits under one language must not get the current
 * language added in front (the /sr/en/author/ bug).
 */
final class LanguagePrefixTest extends TestCase {

	private function prefix( string $url, string $lang ): string {
		$method = new ReflectionMethod( LanguageRoutingSubscriber::class, 'prefix_url_with_language' );
		return (string) $method->invoke( new LanguageRoutingSubscriber(), $url, $lang );
	}

	public function test_unprefixed_link_gets_the_language(): void {
		$this->assertSame( 'https://example.com/sr/author/', $this->prefix( 'https://example.com/author/', 'sr' ) );
	}

	public function test_link_in_the_same_language_is_unchanged(): void {
		$this->assertSame( 'https://example.com/sr/autor/', $this->prefix( 'https://example.com/sr/autor/', 'sr' ) );
	}

	public function test_link_under_another_language_is_not_double_prefixed(): void {
		/* 'en' is the enabled language in the test environment. */
		$this->assertSame( 'https://example.com/en/author/', $this->prefix( 'https://example.com/en/author/', 'sr' ) );
	}

	public function test_a_slug_that_only_starts_like_a_language_is_still_prefixed(): void {
		$this->assertSame( 'https://example.com/sr/english-posts/', $this->prefix( 'https://example.com/english-posts/', 'sr' ) );
	}
}
