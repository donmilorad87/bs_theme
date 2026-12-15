<?php
/**
 * HttpResponse — outcome of an HttpClient call.
 *
 * @package BlazingSun\Contracts\Http
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Http;

final class HttpResponse {

	public function __construct(
		public readonly int $status_code,
		public readonly string $body,
		public readonly array $headers = array(),
		public readonly ?string $error = null,
	) {}

	public function is_success(): bool {
		return null === $this->error && $this->status_code >= 200 && $this->status_code < 300;
	}

	public function failed(): bool {
		return ! $this->is_success();
	}
}
