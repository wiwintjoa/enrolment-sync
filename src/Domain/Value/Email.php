<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Value;

/**
 * Email addresses identify people, so they are stored normalised: trimmed and
 * lower-cased. Local-part case is treated as insignificant — real SIS exports
 * are inconsistent about it, and the sample proves USER15@EXAMPLE.COM must
 * collide with user15@example.com. See DECISIONS.md.
 */
final class Email
{
    public static function normalise(string $raw): string
    {
        return mb_strtolower(trim($raw));
    }

    /**
     * Syntax check on the normalised form. filter_var covers the common failure
     * modes; the explicit single-@ test catches "john@example.com@example.com",
     * which filter_var happily accepts.
     */
    public static function isValid(string $normalised): bool
    {
        if ($normalised === '' || substr_count($normalised, '@') !== 1) {
            return false;
        }

        return filter_var($normalised, FILTER_VALIDATE_EMAIL) !== false;
    }
}
