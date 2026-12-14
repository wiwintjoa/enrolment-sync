<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Port\AuditLog;
use EnrolmentSync\Application\Port\BatchStore;
use EnrolmentSync\Application\Port\Clock;
use EnrolmentSync\Application\Port\EnrolmentStore;
use EnrolmentSync\Application\Port\IdGenerator;
use EnrolmentSync\Application\Port\RowStore;
use EnrolmentSync\Application\Port\UnitOfWork;
use EnrolmentSync\Config;
use EnrolmentSync\Domain\Enrolment\EnrolmentFactory;
use EnrolmentSync\Infrastructure\Database\ConnectionFactory;
use EnrolmentSync\Infrastructure\Database\PdoUnitOfWork;
use EnrolmentSync\Infrastructure\Database\PostgresBatchStore;
use EnrolmentSync\Infrastructure\Database\PostgresEnrolmentStore;
use EnrolmentSync\Infrastructure\Database\PostgresRowStore;
use EnrolmentSync\Infrastructure\Database\Schema;
use EnrolmentSync\Infrastructure\Database\SystemClock;
use EnrolmentSync\Infrastructure\Id\RandomIdGenerator;
use EnrolmentSync\Infrastructure\Log\FileAuditLog;
use EnrolmentSync\Infrastructure\Time\AucklandTimeParser;
use PDO;

/**
 * Composition root. Builds the ports and use cases from configuration so the CLI,
 * HTTP and MCP adapters all share one wiring — and therefore one set of rules.
 */
final class Application
{
    private readonly PDO $pdo;
    private ?PreviewImport $preview = null;
    private ?GetPreview $getPreview = null;
    private ?ApplyImport $apply = null;
    private ?ExportRejects $rejects = null;

    public function __construct(public readonly Config $config)
    {
        $this->pdo = (new ConnectionFactory($config))->make();
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @return list<string> migration versions applied by this call */
    public function createSchema(): array
    {
        $migrationsDir = dirname(__DIR__, 2) . '/migrations';

        return (new Schema($this->pdo, $migrationsDir))->create();
    }

    public function previewImport(): PreviewImport
    {
        return $this->preview ??= new PreviewImport(
            $this->batchStore(),
            $this->rowStore(),
            $this->enrolmentStore(),
            new EnrolmentFactory(new AucklandTimeParser($this->config->sourceTimezone)),
            $this->idGenerator(),
            $this->clock(),
            $this->auditLog(),
        );
    }

    public function getPreview(): GetPreview
    {
        return $this->getPreview ??= new GetPreview($this->batchStore(), $this->rowStore());
    }

    public function applyImport(): ApplyImport
    {
        return $this->apply ??= new ApplyImport(
            $this->batchStore(),
            $this->enrolmentStore(),
            $this->unitOfWork(),
            $this->clock(),
            $this->auditLog(),
            $this->config->previewTtlSeconds,
        );
    }

    public function exportRejects(): ExportRejects
    {
        return $this->rejects ??= new ExportRejects($this->batchStore(), $this->rowStore());
    }

    public function rowStore(): RowStore
    {
        return new PostgresRowStore($this->pdo);
    }

    private function batchStore(): BatchStore
    {
        return new PostgresBatchStore($this->pdo);
    }

    private function enrolmentStore(): EnrolmentStore
    {
        return new PostgresEnrolmentStore($this->pdo);
    }

    private function unitOfWork(): UnitOfWork
    {
        return new PdoUnitOfWork($this->pdo);
    }

    private function idGenerator(): IdGenerator
    {
        return new RandomIdGenerator();
    }

    private function clock(): Clock
    {
        return new SystemClock();
    }

    private function auditLog(): AuditLog
    {
        return new FileAuditLog($this->config->logPath);
    }
}
