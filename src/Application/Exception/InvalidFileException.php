<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Exception;

final class InvalidFileException extends ImportException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 'invalid_file', 400);
    }
}
