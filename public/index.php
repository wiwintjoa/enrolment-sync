<?php

declare(strict_types=1);

/**
 * HTTP front controller. Run with: php -S 0.0.0.0:8000 -t public public/index.php
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use EnrolmentSync\Application\Application;
use EnrolmentSync\Config;
use EnrolmentSync\Http\Kernel;
use EnrolmentSync\Http\Request;
use Throwable;

$config = Config::fromEnv();

try {
    $app = new Application($config);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => ['code' => 'server_error', 'message' => 'Cannot connect to the database']]);

    return;
}

(new Kernel($app, $config))->handle(Request::fromGlobals());
