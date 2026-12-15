<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Cache;

use BlazingSun\Cache\Attributes\CacheableResponse;
use BlazingSun\RestApi\Endpoints\BlogQuery;
use BlazingSun\RestApi\Endpoints\GetTranslations;
use BlazingSun\RestApi\Endpoints\ResolveTranslation;
use BlazingSun\RestApi\Endpoints\SearchQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The response cache key is built from the `vary` list. A name there that
 * is not a real request parameter is silently ignored, so two different
 * requests share one cached answer.
 */
final class CacheableResponseVaryTest extends TestCase {

	public static function endpoints(): array {
		return array(
			array( BlogQuery::class ),
			array( SearchQuery::class ),
			array( GetTranslations::class ),
			array( ResolveTranslation::class ),
		);
	}

	#[DataProvider( 'endpoints' )]
	public function test_every_vary_field_is_a_registered_parameter( string $endpoint_class ): void {
		$GLOBALS['bs_test_rest_routes'] = array();
		( new $endpoint_class() )->register();

		$route      = reset( $GLOBALS['bs_test_rest_routes'] );
		$parameters = array_keys( $route['args'] ?? array() );

		$attributes = ( new ReflectionMethod( $endpoint_class, 'handle' ) )->getAttributes( CacheableResponse::class );
		$this->assertNotEmpty( $attributes, $endpoint_class . '::handle() should be cacheable.' );

		foreach ( $attributes[0]->newInstance()->vary as $field ) {
			$this->assertContains( $field, $parameters, $endpoint_class . " varies its cache on '{$field}', which is not a request parameter." );
		}
	}
}
