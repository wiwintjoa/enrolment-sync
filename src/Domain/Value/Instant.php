<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Value;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * An absolute point in time, always held in UTC. The database stores these as
 * TIMESTAMPTZ and the session is pinned to UTC, so comparisons are on instants,
 * never on wall-clock strings.
 */
final class Instant
{
    private function __construct(private readonly DateTimeImmutable $utc)
    {
    }

    public static function fromDateTime(DateTimeImmutable $dt): self
    {
        return new self($dt->setTimezone(new DateTimeZone('UTC')));
    }

    public static function fromEpoch(int $seconds): self
    {
        return new self((new DateTimeImmutable('@' . $seconds))->setTimezone(new DateTimeZone('UTC')));
    }

    public function epoch(): int
    {
        return $this->utc->getTimestamp();
    }

    public function toIso8601(): string
    {
        return $this->utc->format(DateTimeInterface::ATOM);
    }

    public function dateTime(): DateTimeImmutable
    {
        return $this->utc;
    }

    public function isOlderThan(self $other): bool
    {
        return $this->epoch() < $other->epoch();
    }
}
