<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Domain\Enrolment\EnrolmentFactory;
use EnrolmentSync\Domain\Import\ReasonCode;
use EnrolmentSync\Infrastructure\Time\AucklandTimeParser;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    private EnrolmentFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new EnrolmentFactory(new AucklandTimeParser('Pacific/Auckland'));
    }

    /** @return array<string, string> */
    private function baseRow(): array
    {
        return [
            'email' => 'User1@Example.com',
            'first_name' => 'Linh',
            'last_name' => 'Nakamura',
            'course_code' => 'phy210',
            'role' => 'STUDENT',
            'status' => 'active',
            'starts_at' => '2026-03-11T09:00:00',
            'ends_at' => '2026-11-11T17:00:00',
            'source_updated_at' => '2026-02-11T08:00:00',
        ];
    }

    public function testValidRowNormalisesFields(): void
    {
        $result = $this->factory->create(1, $this->baseRow());
        self::assertTrue($result->isValid());
        $e = $result->enrolment;
        self::assertSame('user1@example.com', $e->email);
        self::assertSame('PHY210', $e->courseCode);
        self::assertSame('student', $e->role);
        self::assertSame('active', $e->status);
    }

    public function testMissingRequiredField(): void
    {
        $row = $this->baseRow();
        $row['last_name'] = '   ';
        self::assertSame(ReasonCode::MissingField, $this->factory->create(1, $row)->reason);
    }

    public function testInvalidEmail(): void
    {
        $row = $this->baseRow();
        $row['email'] = 'john@example.com@example.com';
        self::assertSame(ReasonCode::InvalidEmail, $this->factory->create(1, $row)->reason);
    }

    public function testBadDate(): void
    {
        $row = $this->baseRow();
        $row['starts_at'] = '31/03/2026';
        self::assertSame(ReasonCode::BadDate, $this->factory->create(1, $row)->reason);
    }

    public function testEndsBeforeStart(): void
    {
        $row = $this->baseRow();
        $row['ends_at'] = '2026-01-01T09:00:00';
        self::assertSame(ReasonCode::EndsBeforeStart, $this->factory->create(1, $row)->reason);
    }

    public function testUnknownRoleMapsToMissingField(): void
    {
        $row = $this->baseRow();
        $row['role'] = 'overseer';
        self::assertSame(ReasonCode::MissingField, $this->factory->create(1, $row)->reason);
    }

    public function testUnknownStatusMapsToMissingField(): void
    {
        $row = $this->baseRow();
        $row['status'] = 'archived';
        self::assertSame(ReasonCode::MissingField, $this->factory->create(1, $row)->reason);
    }

    public function testValidationPrecedenceEmailBeatsDate(): void
    {
        // Both bad; email is checked before dates, so invalid_email wins.
        $row = $this->baseRow();
        $row['email'] = 'nope';
        $row['starts_at'] = 'garbage';
        self::assertSame(ReasonCode::InvalidEmail, $this->factory->create(1, $row)->reason);
    }
}
