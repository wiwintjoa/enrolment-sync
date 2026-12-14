<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Value;

/**
 * Parses the naive ISO-8601 timestamps produced by the exporting institution
 * (local wall-clock time, no offset) into a UTC {@see Instant}. Implemented in
 * Infrastructure so the domain stays free of timezone-database access; the
 * domain owns the *contract*, the adapter owns the *mechanism*.
 */
interface TimeParser
{
    /**
     * @return Instant|null null when the value is not a parseable timestamp.
     */
    public function parse(string $raw): ?Instant;
}
