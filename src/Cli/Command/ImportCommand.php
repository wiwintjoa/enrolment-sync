<?php

declare(strict_types=1);

namespace EnrolmentSync\Cli\Command;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Application\Exception\InvalidFileException;
use EnrolmentSync\Application\Port\RowStore;
use EnrolmentSync\Cli\Argv;
use EnrolmentSync\Cli\ExitCode;
use EnrolmentSync\Domain\Import\Batch;
use EnrolmentSync\Infrastructure\Csv\CsvException;
use EnrolmentSync\Infrastructure\Csv\CsvFileSource;
use Throwable;

/**
 * `php bin/sync import --file <csv> [--dry-run] [--format=json|text]`
 *
 * Runs the SAME preview/apply core as the HTTP API. JSON stdout is exactly the
 * required contract; all diagnostics go to stderr so stdout stays parseable.
 * Dry-run performs the preview (staging only) but never applies.
 */
final class ImportCommand
{
    public function __construct(private readonly Application $app)
    {
    }

    public function run(Argv $argv): int
    {
        $file = $argv->opt('file');
        if ($file === null || $file === '') {
            fwrite(STDERR, "error: --file <csv> is required\n");

            return ExitCode::USAGE;
        }
        if (!is_file($file) || !is_readable($file)) {
            fwrite(STDERR, "error: file not found or unreadable: {$file}\n");

            return ExitCode::USAGE;
        }

        $format = strtolower((string) $argv->opt('format', 'text'));
        if (!in_array($format, ['json', 'text'], true)) {
            fwrite(STDERR, "error: --format must be 'json' or 'text'\n");

            return ExitCode::USAGE;
        }
        $dryRun = $argv->has('dry-run');

        try {
            $source = new CsvFileSource((string) realpath($file), basename($file));
            $batch = $this->app->previewImport()->run($source);
        } catch (CsvException | InvalidFileException $e) {
            fwrite(STDERR, "error: {$e->getMessage()}\n");

            return ExitCode::ERROR;
        } catch (Throwable $e) {
            fwrite(STDERR, "error: {$e->getMessage()}\n");

            return ExitCode::ERROR;
        }

        $rows = $this->app->rowStore();
        if ($format === 'json') {
            $this->emitJson($rows, $batch->dbId);
        } else {
            $this->emitText($batch);
        }

        if ($dryRun) {
            fwrite(STDERR, "dry-run: previewed {$batch->rowsTotal} rows; no enrolment data written\n");

            return ExitCode::SUCCESS;
        }

        try {
            $result = $this->app->applyImport()->run($batch->publicId);
            fwrite(STDERR, sprintf(
                "applied: created=%d updated=%d (batch %s)\n",
                $result->created,
                $result->updated,
                $batch->publicId
            ));
        } catch (Throwable $e) {
            fwrite(STDERR, "apply error: {$e->getMessage()}\n");

            return ExitCode::ERROR;
        }

        return ExitCode::SUCCESS;
    }

    private function emitJson(RowStore $rows, int $dbId): void
    {
        $first = true;
        fwrite(STDOUT, '{"rows":[');
        $rows->streamAll($dbId, static function (array $r) use (&$first): void {
            if (!$first) {
                fwrite(STDOUT, ',');
            }
            $first = false;
            fwrite(STDOUT, json_encode(
                ['line' => $r['line'], 'action' => $r['action'], 'reason' => $r['reason']],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));
        });
        fwrite(STDOUT, ']}');
    }

    private function emitText(Batch $batch): void
    {
        $t = $batch->totals;
        fwrite(STDOUT, sprintf(
            "Preview (%s): %d rows — create %d, update %d, unchanged %d, skip %d, conflict %d\n",
            $batch->publicId,
            $batch->rowsTotal,
            $t['create'] ?? 0,
            $t['update'] ?? 0,
            $t['unchanged'] ?? 0,
            $t['skip'] ?? 0,
            $t['conflict'] ?? 0
        ));
    }
}
