<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

/**
 * A persistent import batch: one preview/apply workflow. Adapters (HTTP, CLI, MCP)
 * reference it by its public, unguessable id; the integer $dbId is internal.
 *
 * $dbSnapshotCount / $dbSnapshotMaxUs capture the enrolment-table state at preview
 * time and are re-checked at apply time to enforce the freshness policy.
 */
final class Batch
{
    /**
     * @param array<string, int> $totals
     * @param list<string>       $headerNames canonical CSV column names, for rejects export
     */
    public function __construct(
        public readonly int $dbId,
        public readonly string $publicId,
        public readonly string $filename,
        public readonly string $fileSha256,
        public readonly string $storedPath,
        public readonly array $headerNames,
        public readonly BatchStatus $status,
        public readonly array $totals,
        public readonly int $rowsTotal,
        public readonly int $dbSnapshotCount,
        public readonly int $dbSnapshotVersionSum,
        public readonly string $createdAt,
        public readonly ?string $previewedAt,
        public readonly ?string $appliedAt,
        public readonly ?string $error = null,
    ) {
    }

    public function isPreviewed(): bool
    {
        return $this->status === BatchStatus::Previewed;
    }
}
