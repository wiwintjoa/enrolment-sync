<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Domain\Import\RawRow;
use Generator;

/**
 * Adapter-provided abstraction over an input CSV, so the same PreviewImport use
 * case serves an HTTP upload and a CLI file path. The application layer depends on
 * this interface; the CSV adapter implements it.
 */
interface RowSource
{
    public function originalName(): string;

    /** Absolute path to the stored file (used for the audit log / re-verification). */
    public function storedPath(): string;

    /** SHA-256 of the file contents, binding a preview to the exact bytes applied. */
    public function sha256(): string;

    /** @return list<string> canonical column names from the header */
    public function headerNames(): array;

    /** @return Generator<int, RawRow> */
    public function rows(): Generator;
}
