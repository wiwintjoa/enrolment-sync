<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Config;
use EnrolmentSync\Domain\Import\Batch;
use EnrolmentSync\Infrastructure\Csv\CsvFileSource;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base for PostgreSQL-backed tests. Requires a reachable database (see README:
 * run the integration suite inside `docker compose`). Each test starts from an
 * empty schema.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected PDO $pdo;
    protected Application $app;

    /** @var list<string> */
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        $this->app = new Application(Config::fromEnv());
        $this->pdo = $this->app->pdo();
        $this->app->createSchema();
        $this->pdo->exec('TRUNCATE enrolments, enrolment_history, import_rows, import_batches RESTART IDENTITY CASCADE');
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $f) {
            @unlink($f);
        }
        $this->tmpFiles = [];
    }

    protected function writeCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'enrol') . '.csv';
        file_put_contents($path, $contents);
        $this->tmpFiles[] = $path;

        return $path;
    }

    protected function preview(string $path): Batch
    {
        return $this->app->previewImport()->run(new CsvFileSource($path, basename($path)));
    }

    protected function enrolmentCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM enrolments')->fetchColumn();
    }

    protected function findEnrolment(string $email, string $course): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM enrolments WHERE email = ? AND course_code = ?');
        $stmt->execute([$email, $course]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Build a well-formed data row (no header) for fixture files. */
    protected function row(
        string $email,
        string $first,
        string $last,
        string $course,
        string $role,
        string $status,
        string $starts = '2026-03-11T09:00:00',
        string $ends = '2026-11-11T17:00:00',
        string $su = '2026-02-11T08:00:00'
    ): string {
        return implode(',', [$email, $first, $last, $course, $role, $starts, $ends, $status, $su, '']);
    }

    protected function header(): string
    {
        return 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes';
    }
}
