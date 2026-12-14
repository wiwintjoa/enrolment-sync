<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

use EnrolmentSync\Domain\Enrolment\Enrolment;

/**
 * Outcome of validating a single raw CSV row: either a normalised {@see Enrolment}
 * or the one reason code explaining the rejection. A row that fails here takes no
 * part in any later (in-file or database) checks. See DECISIONS.md.
 */
final class ValidationResult
{
    private function __construct(
        public readonly ?Enrolment $enrolment,
        public readonly ?ReasonCode $reason,
    ) {
    }

    public static function ok(Enrolment $enrolment): self
    {
        return new self($enrolment, null);
    }

    public static function fail(ReasonCode $reason): self
    {
        return new self(null, $reason);
    }

    public function isValid(): bool
    {
        return $this->enrolment !== null;
    }
}
