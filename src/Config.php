<?php

declare(strict_types=1);

namespace EnrolmentSync;

/**
 * Application configuration, sourced entirely from the environment (never
 * hard-coded). A local `.env` file is loaded if present; real environment
 * variables always win. See .env.example for the recognised keys.
 */
final class Config
{
    public function __construct(
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbUser,
        public readonly string $dbPassword,
        public readonly string $dbName,
        public readonly string $sourceTimezone,
        public readonly string $logPath,
        public readonly string $uploadDir,
        public readonly int $previewTtlSeconds,
        public readonly int $maxUploadBytes,
    ) {
    }

    public static function fromEnv(?string $envFile = null): self
    {
        $envFile ??= dirname(__DIR__) . '/.env';
        if (is_readable($envFile)) {
            self::loadDotEnv($envFile);
        }

        return new self(
            dbHost: self::str('DB_HOST', 'localhost'),
            dbPort: self::int('DB_PORT', 5432),
            dbUser: self::str('DB_USER', 'sync'),
            dbPassword: self::str('DB_PASSWORD', 'sync'),
            dbName: self::str('DB_NAME', 'sync'),
            sourceTimezone: self::str('SYNC_TIMEZONE', 'Pacific/Auckland'),
            logPath: self::str('SYNC_LOG_PATH', 'logs/import-log.jsonl'),
            uploadDir: self::str('SYNC_UPLOAD_DIR', 'var/uploads'),
            previewTtlSeconds: self::int('SYNC_PREVIEW_TTL_SECONDS', 900),
            maxUploadBytes: self::int('SYNC_MAX_UPLOAD_BYTES', 67108864),
        );
    }

    public function dsn(): string
    {
        return sprintf('pgsql:host=%s;port=%d;dbname=%s', $this->dbHost, $this->dbPort, $this->dbName);
    }

    private static function str(string $key, string $default): string
    {
        $value = getenv($key);

        return $value === false || $value === '' ? $default : $value;
    }

    private static function int(string $key, int $default): int
    {
        $value = getenv($key);

        return $value === false || $value === '' ? $default : (int) $value;
    }

    /** Populate getenv() from a KEY=VALUE file without overriding real env vars. */
    private static function loadDotEnv(string $file): void
    {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\"'");
            if (getenv($key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }
}
