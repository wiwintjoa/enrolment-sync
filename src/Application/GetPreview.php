<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Exception\BatchNotFoundException;
use EnrolmentSync\Application\Port\BatchStore;
use EnrolmentSync\Application\Port\RowStore;
use EnrolmentSync\Domain\Import\Batch;

/**
 * Use case: read a batch and page/filter its persisted preview rows. Backs both the
 * API listing endpoints and the UI table. Ordering is stable by line number.
 */
final class GetPreview
{
    public function __construct(
        private readonly BatchStore $batches,
        private readonly RowStore $rows,
    ) {
    }

    public function batch(string $publicId): Batch
    {
        $batch = $this->batches->find($publicId);
        if ($batch === null) {
            throw new BatchNotFoundException($publicId);
        }

        return $batch;
    }

    /**
     * @return array{batch:Batch, total:int, rows:list<array<string, mixed>>}
     */
    public function rows(string $publicId, ?string $action, ?string $reason, int $limit, int $offset): array
    {
        $batch = $this->batch($publicId);
        $page = $this->rows->page($batch->dbId, $action, $reason, $limit, $offset);

        return ['batch' => $batch, 'total' => $page['total'], 'rows' => $page['rows']];
    }
}
