<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Csv;

use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Domain\Import\RawRow;
use Generator;

/**
 * A RowSource backed by a CSV file on disk. Streaming: only one row is live in
 * memory at a time, so peak memory is independent of file size.
 */
final class CsvFileSource implements RowSource
{
    private ?CsvReader $reader = null;

    public function __construct(
        private readonly string $path,
        private readonly string $originalName,
    ) {
        if (!is_file($path) || !is_readable($path)) {
            throw CsvException::unreadable($path);
        }
    }

    public function originalName(): string
    {
        return $this->originalName;
    }

    public function storedPath(): string
    {
        return $this->path;
    }

    public function sha256(): string
    {
        $hash = hash_file('sha256', $this->path);
        if ($hash === false) {
            throw CsvException::unreadable($this->path);
        }

        return $hash;
    }

    public function headerNames(): array
    {
        return $this->reader()->header();
    }

    public function rows(): Generator
    {
        return $this->reader()->rows();
    }

    private function reader(): CsvReader
    {
        return $this->reader ??= new CsvReader($this->path);
    }
}
