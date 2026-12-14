<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use EnrolmentSync\Application\Port\RowStore;
use PDO;

/**
 * Staged preview rows and SQL-side classification. Doing the duplicate/stale,
 * role-conflict and database-diff rules as set-based SQL (rather than in PHP) is
 * what lets a 200k-row file preview inside 128M: PHP streams rows into the table
 * in bounded chunks and never holds the whole result set.
 */
final class PostgresRowStore implements RowStore
{
    private const INSERT_CHUNK = 500;
    private const APPLY_PAGE = 1000;

    private const COLUMNS = [
        'line', 'action', 'reason', 'note', 'applyable',
        'email', 'course_code', 'first_name', 'last_name', 'role', 'status',
        'starts_at', 'ends_at', 'source_updated_at', 'raw',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insertChunk(int $dbId, array $rows): void
    {
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            // batch_id + the 15 columns below = 16 placeholders per row.
            $rowPlaceholders = '(' . rtrim(str_repeat('?, ', count(self::COLUMNS) + 1), ', ') . ')';
            $placeholders = implode(', ', array_fill(0, count($chunk), $rowPlaceholders));
            $sql = 'INSERT INTO import_rows (batch_id, ' . implode(', ', self::COLUMNS) . ") VALUES {$placeholders}";

            $params = [];
            foreach ($chunk as $r) {
                $params[] = $dbId;
                $params[] = $r['line'];
                $params[] = $r['action'];
                $params[] = $r['reason'];
                $params[] = $r['note'];
                $params[] = $r['applyable'] ? 'true' : 'false';
                $params[] = $r['email'];
                $params[] = $r['course_code'];
                $params[] = $r['first_name'];
                $params[] = $r['last_name'];
                $params[] = $r['role'];
                $params[] = $r['status'];
                $params[] = $r['starts_at'];
                $params[] = $r['ends_at'];
                $params[] = $r['source_updated_at'];
                $params[] = $r['raw'];
            }

            $this->pdo->prepare($sql)->execute($params);
        }
    }

    public function classify(int $dbId): void
    {
        // (1) In-file duplicates / stale duplicates among valid rows. The first
        //     occurrence (lowest line) wins; later rows are skipped, and a later
        //     row that is strictly older than the first is stale_source.
        $dupSql = <<<'SQL'
            WITH ranked AS (
                SELECT line, source_updated_at,
                       ROW_NUMBER()   OVER w AS rn,
                       FIRST_VALUE(source_updated_at) OVER w AS first_su
                FROM import_rows
                WHERE batch_id = ? AND action IS NULL
                WINDOW w AS (PARTITION BY email, course_code, role ORDER BY line)
            )
            UPDATE import_rows ir
            SET action = 'skip',
                reason = CASE WHEN r.source_updated_at < r.first_su THEN 'stale_source' ELSE 'duplicate_in_file' END,
                applyable = false,
                note = 'superseded by an earlier row for the same enrolment in this file'
            FROM ranked r
            WHERE ir.batch_id = ? AND ir.line = r.line AND r.rn > 1
            SQL;
        $this->pdo->prepare($dupSql)->execute([$dbId, $dbId]);

        // (2) Role conflict: among the surviving first-occurrences, an email+course
        //     that appears with more than one role makes every such row a conflict.
        $conflictSql = <<<'SQL'
            WITH conflict_keys AS (
                SELECT email, course_code
                FROM import_rows
                WHERE batch_id = ? AND action IS NULL
                GROUP BY email, course_code
                HAVING COUNT(DISTINCT role) > 1
            )
            UPDATE import_rows ir
            SET action = 'conflict',
                reason = 'role_conflict_in_file',
                applyable = false,
                note = 'the same person and course appear with different roles in this file'
            FROM conflict_keys c
            WHERE ir.batch_id = ? AND ir.action IS NULL AND ir.email = c.email AND ir.course_code = c.course_code
            SQL;
        $this->pdo->prepare($conflictSql)->execute([$dbId, $dbId]);

        // (3) Database diff for the remaining survivors: create / update /
        //     unchanged, or skip when the stored row is newer (stale_source).
        $diffSql = <<<'SQL'
            UPDATE import_rows ir
            SET action = d.action,
                reason = d.reason,
                applyable = d.applyable,
                note = CASE WHEN d.action = 'skip' THEN 'stored data is newer than this row' ELSE ir.note END
            FROM (
                SELECT r.line,
                    CASE
                        WHEN e.email IS NULL THEN 'create'
                        WHEN r.source_updated_at < e.source_updated_at THEN 'skip'
                        WHEN ROW(e.first_name, e.last_name, e.role, e.status, e.starts_at, e.ends_at)
                             IS DISTINCT FROM ROW(r.first_name, r.last_name, r.role, r.status, r.starts_at, r.ends_at)
                        THEN 'update'
                        ELSE 'unchanged'
                    END AS action,
                    CASE
                        WHEN e.email IS NOT NULL AND r.source_updated_at < e.source_updated_at THEN 'stale_source'
                        ELSE 'ok'
                    END AS reason,
                    CASE
                        WHEN e.email IS NULL THEN true
                        WHEN r.source_updated_at < e.source_updated_at THEN false
                        WHEN ROW(e.first_name, e.last_name, e.role, e.status, e.starts_at, e.ends_at)
                             IS DISTINCT FROM ROW(r.first_name, r.last_name, r.role, r.status, r.starts_at, r.ends_at)
                        THEN true
                        ELSE false
                    END AS applyable
                FROM import_rows r
                LEFT JOIN enrolments e ON e.email = r.email AND e.course_code = r.course_code
                WHERE r.batch_id = ? AND r.action IS NULL
            ) d
            WHERE ir.batch_id = ? AND ir.line = d.line
            SQL;
        $this->pdo->prepare($diffSql)->execute([$dbId, $dbId]);
    }

