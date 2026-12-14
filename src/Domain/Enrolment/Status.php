<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Enrolment;

/**
 * The status vocabulary defined by the brief. Out-of-set values fail validation
 * (mapped to missing_field for the same reason as Role).
 */
final class Status
{
    public const ACTIVE = 'active';
    public const SUSPENDED = 'suspended';

    /** @var list<string> */
    public const ALLOWED = [self::ACTIVE, self::SUSPENDED];

    public static function isAllowed(string $value): bool
    {
        return in_array($value, self::ALLOWED, true);
    }
}
