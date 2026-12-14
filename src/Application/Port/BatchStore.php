<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Domain\Import\Batch;

/**
 * Persistence for import-batch metadata and lifecycle state.
 */
interface BatchStore
{
    /**
     * Create a batch in the 'previewing' state; returns its internal id.
     *
     * @param list<string> $headerNames
     */
    public function create(string $publicId, string $filename, string $sha256, string $storedPath, array $headerNames): int;

    public function find(string $publicId): ?Batch;

    /**
     * Finalise a preview: persist summary counts, the row total and the enrolment
     * snapshot used for the freshness check at apply time.
     *
     * @param array<string, int> $totals
     */
    public function markPreviewed(int $dbId, array $totals, int $rowsTotal, int $snapshotCount, int $snapshotVersionSum, string $previewedAtIso): void;

    public function markApplied(int $dbId, array $totals, string $appliedAtIso): void;

    public function markFailed(int $dbId, string $error): void;

    public function markStale(int $dbId): void;
}