    public function summary(int $dbId): array
    {
        $stmt = $this->pdo->prepare('SELECT action, COUNT(*) AS c FROM import_rows WHERE batch_id = ? GROUP BY action');
        $stmt->execute([$dbId]);

        $totals = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'skip' => 0, 'conflict' => 0];
        $total = 0;
        foreach ($stmt->fetchAll() as $row) {
            $action = (string) $row['action'];
            $count = (int) $row['c'];
            if (isset($totals[$action])) {
                $totals[$action] += $count;
            }
            $total += $count;
        }
        $totals['total'] = $total;

        return $totals;
    }

    public function page(int $dbId, ?string $action, ?string $reason, int $limit, int $offset): array
    {
        [$where, $params] = $this->filterClause($dbId, $action, $reason);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM import_rows WHERE {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT line, action, reason, note, applyable, email, course_code, first_name, last_name,
                       role, status, starts_at, ends_at, source_updated_at
                FROM import_rows WHERE {$where} ORDER BY line ASC LIMIT ? OFFSET ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([...$params, max(1, $limit), max(0, $offset)]);

        return ['total' => $total, 'rows' => $stmt->fetchAll()];
    }

    public function streamAll(int $dbId, callable $emit): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT line, action, reason FROM import_rows
             WHERE batch_id = ? AND line > ?
             ORDER BY line ASC LIMIT 1000'
        );

        $after = 0;
        while (true) {
            $stmt->execute([$dbId, $after]);
            $rows = $stmt->fetchAll();
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $emit([
                    'line' => (int) $row['line'],
                    'action' => (string) $row['action'],
                    'reason' => (string) ($row['reason'] ?? 'ok'),
                ]);
                $after = (int) $row['line'];
            }
        }
    }

    public function streamRejects(int $dbId, callable $emit): void
    {
        $sql = <<<'SQL'
            SELECT line, action, reason, raw FROM import_rows
            WHERE batch_id = ? AND action IN ('skip', 'conflict') AND line > ?
            ORDER BY line ASC LIMIT 1000
            SQL;
        $stmt = $this->pdo->prepare($sql);

        $after = 0;
        while (true) {
            $stmt->execute([$dbId, $after]);
            $batch = $stmt->fetchAll();
            if ($batch === []) {
                break;
            }
            foreach ($batch as $row) {
                $raw = json_decode((string) $row['raw'], true) ?: [];
                $emit([
                    'line' => (int) $row['line'],
                    'action' => (string) $row['action'],
                    'reason' => (string) $row['reason'],
                    'raw' => $raw,
                ]);
                $after = (int) $row['line'];
            }
        }
    }

    /**
     * @return array{0:string, 1:list<mixed>}
     */
    private function filterClause(int $dbId, ?string $action, ?string $reason): array
    {
        $where = 'batch_id = ?';
        $params = [$dbId];
        if ($action !== null && $action !== '') {
            $where .= ' AND action = ?';
            $params[] = $action;
        }
        if ($reason !== null && $reason !== '') {
            $where .= ' AND reason = ?';
            $params[] = $reason;
        }

        return [$where, $params];
    }
}
