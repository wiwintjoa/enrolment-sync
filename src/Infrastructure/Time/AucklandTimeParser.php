<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Time;

use DateTimeImmutable;
use DateTimeZone;
use EnrolmentSync\Domain\Value\Instant;
use EnrolmentSync\Domain\Value\TimeParser;
use Exception;

/**
 * Parses the naive ISO-8601 timestamps the institution exports (local wall-clock,
 * no offset) as being in a configured timezone (default Pacific/Auckland) and
 * converts them to UTC. If an export ever carries an explicit offset or "Z", it is
 * respected instead. DST gaps/overlaps are resolved deterministically by PHP's
 * timezone database. See DECISIONS.md.
 */
final class AucklandTimeParser implements TimeParser
{
    private const NAIVE_SHAPE = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?$/';
    private const WITH_OFFSET_SHAPE = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?$/';

    private DateTimeZone $sourceZone;

    public function __construct(string $sourceTimezone = 'Pacific/Auckland')
    {
        // Fail fast on a misconfigured zone rather than silently falling back to UTC.
        $this->sourceZone = new DateTimeZone($sourceTimezone);
    }

    public function parse(string $raw): ?Instant
    {
        $value = trim($raw);
        if ($value === '' || !preg_match(self::WITH_OFFSET_SHAPE, $value)) {
            return null;
        }

        $normalised = preg_replace('/^(\d{4}-\d{2}-\d{2})[ ]/', '$1T', $value);
        if ($normalised === null) {
            return null;
        }

        $hasOffset = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $normalised);

        try {
            $dt = new DateTimeImmutable(
                $normalised,
                $hasOffset ? new DateTimeZone('UTC') : $this->sourceZone
            );
        } catch (Exception) {
            return null;
        }

        return Instant::fromDateTime($dt);
    }

    /** Whether the raw value at least looks like a naive ISO-8601 local timestamp. */
    public static function looksNaive(string $raw): bool
    {
        return (bool) preg_match(self::NAIVE_SHAPE, trim($raw));
    }
}
