<?php

declare(strict_types=1);

namespace EnrolmentSync\Http\Middleware;

/**
 * Permissive CORS for local development so the Vite UI (port 5173) can call the API
 * (port 8000). Tighten the origin allow-list for any non-local deployment.
 */
final class Cors
{
    public static function apply(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
    }

    /** Returns true when the request was a preflight and has been fully handled. */
    public static function handlePreflight(string $method): bool
    {
        if ($method !== 'OPTIONS') {
            return false;
        }
        http_response_code(204);

        return true;
    }
}
