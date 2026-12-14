<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use EnrolmentSync\Config;
use PDO;

/**
 * Builds configured PDO connections. Every connection pins the session to UTC so
 * TIMESTAMPTZ values round-trip as instants and comparisons never depend on the
 * server's local timezone.
 */
final class ConnectionFactory
{
    public function __construct(private readonly Config $config)
    {
    }

    public function make(): PDO
    {
        $pdo = new PDO(
            $this->config->dsn(),
            $this->config->dbUser,
            $this->config->dbPassword,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }
}
