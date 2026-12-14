<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/**
 * Reads and writes the current enrolment table. All methods run inside a single
 * apply transaction.
 */
interface EnrolmentStore
{
    /**
     * Cheap fingerprint of the whole enrolment table, captured at preview time and
     * re-checked at apply time to reject stale previews. Every insert or update
     * changes the count or the sum of row versions, so any data change is caught.
     *
     * @return array{count:int, versionSum:int}
     */
    public function snapshot(): array;

    /** Take the transaction-scoped advisory lock that serialises concurrent applies. */
    public function acquireLock(): void;

    /**
     * Apply every eligible (applyable) staged row of a batch in one set-based,
     * conditional statement: history is archived for updates, then rows are upserted
     * only where the stored source_updated_at is not newer. Returns auditable counts.
     *
     * @return array{created:int, updated:int, guardSkips:int}
     */
    public function applyBatch(int $batchId): array;
}
