<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

/**
 * Lifecycle of an import batch. Transitions:
 *
 *   previewing -> previewed -> applied
 *                    |            ^
 *                    +-> stale     (freshness check failed at apply)
 *   (any) -> failed                (a runtime error aborted the run)
 *
 * Only a 'previewed' batch may be applied, and an 'applied' batch is terminal:
 * a repeated apply must not write again (idempotency). See DECISIONS.md.
 */
enum BatchStatus: string
{
    case Previewing = 'previewing';
    case Previewed = 'previewed';
    case Applying = 'applying';
    case Applied = 'applied';
    case Failed = 'failed';
    case Stale = 'stale';
}
