<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use PDO;
use PDOException;

/**
 * Proves the apply-time concurrency guarantees:
 *   - the transaction-scoped advisory lock serialises concurrent applies, and
 *   - the database uniqueness constraint prevents duplicate enrolments.
 *
 * Uses two independent connections so the contention is real, not simulated.
 */
final class ConcurrencyTest extends IntegrationTestCase
{
    public function testAdvisoryLockSerialisesConcurrentApplies(): void
    {
        $other = $this->freshConnection();
        $other->exec("SET lock_timeout = '300ms'");

        $this->pdo->beginTransaction();
        $this->pdo->exec('SELECT pg_advisory_xact_lock(7766554400112233)');

        $blocked = false;
        try {
            $other->beginTransaction();
            $other->exec('SELECT pg_advisory_xact_lock(7766554400112233)');
        } catch (PDOException) {
            $blocked = true;
        }

        $this->pdo->rollBack();
        if ($other->inTransaction()) {
            $other->rollBack();
        }

        self::assertTrue($blocked, 'the second apply must block on the advisory lock');
    }

    public function testConcurrentSameIdentityCannotDuplicate(): void
    {
        $sql = "INSERT INTO enrolments (email, course_code, first_name, last_name, role, status, starts_at, ends_at, source_updated_at) VALUES ('race@e.com','R1','A','B','student','active','2026-01-01','2026-12-01','2026-01-01')";
        $this->pdo->exec($sql);

        $other = $this->freshConnection();
        $rejected = false;
        try {
            $other->exec($sql);
        } catch (PDOException) {
            $rejected = true;
        }

        self::assertTrue($rejected, 'a concurrent insert of the same identity must be rejected');
        self::assertSame(1, $this->enrolmentCount());
    }

    private function freshConnection(): PDO
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '5432';
        $name = getenv('DB_NAME') ?: 'sync';
        $user = getenv('DB_USER') ?: 'sync';
        $pass = getenv('DB_PASSWORD') ?: 'sync';

        $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$name}", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }
}
