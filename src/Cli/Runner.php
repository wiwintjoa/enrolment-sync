<?php

declare(strict_types=1);

namespace EnrolmentSync\Cli;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Cli\Command\CreateSchemaCommand;
use EnrolmentSync\Cli\Command\ImportCommand;

final class Runner
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $parsed = Argv::parse($argv);

        return match ($parsed->command) {
            'import' => (new ImportCommand($this->app))->run($parsed),
            'create-schema' => (new CreateSchemaCommand($this->app))->run($parsed),
            '' => $this->usage(),
            default => $this->unknown($parsed->command),
        };
    }

    private function unknown(string $command): int
    {
        fwrite(STDERR, "error: unknown command: {$command}\n");
        $this->usage();

        return ExitCode::USAGE;
    }

    private function usage(): int
    {
        fwrite(STDERR, <<<TXT
            Usage:
              php bin/sync import --file <csv> [--dry-run] [--format=json|text]
              php bin/sync create-schema

            TXT);

        return ExitCode::USAGE;
    }
}
