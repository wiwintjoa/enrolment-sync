<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Exception;

/**
 * The batch is not in a state that permits the requested transition (e.g. applying
 * a batch that was never previewed, or applying an already-applied batch).
 */
final class InvalidBatchTransitionException extends ImportException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 'invalid_transition', 409);
    }
}
