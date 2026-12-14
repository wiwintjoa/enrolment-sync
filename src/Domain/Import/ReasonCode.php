<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

/**
 * The closed set of reason codes defined by the brief. The CLI JSON contract only
 * permits these values; richer explanations live in {@see RowOutcome::$note} and
 * are surfaced only through the API/UI, never through the constrained CLI output.
 */
enum ReasonCode: string
{
    case Ok = 'ok';
    case InvalidEmail = 'invalid_email';
    case MissingField = 'missing_field';
    case BadDate = 'bad_date';
    case EndsBeforeStart = 'ends_before_start';
    case RoleConflictInFile = 'role_conflict_in_file';
    case StaleSource = 'stale_source';
    case DuplicateInFile = 'duplicate_in_file';
}
