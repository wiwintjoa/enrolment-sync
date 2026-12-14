<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

/**
 * A raw CSV data row before validation: its 1-based data line, the values keyed by
 * canonical column name, and the original field list (for faithful rejects output).
 * Lives in the domain so the application services never depend on the CSV adapter.
 */
final class RawRow
{
    /**
     * @param array<string, string> $values
     * @param list<string>          $raw
     */
    public function __construct(
        public readonly int $line,
        public readonly array $values,
        public readonly array $raw,
    ) {
    }
}
