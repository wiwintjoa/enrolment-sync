<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Database;

use EnrolmentSync\Application\Port\UnitOfWork;
use PDO;
use Throwable;

final class PdoUnitOfWork implements UnitOfWork
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function run(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $fn();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $t) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $t;
        }
    }
}
