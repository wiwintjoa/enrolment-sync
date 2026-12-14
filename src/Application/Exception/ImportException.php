<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Exception;

use RuntimeException;

/**
 * Base for expected, user-facing application failures. Carries a stable machine
 * code and an HTTP status so adapters (CLI/HTTP/MCP) translate consistently instead
 * of each inventing their own mapping. (Named errorCode to avoid clashing with the
 * inherited Exception::$code.)
 */
class ImportException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'import_error',
        public readonly int $httpStatus = 400,
    ) {
        parent::__construct($message);
    }
}
