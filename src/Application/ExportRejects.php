<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Exception\BatchNotFoundException;
use EnrolmentSync\Application\Port\BatchStore;
use EnrolmentSync\Application\Port\RowStore;

/**
 * Use case: stream a rejects.csv for a batch — every skip/conflict row, echoing the
 * original column values verbatim and appending line/action/reason so a person can
 * fix and re-upload. Written straight to the output stream, never buffered.
 */
final class ExportRejects
{
    public function __construct(
        private readonly BatchStore $batches,
        private readonly RowStore $rows,
    ) {
    }

    /**
     * @param resource $out a writable stream
     * @return int number of rejected rows written
     */
    public function write(string $publicId, $out): int
    {
        $batch = $this->batches->find($publicId);
        if ($batch === null) {
            throw new BatchNotFoundException($publicId);
        }

        $header = [...$batch->headerNames, 'line', 'action', 'reason'];

        // UTF-8 BOM so spreadsheet apps read Māori names correctly.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header, ',', '"', '\\');

        $written = 0;
        $this->rows->streamRejects($batch->dbId, static function (array $rec) use ($out, &$written): void {
            fputcsv($out, [...array_values($rec['raw']), $rec['line'], $rec['action'], $rec['reason']], ',', '"', '\\');
            $written++;
        });

        return $written;
    }
}
