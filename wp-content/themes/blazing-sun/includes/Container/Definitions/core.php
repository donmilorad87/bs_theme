<?php
/**
 * Core container definitions.
 *
 * Maps the foundation interfaces (Logger, Mailer, repositories) to their
 * default implementations. Per-feature definition files override or add
 * services on top of these defaults.
 *
 * @package BlazingSun\Container\Definitions
 */

declare(strict_types=1);

use BlazingSun\Contracts\Filesystem\Filesystem;
use BlazingSun\Contracts\Http\HttpClient;
use BlazingSun\Contracts\Logger\Logger;
use BlazingSun\Contracts\Repository\OptionRepository;
use BlazingSun\Contracts\Repository\PostRepository;
use BlazingSun\Contracts\Repository\UserMetaRepository;
use BlazingSun\Infrastructure\Filesystem\WordPressFilesystem;
use BlazingSun\Infrastructure\Http\WpHttpClient;
use BlazingSun\Infrastructure\Logger\WpDebugLogger;
use BlazingSun\Infrastructure\Repository\WpOptionRepository;
use BlazingSun\Infrastructure\Repository\WpPostRepository;
use BlazingSun\Infrastructure\Repository\WpUserMetaRepository;

use function DI\autowire;

return array(
	Filesystem::class         => autowire( WordPressFilesystem::class ),
	HttpClient::class         => autowire( WpHttpClient::class ),
	Logger::class             => autowire( WpDebugLogger::class ),
	OptionRepository::class   => autowire( WpOptionRepository::class ),
	PostRepository::class     => autowire( WpPostRepository::class ),
	UserMetaRepository::class => autowire( WpUserMetaRepository::class ),
);
