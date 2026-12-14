<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Enrolment;

use EnrolmentSync\Domain\Import\ReasonCode;
use EnrolmentSync\Domain\Import\ValidationResult;
use EnrolmentSync\Domain\Value\CourseCode;
use EnrolmentSync\Domain\Value\DisplayName;
use EnrolmentSync\Domain\Value\Email;
use EnrolmentSync\Domain\Value\TimeParser;

/**
 * Turns a raw CSV row into a normalised {@see Enrolment}, or rejects it with one of
 * the brief's validation reason codes.
 *
 * Validation order (documented in DECISIONS.md, per the plan's recommended order):
 *   1. missing_field      — a required column is absent/empty; also used for values
 *                           outside the role/status enums (the closed reason set has
 *                           no dedicated invalid_value code)
 *   2. invalid_email      — present but malformed
 *   3. bad_date           — present but not a parseable ISO-8601 timestamp
 *   4. ends_before_start  — ends_at precedes starts_at
 */
final class EnrolmentFactory
{
    /** @var list<string> */
    public const REQUIRED_COLUMNS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at',
    ];

    public function __construct(private readonly TimeParser $time)
    {
    }

    /**
     * @param array<string, string> $values column name => raw value
     */
    public function create(int $line, array $values): ValidationResult
    {
        $field = static fn (string $column): string => trim((string) ($values[$column] ?? ''));

        foreach (self::REQUIRED_COLUMNS as $column) {
            if ($field($column) === '') {
                return ValidationResult::fail(ReasonCode::MissingField);
            }
        }

        $email = Email::normalise($field('email'));
        if (!Email::isValid($email)) {
            return ValidationResult::fail(ReasonCode::InvalidEmail);
        }

        $role = mb_strtolower($field('role'));
        $status = mb_strtolower($field('status'));
        if (!Role::isAllowed($role) || !Status::isAllowed($status)) {
            return ValidationResult::fail(ReasonCode::MissingField);
        }

        $startsAt = $this->time->parse($field('starts_at'));
        $endsAt = $this->time->parse($field('ends_at'));
        $sourceUpdatedAt = $this->time->parse($field('source_updated_at'));
        if ($startsAt === null || $endsAt === null || $sourceUpdatedAt === null) {
            return ValidationResult::fail(ReasonCode::BadDate);
        }

        if ($endsAt->epoch() < $startsAt->epoch()) {
            return ValidationResult::fail(ReasonCode::EndsBeforeStart);
        }

        return ValidationResult::ok(new Enrolment(
            line: $line,
            email: $email,
            firstName: DisplayName::normalise($field('first_name')),
            lastName: DisplayName::normalise($field('last_name')),
            courseCode: CourseCode::normalise($field('course_code')),
            role: $role,
            status: $status,
            startsAt: $startsAt,
            endsAt: $endsAt,
            sourceUpdatedAt: $sourceUpdatedAt,
        ));
    }
}
