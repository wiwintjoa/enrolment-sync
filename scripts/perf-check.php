<?php

declare(strict_types=1);

/**
 * Scale/memory check. Run under the required limit:
 *   php -d memory_limit=128M scripts/perf-check.php [csv]
 *
 * Streams a large file through the real preview pipeline and reports peak memory and
 * runtime. Peak stays flat because rows are staged in bounded chunks and classified in
 * SQL — never accumulated in PHP.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use EnrolmentSync\Application\Application;
use EnrolmentSync\Config;
use EnrolmentSync\Infrastructure\Csv\CsvFileSource;

$file = $argv[1] ?? (dirname(__DIR__) . '/var/big.csv');
if (!is_file($file)) {
    fwrite(STDERR, "file not found: {$file} (run scripts/generate-big-csv.php first)\n");
    exit(1);
}

$app = new Application(Config::fromEnv());
$app->createSchema();
$app->pdo()->exec('TRUNCATE enrolments, enrolment_history, import_rows, import_batches RESTART IDENTITY CASCADE');

$start = microtime(true);
$batch = $app->previewImport()->run(new CsvFileSource($file, basename($file)));
$elapsed = microtime(true) - $start;

$peakMiB = memory_get_peak_usage(true) / 1048576;
$limit = ini_get('memory_limit');

printf(
    "rows=%d create=%d runtime=%.1fs peak=%.1f MiB memory_limit=%s\n",
    $batch->rowsTotal,
    $batch->totals['create'],
    $elapsed,
    $peakMiB,
    $limit
);

exit($peakMiB < 128 ? 0 : 1);
