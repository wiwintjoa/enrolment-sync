<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Value;

/**
 * Course codes come from several exporting systems, so "cs101" and "CS101" must
 * be one course. Codes are trimmed and upper-cased for identity and storage.
 */
final class CourseCode
{
    public static function normalise(string $raw): string
    {
        $trimmed = trim($raw);
        $collapsed = preg_replace('/\s+/u', ' ', $trimmed);

        return mb_strtoupper($collapsed ?? $trimmed);
    }
}
