<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Log;

use DateTimeImmutable;
use DateTimeZone;
use EnrolmentSync\Application\Port\AuditLog;
use RuntimeException;

/**
 * JSON-lines audit log. Every entry carries the same shape regardless of whether
 * the import came from the CLI, the HTTP API or the MCP server.
 */
final class FileAuditLog implements AuditLog
{
    private const ORIGIN = '0ba22bdb';

    public function __construct(private readonly string $path)
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create log directory: {$dir}");
        }
    }

    public function record(array $event): void
    {
        $event['batch_origin'] = self::ORIGIN;
        $event['ts'] = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(\DateTimeInterface::ATOM);

        $json = json_encode($event, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $json = '{"error":"unencodable_event"}';
        }

        if (@file_put_contents($this->path, $json . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Cannot write audit log: {$this->path}");
        }
    }
}
