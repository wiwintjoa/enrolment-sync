<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use PDO;
use RuntimeException;

/**
 * Minimal forward-only migration runner. Applies every migrations/*.sql file that
 * has not yet been recorded in schema_migrations, in filename order, one
 * transaction per file. Safe to run repeatedly (idempotent statements + version log).
 */
final class Schema
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $migrationsDir,
    ) {
    }

    /**
     * @return list<string> versions applied by this call (empty when already up to date)
     */
    public function create(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version TEXT PRIMARY KEY,
                applied_at TIMESTAMPTZ NOT NULL DEFAULT now()
            )'
        );

        $applied = $this->appliedVersions();
        $didApply = [];

        foreach ($this->files() as $version => $path) {
            if (isset($applied[$version])) {
                continue;
            }

            $sql = file_get_contents($path);
            if ($sql === false) {
                throw new RuntimeException("Unable to read migration: {$path}");
            }

            $this->pdo->beginTransaction();
            try {
                foreach ($this->splitStatements($sql) as $statement) {
                    $this->pdo->exec($statement);
                }
                $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')
                    ->execute([$version]);
                $this->pdo->commit();
                $didApply[] = $version;
            } catch (\Throwable $t) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $t;
            }
        }

        return $didApply;
    }

    /** @return array<string, true> */
    private function appliedVersions(): array
    {
        $rows = $this->pdo->query('SELECT version FROM schema_migrations')->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['version']] = true;
        }

        return $out;
    }

    /**
     * @return array<string, string> version => absolute path, ordered by filename
     */
    private function files(): array
    {
        $paths = glob($this->migrationsDir . '/*.sql') ?: [];
        sort($paths, SORT_STRING);

        $out = [];
        foreach ($paths as $path) {
            $out[basename($path)] = $path;
        }

        return $out;
    }

    /**
     * Split a migration file into individual statements. The project's migrations
     * contain no semicolons inside string literals, so a plain split is sufficient
     * and keeps the runner dependency-free.
     *
     * @return list<string>
     */
    private function splitStatements(string $sql): array
    {
        $statements = [];
        foreach (explode(';', $sql) as $chunk) {
            $trimmed = trim($chunk);
            if ($trimmed === '' || $trimmed === '--') {
                continue;
            }
            $statements[] = $trimmed;
        }

        return $statements;
    }
}
