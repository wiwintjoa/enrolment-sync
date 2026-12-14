#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Optional MCP stdio server. Newline-delimited JSON-RPC 2.0 on stdin/stdout.
 *   php mcp/server.php
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use EnrolmentSync\Application\Application;
use EnrolmentSync\Config;
use EnrolmentSync\Mcp\Server;
use Throwable;

try {
    $server = new Server(new Application(Config::fromEnv()));
} catch (Throwable $e) {
    fwrite(STDERR, "error: cannot start MCP server: {$e->getMessage()}\n");
    exit(1);
}

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }

    $response = $server->handle($line);
    if ($response !== null) {
        echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    }
}
