<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Value;

/**
 * Display-name normalisation: trim and collapse internal whitespace, preserving
 * the exported letter case. Forcing Title Case would corrupt "van der Berg",
 * "McDonald" and macron-bearing Māori names — the brief says "normalise", not
 * "re-case". See DECISIONS.md.
 */
final class DisplayName
{
    public static function normalise(string $raw): string
    {
        $trimmed = trim($raw);
        $collapsed = preg_replace('/\s+/u', ' ', $trimmed);

        return $collapsed ?? $trimmed;
    }
}
