<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

use EnrolmentSync\Domain\Enrolment\Enrolment;

/**
 * The final classification of a single CSV data row: what the import will do
 * with it and why. This is the unit of both the CLI JSON contract (line/action/
 * reason) and the persisted preview the UI pages through.
 *
 * - $enrolment is present for rows that passed validation (they carry a payload).
 * - $raw preserves the original column values for the rejects export.
 * - $applyable marks rows the apply step will actually write (create/update).
 * - $note is a human-readable explanation for the API/UI; never emitted by CLI.
 */
final class RowOutcome
{
    /** @param array<string, string> $raw */
    public function __construct(
        public readonly int $line,
        public readonly Action $action,
        public readonly ReasonCode $reason,
        public readonly bool $applyable,
        public readonly ?Enrolment $enrolment = null,
        public readonly array $raw = [],
        public readonly ?string $note = null,
    ) {
    }
}
