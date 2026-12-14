<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use DateTimeImmutable;
use DateTimeZone;
use EnrolmentSync\Application\Port\Clock;
use EnrolmentSync\Domain\Value\Instant;

final class SystemClock implements Clock
{
    public function now(): Instant
    {
        return Instant::fromDateTime(new DateTimeImmutable('now', new DateTimeZone('UTC')));
    }
}
