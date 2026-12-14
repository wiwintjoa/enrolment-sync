<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Enrolment;

/**
 * The role vocabulary defined by the brief. Values outside this set fail
 * validation. The closed reason-code list has no dedicated "invalid value"
 * code, so an out-of-set role is reported as missing_field — see DECISIONS.md.
 */
final class Role
{
    public const STUDENT = 'student';
    public const TEACHER = 'teacher';
    public const ASSISTANT = 'assistant';

    /** @var list<string> */
    public const ALLOWED = [self::STUDENT, self::TEACHER, self::ASSISTANT];

    public static function isAllowed(string $value): bool
    {
        return in_array($value, self::ALLOWED, true);
    }
}
