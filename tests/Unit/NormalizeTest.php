<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Domain\Value\CourseCode;
use EnrolmentSync\Domain\Value\DisplayName;
use EnrolmentSync\Domain\Value\Email;
use EnrolmentSync\Domain\Value\Instant;
use PHPUnit\Framework\TestCase;

final class NormalizeTest extends TestCase
{
    public function testEmailIsTrimmedAndLowercased(): void
    {
        self::assertSame('user15@example.com', Email::normalise("  USER15@EXAMPLE.COM \t"));
    }

    public function testEmailRejectsDoubleAt(): void
    {
        self::assertFalse(Email::isValid(Email::normalise('john@example.com@example.com')));
    }

    public function testEmailRejectsMissingDomain(): void
    {
        self::assertFalse(Email::isValid('noone@'));
        self::assertFalse(Email::isValid(''));
    }

    public function testEmailAcceptsNormalAddress(): void
    {
        self::assertTrue(Email::isValid(Email::normalise('Aroha.O_Brien@Example.ac.nz')));
    }

    public function testNameCollapsesWhitespaceButPreservesCase(): void
    {
        self::assertSame('van der Berg', DisplayName::normalise("  van   der\nBerg  "));
        self::assertSame("Sofia O'Brien", DisplayName::normalise("Sofia  O'Brien"));
        self::assertSame('Āne McDonald', DisplayName::normalise('Āne McDonald'));
    }

    public function testCourseCodeIsUppercased(): void
    {
        self::assertSame('CS101', CourseCode::normalise(' cs101 '));
        self::assertSame('PHY210', CourseCode::normalise('PHY210'));
    }

    public function testInstantNormalisesToUtc(): void
    {
        $nzdt = Instant::fromEpoch(1700000000);
        self::assertStringEndsWith('+00:00', $nzdt->toIso8601());
        self::assertSame(1700000000, $nzdt->epoch());
    }

    public function testIsOlderThanComparesInstants(): void
    {
        self::assertTrue(Instant::fromEpoch(100)->isOlderThan(Instant::fromEpoch(200)));
        self::assertFalse(Instant::fromEpoch(200)->isOlderThan(Instant::fromEpoch(200)));
    }
}
