<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Domain\Value\Instant;

/**
 * Injectable clock so freshness/expiry behaviour is deterministic under test.
 */
interface Clock
{
    public function now(): Instant;
}
