<?php

declare(strict_types=1);

namespace EnrolmentSync\Http;

/**
 * Immutable view of an incoming HTTP request, normalised from PHP superglobals.
 */
final class Request
{
    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>|null $upload the 'file' entry from $_FILES
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly ?array $upload,
        public readonly array $headers,
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);

        return new self(
            method: strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            path: is_string($path) ? $path : '/',
            query: $_GET ?? [],
            upload: $_FILES['file'] ?? null,
            headers: function_exists('getallheaders') ? (array) getallheaders() : [],
        );
    }

    public function str(string $key, ?string $default = null): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }
}
