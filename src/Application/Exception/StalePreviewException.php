<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Exception;

/**
 * The enrolment table changed between preview and apply, so the previewed diff is
 * no longer trustworthy. The caller must re-preview. See DECISIONS.md.
 */
final class StalePreviewException extends ImportException
{
    public function __construct(string $message = 'The preview is stale: the database changed after it was created. Please re-preview.')
    {
        parent::__construct($message, 'stale_preview', 409);
    }
}
