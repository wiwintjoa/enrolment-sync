<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Enrolment;

use EnrolmentSync\Domain\Value\Instant;

/**
 * A fully validated and normalised enrolment. Immutable value object: it is the
 * canonical form of a CSV data row after validation and normalisation, and is
 * what gets staged, diffed and (when eligible) applied.
 *
 * Identity (what makes two enrolments "the same"): normalised email + course
 * code — one role per person per course. That is why a role_conflict is defined
 * on email+course with different roles. email+course+role is therefore the
 * *duplicate* key, not the identity key. See DECISIONS.md.
 */
final class Enrolment
{
    public function __construct(
        public readonly int $line,
        public readonly string $email,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $courseCode,
        public readonly string $role,
        public readonly string $status,
        public readonly Instant $startsAt,
        public readonly Instant $endsAt,
        public readonly Instant $sourceUpdatedAt,
    ) {
    }

    /** Identity key: (email, course_code). */
    public function identityKey(): string
    {
        return $this->email . "\x1f" . $this->courseCode;
    }

    /** Duplicate key: (email, course_code, role). */
    public function duplicateKey(): string
    {
        return $this->identityKey() . "\x1f" . $this->role;
    }

    /**
     * Fingerprint of the stored fields that determine "unchanged" vs "update".
     * Deliberately excludes source_updated_at so re-importing identical data with
     * a different source_updated_at does not flap the database. See DECISIONS.md.
     */
    public function fingerprint(): string
    {
        return implode("\x1f", [
            $this->firstName,
            $this->lastName,
            $this->role,
            $this->status,
            $this->startsAt->toIso8601(),
            $this->endsAt->toIso8601(),
        ]);
    }
}
