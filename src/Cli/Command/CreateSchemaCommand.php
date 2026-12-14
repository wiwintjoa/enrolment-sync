<?php

declare(strict_types=1);

namespace EnrolmentSync\Cli\Command;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Cli\Argv;
use EnrolmentSync\Cli\ExitCode;

final class CreateSchemaCommand
{
    public function __construct(private readonly Application $app)
    {
    }

    public function run(Argv $argv): int
    {
        $applied = $this->app->createSchema();

        if ($applied === []) {
            fwrite(STDOUT, "Schema already up to date.\n");
        } else {
            fwrite(STDOUT, 'Applied migrations: ' . implode(', ', $applied) . "\n");
        }

        return ExitCode::SUCCESS;
    }
}
