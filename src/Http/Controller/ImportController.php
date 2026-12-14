<?php

declare(strict_types=1);

namespace EnrolmentSync\Http\Controller;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Application\Exception\InvalidFileException;
use EnrolmentSync\Config;
use EnrolmentSync\Domain\Import\Batch;
use EnrolmentSync\Http\Request;
use EnrolmentSync\Http\Response;
use EnrolmentSync\Infrastructure\Csv\CsvFileSource;

/**
 * Thin HTTP adapter over the shared application services. It contains no import
 * logic — it only translates uploads/queries into use-case calls and formats JSON.
 */
final class ImportController
{
    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
    ) {
    }

    public function preview(Request $req): void
    {
        $upload = $req->upload;
        if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidFileException('No file uploaded (multipart field "file").');
        }

        $size = (int) ($upload['size'] ?? 0);
        if ($size <= 0) {
            throw new InvalidFileException('Uploaded file is empty.');
        }
        if ($size > $this->config->maxUploadBytes) {
            throw new InvalidFileException(sprintf('File exceeds the maximum size of %d bytes.', $this->config->maxUploadBytes));
        }

        $tmp = (string) ($upload['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidFileException('Invalid upload.');
        }

        $original = (string) ($upload['name'] ?? 'upload.csv');
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $original) ?: 'upload.csv';
        $dest = $this->uploadDir() . '/' . bin2hex(random_bytes(8)) . '-' . $safe;

        if (!move_uploaded_file($tmp, $dest)) {
            throw new InvalidFileException('Could not store the uploaded file.');
        }

        $batch = $this->app->previewImport()->run(new CsvFileSource($dest, $original));

        Response::json([
            'batchId' => $batch->publicId,
            'status' => $batch->status->value,
            'totals' => $batch->totals,
            'rowsTotal' => $batch->rowsTotal,
        ], 201);
    }

    public function show(string $id): void
    {
        Response::json($this->batchView($this->app->getPreview()->batch($id)));
    }

    public function rows(Request $req, string $id): void
    {
        $limit = max(1, min(500, (int) ($req->str('limit', '50') ?? '50')));
        $offset = max(0, (int) ($req->str('offset', '0') ?? '0'));

        $page = $this->app->getPreview()->rows($id, $req->str('action'), $req->str('reason'), $limit, $offset);

        Response::json([
            'batchId' => $id,
            'total' => $page['total'],
            'limit' => $limit,
            'offset' => $offset,
            'rows' => $page['rows'],
        ]);
    }

    public function apply(string $id): void
    {
        $result = $this->app->applyImport()->run($id);

        Response::json([
            'batchId' => $id,
            'status' => 'applied',
            'alreadyApplied' => $result->alreadyApplied,
            'created' => $result->created,
            'updated' => $result->updated,
            'guardSkips' => $result->guardSkips,
            'totals' => $result->totals,
        ]);
    }

    public function rejects(string $id): void
    {
        // Resolve the batch BEFORE emitting CSV headers, so an unknown id yields a
        // clean JSON error rather than corrupted output.
        $this->app->getPreview()->batch($id);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rejects-' . $id . '.csv"');
        $out = fopen('php://output', 'wb');
        $this->app->exportRejects()->write($id, $out);
        fclose($out);
    }

    /** @return array<string, mixed> */
    private function batchView(Batch $batch): array
    {
        return [
            'batchId' => $batch->publicId,
            'filename' => $batch->filename,
            'status' => $batch->status->value,
            'totals' => $batch->totals,
            'rowsTotal' => $batch->rowsTotal,
            'createdAt' => $batch->createdAt,
            'previewedAt' => $batch->previewedAt,
            'appliedAt' => $batch->appliedAt,
            'error' => $batch->error,
        ];
    }

    private function uploadDir(): string
    {
        $dir = $this->config->uploadDir;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new InvalidFileException('Cannot create upload directory.');
        }

        return $dir;
    }
}
