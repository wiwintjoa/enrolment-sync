<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Infrastructure\Csv\CsvException;
use EnrolmentSync\Infrastructure\Csv\CsvReader;
use PHPUnit\Framework\TestCase;

final class CsvReaderTest extends TestCase
{
    /** @var list<string> */
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        $this->tmp = [];
    }

    private function write(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv') . '.csv';
        file_put_contents($path, $contents);
        $this->tmp[] = $path;

        return $path;
    }

    private function header(): string
    {
        return 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes';
    }

    public function testHeaderIsLowercasedAndTrimmed(): void
    {
        $reader = new CsvReader($this->write($this->header() . "\n"));
        self::assertContains('source_updated_at', $reader->header());
    }

    public function testMissingRequiredColumnThrows(): void
    {
        $this->expectException(CsvException::class);
        (new CsvReader($this->write('email,first_name\n')))->header();
    }

    public function testBlankLinesAreSkippedAndNotCounted(): void
    {
        $csv = $this->header() . "\n"
            . "a@e.com,A,B,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00,\n"
            . "\n"
            . "b@e.com,C,D,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00,\n";
        $rows = iterator_to_array((new CsvReader($this->write($csv)))->rows(), false);
        self::assertCount(2, $rows);
        self::assertSame([1, 2], array_map(static fn ($r) => $r->line, $rows));
    }

    public function testBomIsStrippedFromHeader(): void
    {
        $csv = "\xEF\xBB\xBF" . $this->header() . "\n";
        $reader = new CsvReader($this->write($csv));
        self::assertSame('email', $reader->header()[0]);
    }

    public function testExtraColumnsAreIgnoredButPreservedInRaw(): void
    {
        $csv = $this->header() . "\n"
            . "a@e.com,A,B,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00,note,surprise\n";
        $row = iterator_to_array((new CsvReader($this->write($csv)))->rows(), false)[0];
        self::assertSame('a@e.com', $row->values['email']);
        self::assertCount(11, $row->raw); // original fields preserved
    }

    public function testCrlfLineEndingsParseCorrectly(): void
    {
        $csv = $this->header() . "\r\n"
            . "a@e.com,A,B,CS101,student,2026-03-01T09:00:00,2026-11-01T17:00:00,active,2026-02-01T08:00:00,\r\n";
        $rows = iterator_to_array((new CsvReader($this->write($csv)))->rows(), false);
        self::assertCount(1, $rows);
        self::assertSame('a@e.com', $rows[0]->values['email']);
    }
}
