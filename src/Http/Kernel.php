<?php

declare(strict_types=1);

namespace EnrolmentSync\Http;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Application\Exception\ImportException;
use EnrolmentSync\Config;
use EnrolmentSync\Http\Controller\HealthController;
use EnrolmentSync\Http\Controller\ImportController;
use EnrolmentSync\Http\Middleware\Cors;
use EnrolmentSync\Infrastructure\Csv\CsvException;
use Throwable;

/**
 * Routes requests to thin controllers and maps exceptions to consistent JSON
 * errors. Business rules never live here.
 */
final class Kernel
{
    private const BATCH_ID = '[0-9a-f]{32}';

    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
    ) {
    }

    public function handle(Request $req): void
    {
        Cors::apply();
        if (Cors::handlePreflight($req->method)) {
            return;
        }

        try {
            $this->route($req);
        } catch (ImportException $e) {
            Response::error($e->errorCode, $e->getMessage(), $e->httpStatus);
        } catch (CsvException $e) {
            Response::error('invalid_file', $e->getMessage(), 400);
        } catch (Throwable $e) {
            Response::error('server_error', 'Internal error: ' . $e->getMessage(), 500);
        }
    }

    private function route(Request $req): void
    {
        $path = rtrim($req->path, '/');
        $path = $path === '' ? '/' : $path;
        $method = $req->method;

        if ($method === 'GET' && $path === '/api/health') {
            (new HealthController($this->app))->handle();

            return;
        }

        if ($method === 'POST' && $path === '/api/imports/preview') {
            $this->imports()->preview($req);

            return;
        }

        if (preg_match('#^/api/imports/(' . self::BATCH_ID . ')$#', $path, $g) === 1) {
            $this->only('GET', $method, fn () => $this->imports()->show($g[1]));

            return;
        }

        if (preg_match('#^/api/imports/(' . self::BATCH_ID . ')/rows$#', $path, $g) === 1) {
            $this->only('GET', $method, fn () => $this->imports()->rows($req, $g[1]));

            return;
        }

        if (preg_match('#^/api/imports/(' . self::BATCH_ID . ')/apply$#', $path, $g) === 1) {
            $this->only('POST', $method, fn () => $this->imports()->apply($g[1]));

            return;
        }

        if (preg_match('#^/api/imports/(' . self::BATCH_ID . ')/rejects\.csv$#', $path, $g) === 1) {
            $this->only('GET', $method, fn () => $this->imports()->rejects($g[1]));

            return;
        }

        Response::error('not_found', 'Endpoint not found', 404);
    }

    /**
     * @param callable(): void $fn
     */
    private function only(string $allowed, string $actual, callable $fn): void
    {
        if ($actual !== $allowed) {
            throw new ImportException("Method not allowed; expected {$allowed}", 'method_not_allowed', 405);
        }
        $fn();
    }

    private function imports(): ImportController
    {
        return new ImportController($this->app, $this->config);
    }
}
