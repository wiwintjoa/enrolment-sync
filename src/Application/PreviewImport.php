<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Exception\InvalidFileException;
use EnrolmentSync\Application\Port\AuditLog;
use EnrolmentSync\Application\Port\BatchStore;
use EnrolmentSync\Application\Port\Clock;
use EnrolmentSync\Application\Port\EnrolmentStore;
use EnrolmentSync\Application\Port\IdGenerator;
use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Application\Port\RowStore;
use EnrolmentSync\Domain\Enrolment\EnrolmentFactory;
use EnrolmentSync\Domain\Import\Batch;
use EnrolmentSync\Infrastructure\Csv\CsvException;
use Throwable;

/**
 * Use case: turn an uploaded CSV into a persisted, classified preview batch.
 *
 * Streams rows in bounded chunks into PostgreSQL (never accumulating the file in
 * PHP memory), classifies them with set-based SQL, records the preview summary and
 * the enrolment-table snapshot used for the apply-time freshness check. It writes
 * NO enrolment data — only staging. See DECISIONS.md.
 */
final class PreviewImport
{
    private const STAGE_CHUNK = 1000;

    public function __construct(
        private readonly BatchStore $batches,
        private readonly RowStore $rows,
        private readonly EnrolmentStore $enrolments,
        private readonly EnrolmentFactory $factory,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {
    }

    public function run(RowSource $source): Batch
    {
        $sha256 = $source->sha256();

        try {
            $header = $source->headerNames();
        } catch (CsvException $e) {
            throw new InvalidFileException($e->getMessage());
        }

        $publicId = $this->ids->next();
        $dbId = $this->batches->create($publicId, $source->originalName(), $sha256, $source->storedPath(), $header);

        try {
            $buffer = [];
            $now = $this->clock->now()->toIso8601();

            foreach ($source->rows() as $raw) {
                $result = $this->factory->create($raw->line, $raw->values);
                $buffer[] = $result->isValid()
                    ? $this->stagedValid($result, $raw->raw)
                    : $this->stagedInvalid($raw, $result->reason?->value ?? 'missing_field');

                if (count($buffer) >= self::STAGE_CHUNK) {
                    $this->rows->insertChunk($dbId, $buffer);
                    $buffer = [];
                }
            }
            if ($buffer !== []) {
                $this->rows->insertChunk($dbId, $buffer);
            }

            $this->rows->classify($dbId);
            $totals = $this->rows->summary($dbId);
            $snapshot = $this->enrolments->snapshot();

            $this->batches->markPreviewed(
                $dbId,
                $totals,
                $totals['total'],
                $snapshot['count'],
                $snapshot['versionSum'],
                $now
            );

            $this->audit->record([
                'event' => 'preview',
                'batch' => $publicId,
                'filename' => $source->originalName(),
                'sha256' => $sha256,
                'totals' => $totals,
            ]);

            $batch = $this->batches->find($publicId);
            if ($batch === null) {
                throw new Throwable('Batch vanished after preview');
            }

            return $batch;
        } catch (Throwable $t) {
            $this->batches->markFailed($dbId, $t->getMessage());
            throw $t;
        }
    }

    /**
     * @param list<string> $raw
     * @return array<string, mixed>
     */
    private function stagedValid(\EnrolmentSync\Domain\Import\ValidationResult $result, array $raw): array
    {
        $e = $result->enrolment;

        return [
            'line' => $e->line,
            'action' => null,      // resolved by classify()
            'reason' => null,
            'note' => null,
            'applyable' => false,
            'email' => $e->email,
            'course_code' => $e->courseCode,
            'first_name' => $e->firstName,
            'last_name' => $e->lastName,
            'role' => $e->role,
            'status' => $e->status,
            'starts_at' => $e->startsAt->toIso8601(),
            'ends_at' => $e->endsAt->toIso8601(),
            'source_updated_at' => $e->sourceUpdatedAt->toIso8601(),
            'raw' => json_encode($raw, JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * @param \EnrolmentSync\Domain\Import\RawRow $raw
     * @return array<string, mixed>
     */
    private function stagedInvalid($raw, string $reason): array
    {
        return [
            'line' => $raw->line,
            'action' => 'skip',
            'reason' => $reason,
            'note' => 'row fails validation',
            'applyable' => false,
            'email' => null,
            'course_code' => null,
            'first_name' => null,
            'last_name' => null,
            'role' => null,
            'status' => null,
            'starts_at' => null,
            'ends_at' => null,
            'source_updated_at' => null,
            'raw' => json_encode($raw->raw, JSON_UNESCAPED_UNICODE),
        ];
    }
}
