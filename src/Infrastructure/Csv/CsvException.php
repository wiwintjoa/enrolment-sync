<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Csv;

use RuntimeException;

final class CsvException extends RuntimeException
{
    public static function unreadable(string $path): self
    {
        return new self(sprintf('CSV file is missing or unreadable: %s', $path));
    }

    /** @param list<string> $missing */
    public static function missingColumns(array $missing): self
    {
        return new self(sprintf(
            'CSV header is missing required column(s): %s',
            implode(', ', $missing)
        ));
    }

    public static function empty(): self
    {
        return new self('CSV file is empty (no header row).');
    }
}
