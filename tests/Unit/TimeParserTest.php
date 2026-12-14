<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Infrastructure\Time\AucklandTimeParser;
use PHPUnit\Framework\TestCase;

/**
 * Pacific/Auckland observes NZST (UTC+12) in winter and NZDT (UTC+13) in summer.
 * These tests pin the offset conversion and the DST boundary handling.
 */
final class TimeParserTest extends TestCase
{
    private AucklandTimeParser $parser;

    protected function setUp(): void
    {
        $this->parser = new AucklandTimeParser('Pacific/Auckland');
    }

    public function testSummerTimestampUsesPlusThirteen(): void
    {
        // 2026-01-15 is NZDT (+13): 12:00 local == 23:00 UTC the previous day.
        $instant = $this->parser->parse('2026-01-15T12:00:00');
        self::assertNotNull($instant);
        self::assertSame('2026-01-14T23:00:00+00:00', $instant->toIso8601());
    }

    public function testWinterTimestampUsesPlusTwelve(): void
    {
        // 2026-07-15 is NZST (+12): 12:00 local == 00:00 UTC same day.
        $instant = $this->parser->parse('2026-07-15T12:00:00');
        self::assertNotNull($instant);
        self::assertSame('2026-07-15T00:00:00+00:00', $instant->toIso8601());
    }

    public function testExplicitOffsetIsRespected(): void
    {
        $instant = $this->parser->parse('2026-07-15T12:00:00+02:00');
        self::assertNotNull($instant);
        self::assertSame('2026-07-15T10:00:00+00:00', $instant->toIso8601());
    }

    public function testZuluIsTreatedAsUtc(): void
    {
        $instant = $this->parser->parse('2026-07-15T12:00:00Z');
        self::assertNotNull($instant);
        self::assertSame('2026-07-15T12:00:00+00:00', $instant->toIso8601());
    }

    public function testSpaceSeparatorIsAccepted(): void
    {
        $instant = $this->parser->parse('2026-07-15 12:00:00');
        self::assertNotNull($instant);
        self::assertSame('2026-07-15T00:00:00+00:00', $instant->toIso8601());
    }

    public function testDstGapMomentStillResolvesDeterministically(): void
    {
        // 2026-09-27T02:30:00 does not exist (clocks jump 02:00 -> 03:00).
        // PHP resolves it forward; the parser must not error and must yield an instant.
        $instant = $this->parser->parse('2026-09-27T02:30:00');
        self::assertNotNull($instant);
        // Resolved as 03:30 NZDT (+13) == 14:30 UTC.
        self::assertSame('2026-09-26T14:30:00+00:00', $instant->toIso8601());
    }

    public function testGarbageIsRejected(): void
    {
        self::assertNull($this->parser->parse('not-a-date'));
        self::assertNull($this->parser->parse('2026-13-45T99:99:99'));
        self::assertNull($this->parser->parse('2026/07/15'));
        self::assertNull($this->parser->parse(''));
    }
}
