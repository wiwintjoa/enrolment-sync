<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Domain\Import\Batch;

/**
 * Auditable result of applying a batch.
 */
final class ApplyResult
{
    /** @param array<string, int> $totals */
    public function __construct(
        public readonly Batch $batch,
        public readonly int $created,
        public readonly int $updated,
        public readonly int $guardSkips,
        public readonly array $totals,
        public readonly bool $alreadyApplied,
    ) {
    }
}
