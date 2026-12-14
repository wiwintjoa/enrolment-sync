<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

/**
 * Proves the CLI's exact JSON stdout contract by running the real binary. The
 * process inherits the DB_* environment from the test runner.
 */
final class CliContractTest extends IntegrationTestCase
{
    private function runCli(string $args): string
    {
        $bin = dirname(__DIR__, 2) . '/bin/sync';
        $redirect = PHP_OS_FAMILY === 'Windows' ? '2>nul' : '2>/dev/null';
        $cmd = sprintf('php %s %s %s', escapeshellarg($bin), $args, $redirect);

        return (string) shell_exec($cmd);
    }

    public function testDryRunJsonHasExactlyTheRequiredShape(): void
    {
        $path = $this->writeCsv($this->header() . "\n"
            . $this->row('user1@example.com', 'A', 'B', 'CS101', 'student', 'active') . "\n"
            . $this->row('bad@@example.com', 'C', 'D', 'CS101', 'student', 'active') . "\n");

        $raw = $this->runCli(sprintf('import --file %s --dry-run --format=json', escapeshellarg($path)));
        $decoded = json_decode($raw, true);

        self::assertIsArray($decoded, 'stdout must be valid JSON');
        self::assertSame(['rows'], array_keys($decoded), 'top-level must be exactly {"rows": [...]}');
        self::assertCount(2, $decoded['rows']);

        foreach ($decoded['rows'] as $row) {
            self::assertSame(['line', 'action', 'reason'], array_keys($row), 'each row has exactly line/action/reason');
            self::assertContains($row['action'], ['create', 'update', 'unchanged', 'skip', 'conflict']);
        }

        self::assertSame(['line' => 1, 'action' => 'create', 'reason' => 'ok'], $decoded['rows'][0]);
        self::assertSame(['line' => 2, 'action' => 'skip', 'reason' => 'invalid_email'], $decoded['rows'][1]);
    }

    public function testSampleFileClassificationMatchesTheBrief(): void
    {
        $sample = dirname(__DIR__, 2) . '/sample/enrolments_sample.csv';
        $decoded = json_decode($this->runCli(sprintf('import --file %s --dry-run --format=json', escapeshellarg($sample))), true);

        $byLine = [];
        foreach ($decoded['rows'] as $row) {
            $byLine[$row['line']] = $row;
        }

        self::assertSame('create', $byLine[1]['action']);
        self::assertSame('skip', $byLine[5]['action']);
        self::assertSame('invalid_email', $byLine[5]['reason']);
        self::assertSame('missing_field', $byLine[10]['reason']);
        self::assertSame('conflict', $byLine[15]['action']);
        self::assertSame('role_conflict_in_file', $byLine[15]['reason']);
        self::assertSame('conflict', $byLine[16]['action']);
        self::assertSame('create', $byLine[17]['action']);
    }
}
