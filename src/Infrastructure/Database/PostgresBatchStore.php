<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use EnrolmentSync\Application\Port\BatchStore;
use EnrolmentSync\Domain\Import\Batch;
use EnrolmentSync\Domain\Import\BatchStatus;
use PDO;

final class PostgresBatchStore implements BatchStore
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(string $publicId, string $filename, string $sha256, string $storedPath, array $headerNames): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO import_batches (public_id, filename, file_sha256, stored_path, header, status)
             VALUES (?, ?, ?, ?, ?::jsonb, ?)
             RETURNING id'
        );
        $stmt->execute([$publicId, $filename, $sha256, $storedPath, json_encode(array_values($headerNames), JSON_UNESCAPED_UNICODE), BatchStatus::Previewing->value]);

        return (int) $stmt->fetchColumn();
    }

    public function find(string $publicId): ?Batch
    {
        $stmt = $this->pdo->prepare('SELECT * FROM import_batches WHERE public_id = ?');
        $stmt->execute([$publicId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return new Batch(
            dbId: (int) $row['id'],
            publicId: (string) $row['public_id'],
            filename: (string) $row['filename'],
            fileSha256: (string) $row['file_sha256'],
            storedPath: (string) $row['stored_path'],
            headerNames: json_decode((string) $row['header'], true) ?: [],
            status: BatchStatus::from((string) $row['status']),
            totals: json_decode((string) $row['totals'], true) ?: [],
            rowsTotal: (int) $row['rows_total'],
            dbSnapshotCount: (int) $row['db_snapshot_count'],
            dbSnapshotVersionSum: (int) $row['db_snapshot_version_sum'],
            createdAt: (string) $row['created_at'],
            previewedAt: $row['previewed_at'] !== null ? (string) $row['previewed_at'] : null,
            appliedAt: $row['applied_at'] !== null ? (string) $row['applied_at'] : null,
            error: $row['error'] !== null ? (string) $row['error'] : null,
        );
    }

    public function markPreviewed(int $dbId, array $totals, int $rowsTotal, int $snapshotCount, int $snapshotVersionSum, string $previewedAtIso): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE import_batches
             SET status = ?, totals = ?::jsonb, rows_total = ?, db_snapshot_count = ?, db_snapshot_version_sum = ?, previewed_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            BatchStatus::Previewed->value,
            json_encode($totals),
            $rowsTotal,
            $snapshotCount,
            $snapshotVersionSum,
            $previewedAtIso,
            $dbId,
        ]);
    }

    public function markApplied(int $dbId, array $totals, string $appliedAtIso): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE import_batches SET status = ?, totals = ?::jsonb, applied_at = ? WHERE id = ?'
        );
        $stmt->execute([BatchStatus::Applied->value, json_encode($totals), $appliedAtIso, $dbId]);
    }

    public function markFailed(int $dbId, string $error): void
    {
        $stmt = $this->pdo->prepare('UPDATE import_batches SET status = ?, error = ? WHERE id = ?');
        $stmt->execute([BatchStatus::Failed->value, $error, $dbId]);
    }

    public function markStale(int $dbId): void
    {
        $stmt = $this->pdo->prepare('UPDATE import_batches SET status = ? WHERE id = ?');
        $stmt->execute([BatchStatus::Stale->value, $dbId]);
    }
}
