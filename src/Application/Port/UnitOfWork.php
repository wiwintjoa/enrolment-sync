<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/**
 * Runs a unit of work inside a single database transaction, committing on success
 * and rolling back on any throwable. Lets the use cases express "apply atomically"
 * without depending on a concrete connection.
 */
interface UnitOfWork
{
    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function run(callable $fn): mixed;
}
