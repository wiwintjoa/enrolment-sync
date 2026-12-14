<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use EnrolmentSync\Application\Port\EnrolmentStore;
use PDO;

/**
 * Reads/writes the live enrolment table. Every method runs inside the apply
 * transaction; the advisory lock serialises concurrent applies and the conditional
 * upsert means an older source_updated_at can never overwrite newer stored data.
 *
 * Apply is set-based: the eligible staged rows are upserted in one statement, so a
 * 200k-row apply does not pay 200k round-trips and PHP memory stays flat.
 */
final class PostgresEnrolmentStore implements EnrolmentStore
{
    /** Fixed advisory-lock key scoping concurrent imports to this dataset. */
    private const LOCK_KEY = 7766554400112233;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function snapshot(): array
    {
        $row = $this->pdo->query(
            'SELECT COUNT(*) AS c, COALESCE(SUM(version), 0)::BIGINT AS v FROM enrolments'
        )->fetch();

        return ['count' => (int) $row['c'], 'versionSum' => (int) $row['v']];
    }

    public function acquireLock(): void
    {
        $this->pdo->prepare('SELECT pg_advisory_xact_lock(?)')->execute([self::LOCK_KEY]);
    }

    public function applyBatch(int $batchId): array
    {
        // 1. Archive the state being replaced (updates only). Runs before the upsert
        //    so the history holds the pre-change values.
        $history = <<<'SQL'
            INSERT INTO enrolment_history
                (enrolment_id, email, course_code, first_name, last_name, role, status,
                 starts_at, ends_at, source_updated_at, version, change_type)
             SELECT e.id, e.email, e.course_code, e.first_name, e.last_name, e.role, e.status,
                    e.starts_at, e.ends_at, e.source_updated_at, e.version, 'update'
             FROM import_rows r
             JOIN enrolments e ON e.email = r.email AND e.course_code = r.course_code
             WHERE r.batch_id = ? AND r.applyable AND r.action = 'update'
            SQL;
        $this->pdo->prepare($history)->execute([$batchId]);

        // 2. Conditional bulk upsert. Two applyable rows can never share an identity
        //    (duplicates are skipped, role conflicts are not applyable), so the
        //    ON CONFLICT target is hit at most once per key. xmax = 0 marks a fresh
        //    insert vs an update.
        $upsert = <<<'SQL'
            WITH up AS (
                INSERT INTO enrolments
                    (email, course_code, first_name, last_name, role, status,
                     starts_at, ends_at, source_updated_at, version, created_at, updated_at)
                SELECT r.email, r.course_code, r.first_name, r.last_name, r.role, r.status,
                       r.starts_at, r.ends_at, r.source_updated_at, 1, now(), now()
                FROM import_rows r
                WHERE r.batch_id = ? AND r.applyable
                ON CONFLICT (email, course_code) DO UPDATE SET
                    first_name = EXCLUDED.first_name,
                    last_name = EXCLUDED.last_name,
                    role = EXCLUDED.role,
                    status = EXCLUDED.status,
                    starts_at = EXCLUDED.starts_at,
                    ends_at = EXCLUDED.ends_at,
                    source_updated_at = EXCLUDED.source_updated_at,
                    version = enrolments.version + 1,
                    updated_at = now()
                WHERE enrolments.source_updated_at <= EXCLUDED.source_updated_at
                RETURNING (xmax = 0) AS inserted
            )
            SELECT COUNT(*) FILTER (WHERE inserted) AS created,
                   COUNT(*) FILTER (WHERE NOT inserted) AS updated
            FROM up
            SQL;
        $stmt = $this->pdo->prepare($upsert);
        $stmt->execute([$batchId]);
        $counts = $stmt->fetch();
        $created = (int) $counts['created'];
        $updated = (int) $counts['updated'];

        // 3. Anything eligible but not written was rejected by the freshness guard.
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM import_rows WHERE batch_id = ? AND applyable');
        $countStmt->execute([$batchId]);
        $applyable = (int) $countStmt->fetchColumn();

        return [
            'created' => $created,
            'updated' => $updated,
            'guardSkips' => max(0, $applyable - $created - $updated),
        ];
    }
}
