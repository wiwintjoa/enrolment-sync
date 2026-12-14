<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Application\Exception\StalePreviewException;
use EnrolmentSync\Domain\Import\Batch;
use PDOException;

final class ImportFlowTest extends IntegrationTestCase
{
    /** @return array{action:string, reason:string} */
    private function outcome(Batch $batch, int $line): array
    {
        $stmt = $this->pdo->prepare('SELECT action, reason FROM import_rows WHERE batch_id = ? AND line = ?');
        $stmt->execute([$batch->dbId, $line]);
        $row = $stmt->fetch();
        self::assertNotFalse($row, "no staged row for line {$line}");

        return ['action' => (string) $row['action'], 'reason' => (string) $row['reason']];
    }

    public function testPreviewDoesNotMutateEnrolments(): void
    {
        $path = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'Linh', 'Nakamura', 'PHY210', 'student', 'active') . "\n");
        $batch = $this->preview($path);

        self::assertSame(1, $batch->totals['create']);
        self::assertSame(0, $this->enrolmentCount(), 'preview must write no enrolment data');
    }

    public function testApplyCreatesNormalisedRows(): void
    {
        $path = $this->writeCsv($this->header() . "\n" . $this->row('User1@Example.com', 'Linh', 'Nakamura', 'phy210', 'student', 'active') . "\n");
        $batch = $this->preview($path);
        $this->app->applyImport()->run($batch->publicId);

        self::assertSame(1, $this->enrolmentCount());
        $stored = $this->findEnrolment('user1@example.com', 'PHY210');
        self::assertNotNull($stored, 'identity must be normalised (lower email, upper course)');
        self::assertSame(1, (int) $stored['version']);
    }

    public function testReapplyingSameBatchIsIdempotent(): void
    {
        $path = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'A', 'B', 'CS101', 'student', 'active') . "\n");
        $batch = $this->preview($path);

        $first = $this->app->applyImport()->run($batch->publicId);
        self::assertSame(1, $first->created);

        $second = $this->app->applyImport()->run($batch->publicId);
        self::assertTrue($second->alreadyApplied);
        self::assertSame(0, $second->created);
        self::assertSame(1, $this->enrolmentCount());

        $stored = $this->findEnrolment('user1@example.com', 'CS101');
        self::assertSame(1, (int) $stored['version'], 'a second apply must not bump the version');
    }

    public function testReimportingSameFileIsUnchanged(): void
    {
        $path = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'A', 'B', 'CS101', 'student', 'active') . "\n");
        $this->app->applyImport()->run($this->preview($path)->publicId);

        $again = $this->preview($path);
        self::assertSame(1, $again->totals['unchanged']);
        self::assertSame(0, $again->totals['create']);
        self::assertSame(0, $again->totals['update']);
    }

    public function testOlderSourceDoesNotOverwriteNewerStored(): void
    {
        $create = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'Linh', 'N', 'PHY210', 'student', 'active', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-02-11T08:00:00') . "\n");
        $this->app->applyImport()->run($this->preview($create)->publicId);

        $older = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'Omar', 'X', 'PHY210', 'student', 'active', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-01-01T08:00:00') . "\n");
        $batch = $this->preview($older);
        self::assertSame(['action' => 'skip', 'reason' => 'stale_source'], $this->outcome($batch, 1));

        $this->app->applyImport()->run($batch->publicId);
        self::assertSame('Linh', $this->findEnrolment('user1@example.com', 'PHY210')['first_name'], 'older data must not overwrite');
    }

    public function testNewerSourceUpdatesStoredRow(): void
    {
        $create = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'Linh', 'N', 'PHY210', 'student', 'active', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-02-11T08:00:00') . "\n");
        $this->app->applyImport()->run($this->preview($create)->publicId);

        $newer = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'Omar', 'N', 'PHY210', 'student', 'suspended', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-05-01T08:00:00') . "\n");
        $batch = $this->preview($newer);
        self::assertSame(['action' => 'update', 'reason' => 'ok'], $this->outcome($batch, 1));

        $result = $this->app->applyImport()->run($batch->publicId);
        self::assertSame(1, $result->updated);
        $stored = $this->findEnrolment('user1@example.com', 'PHY210');
        self::assertSame('Omar', $stored['first_name']);
        self::assertSame('suspended', $stored['status']);
        self::assertSame(2, (int) $stored['version']);
    }

    public function testStalePreviewIsRejectedWhenDatabaseChanges(): void
    {
        $path = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'A', 'B', 'CS101', 'student', 'active') . "\n");
        $batch = $this->preview($path);

        // Simulate a concurrent write after the preview.
        $this->pdo->exec("INSERT INTO enrolments (email, course_code, first_name, last_name, role, status, starts_at, ends_at, source_updated_at) VALUES ('other@e.com','X1','O','O','student','active','2026-01-01','2026-12-01','2026-01-01')");

        $this->expectException(StalePreviewException::class);
        $this->app->applyImport()->run($batch->publicId);
    }

    public function testRoleConflictMarksEveryAffectedRow(): void
    {
        $path = $this->writeCsv($this->header() . "\n"
            . $this->row('user1@example.com', 'A', 'B', 'CS101', 'student', 'active') . "\n"
            . $this->row('user1@example.com', 'C', 'D', 'CS101', 'teacher', 'active') . "\n");
        $batch = $this->preview($path);

        self::assertSame(['action' => 'conflict', 'reason' => 'role_conflict_in_file'], $this->outcome($batch, 1));
        self::assertSame(['action' => 'conflict', 'reason' => 'role_conflict_in_file'], $this->outcome($batch, 2));

        $this->app->applyImport()->run($batch->publicId);
        self::assertSame(0, $this->enrolmentCount(), 'conflicting rows are never applied');
    }

    public function testDuplicatePrecedenceWithinFile(): void
    {
        $path = $this->writeCsv($this->header() . "\n"
            . $this->row('user1@example.com', 'First', 'B', 'CS101', 'student', 'active', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-02-11T08:00:00') . "\n"
            . $this->row('user1@example.com', 'Older', 'B', 'CS101', 'student', 'active', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-01-01T08:00:00') . "\n"
            . $this->row('user1@example.com', 'Newer', 'B', 'CS101', 'student', 'active', '2026-03-11T09:00:00', '2026-11-11T17:00:00', '2026-03-01T08:00:00') . "\n");
        $batch = $this->preview($path);

        self::assertSame(['action' => 'create', 'reason' => 'ok'], $this->outcome($batch, 1));
        self::assertSame(['action' => 'skip', 'reason' => 'stale_source'], $this->outcome($batch, 2));
        self::assertSame(['action' => 'skip', 'reason' => 'duplicate_in_file'], $this->outcome($batch, 3));

        $this->app->applyImport()->run($batch->publicId);
        self::assertSame(1, $this->enrolmentCount());
        self::assertSame('First', $this->findEnrolment('user1@example.com', 'CS101')['first_name'], 'the first occurrence wins');
    }

    public function testIdentityUniquenessIsEnforcedByTheDatabase(): void
    {
        $sql = "INSERT INTO enrolments (email, course_code, first_name, last_name, role, status, starts_at, ends_at, source_updated_at) VALUES ('dup@e.com','C1','A','B','student','active','2026-01-01','2026-12-01','2026-01-01')";
        $this->pdo->exec($sql);

        $this->expectException(PDOException::class);
        $this->pdo->exec($sql);
    }
}
