<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Csv;

use EnrolmentSync\Domain\Enrolment\EnrolmentFactory;
use EnrolmentSync\Domain\Import\RawRow;
use Generator;

/**
 * Streaming CSV reader. Reads one row at a time via fgetcsv so peak memory stays
 * flat regardless of file size (200k rows within 128M). Handles UTF-8 BOMs, CRLF,
 * stray Windows-1252 bytes, blank lines and extra/unknown columns.
 *
 * Line numbering: $line is the 1-based DATA row (header excluded). Completely blank
 * lines are skipped and not counted; malformed-but-present rows do count. See
 * DECISIONS.md.
 */
final class CsvReader
{
    /** @var list<string>|null canonical (lower-cased, trimmed) header names */
    private ?array $headerNames = null;

    public function __construct(private readonly string $path)
    {
        if (!is_file($path) || !is_readable($path)) {
            throw CsvException::unreadable($path);
        }
    }

    /**
     * Read and validate the header, returning the canonical column names in order.
     *
     * @return list<string>
     */
    public function header(): array
    {
        if ($this->headerNames !== null) {
            return $this->headerNames;
        }

        $handle = $this->open();
        $first = fgetcsv($handle, 0, ',', '"', '\\');
        fclose($handle);

        if ($first === false || $first === null || $first === [null]) {
            throw CsvException::empty();
        }

        $names = [];
        foreach ($first as $cell) {
            $names[] = mb_strtolower($this->clean((string) $cell));
        }

        $missing = array_values(array_diff(EnrolmentFactory::REQUIRED_COLUMNS, $names));
        if ($missing !== []) {
            throw CsvException::missingColumns($missing);
        }

        return $this->headerNames = $names;
    }

    /**
     * @return Generator<int, RawRow>
     */
    public function rows(): Generator
    {
        $names = $this->header();
        $handle = $this->open();

        // Consume the header row.
        fgetcsv($handle, 0, ',', '"', '\\');

        $line = 0;
        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if ($data === [null]) {
                continue; // blank line: not a data row, not counted
            }

            $values = [];
            foreach ($names as $index => $name) {
                if (!array_key_exists($name, $values)) {
                    $values[$name] = $this->clean((string) ($data[$index] ?? ''));
                }
            }

            $line++;
            yield new RawRow($line, $values, array_map(fn ($v) => $this->clean((string) $v), $data));
        }

        fclose($handle);
    }

    /** @return resource */
    private function open()
    {
        $handle = fopen($this->path, 'rb');
        if ($handle === false) {
            throw CsvException::unreadable($this->path);
        }

        return $handle;
    }

    /** Strip a leading BOM and coerce the value to valid UTF-8. */
    private function clean(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;

        if ($value !== '' && !mb_check_encoding($value, 'UTF-8')) {
            $converted = @iconv('Windows-1252', 'UTF-8//TRANSLIT', $value);
            if ($converted !== false) {
                $value = $converted;
            }
        }

        return $value;
    }
}
