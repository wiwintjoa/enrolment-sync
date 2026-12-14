<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use DateTimeImmutable;
use EnrolmentSync\Application\Exception\BatchNotFoundException;
use EnrolmentSync\Application\Exception\InvalidBatchTransitionException;
use EnrolmentSync\Application\Exception\StalePreviewException;
use EnrolmentSync\Application\Port\AuditLog;
use EnrolmentSync\Application\Port\BatchStore;
use EnrolmentSync\Application\Port\Clock;
use EnrolmentSync\Application\Port\EnrolmentStore;
use EnrolmentSync\Application\Port\UnitOfWork;
use EnrolmentSync\Domain\Import\Batch;
use EnrolmentSync\Domain\Import\BatchStatus;

/**
 * Use case: transactionally apply the eligible rows of a previewed batch.
 *
 * Guards, in order:
 *   - the batch must exist and be in the 'previewed' state;
 *   - an 'applied' batch is terminal — re-applying returns the prior result and
 *     writes nothing (idempotency);
 *   - the preview must be within its TTL;
 *   - under the advisory lock the enrolment-table snapshot is re-checked, so a
 *     preview whose data has since changed is rejected as stale (re-preview needed).
 *
 * The write itself is a single set-based conditional upsert, so it is fast and
 * memory-flat at 200k rows while still never overwriting fresher stored data.
 * Everything runs in one transaction: any failure rolls back. See DECISIONS.md.
 */
final class ApplyImport
{
    public function __construct(
        private readonly BatchStore $batches,
        private readonly EnrolmentStore $enrolments,
        private readonly UnitOfWork $uow,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
        private readonly int $previewTtlSeconds,
    ) {
    }

    public function run(string $publicId): ApplyResult
    {
        $batch = $this->batches->find($publicId);
        if ($batch === null) {
            throw new BatchNotFoundException($publicId);
        }

        if ($batch->status === BatchStatus::Applied) {
            return new ApplyResult($batch, 0, 0, 0, $batch->totals, true);
        }

        if ($batch->status !== BatchStatus::Previewed) {
            throw new InvalidBatchTransitionException(
                "Batch cannot be applied from status '{$batch->status->value}'."
            );
        }

        $this->assertNotExpired($batch);

        return $this->uow->run(fn (): ApplyResult => $this->applyWithinTransaction($batch));
    }

    private function assertNotExpired(Batch $batch): void
    {
        if ($this->previewTtlSeconds <= 0 || $batch->previewedAt === null) {
            return;
        }

        $age = $this->clock->now()->epoch() - (new DateTimeImmutable($batch->previewedAt))->getTimestamp();
        if ($age > $this->previewTtlSeconds) {
            $this->batches->markStale($batch->dbId);
            throw new StalePreviewException('The preview has expired; please re-preview.');
        }
    }

    private function applyWithinTransaction(Batch $batch): ApplyResult
    {
        $this->enrolments->acquireLock();

        $snapshot = $this->enrolments->snapshot();
        if ($snapshot['count'] !== $batch->dbSnapshotCount || $snapshot['versionSum'] !== $batch->dbSnapshotVersionSum) {
            $this->batches->markStale($batch->dbId);
            throw new StalePreviewException();
        }

        $counts = $this->enrolments->applyBatch($batch->dbId);

        $appliedAt = $this->clock->now()->toIso8601();
        $this->batches->markApplied($batch->dbId, $batch->totals, $appliedAt);

        $this->audit->record([
            'event' => 'apply',
            'batch' => $batch->publicId,
            'filename' => $batch->filename,
            'sha256' => $batch->fileSha256,
            'created' => $counts['created'],
            'updated' => $counts['updated'],
            'guard_skips' => $counts['guardSkips'],
        ]);

        return new ApplyResult($batch, $counts['created'], $counts['updated'], $counts['guardSkips'], $batch->totals, false);
    }
}
