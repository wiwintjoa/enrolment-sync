<?php

declare(strict_types=1);

namespace EnrolmentSync\Cli;

final class ExitCode
{
    public const SUCCESS = 0;
    public const ERROR = 1;   // runtime / processing failure (bad file content, DB error)
    public const USAGE = 2;   // bad or missing arguments, unknown command
}
