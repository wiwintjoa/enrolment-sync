<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/**
 * Persistence and SQL-side classification of staged preview rows. All row-level
 * state lives here (not in PHP memory) so previews page, filter and export without
 * holding the file in RAM.
 */
interface RowStore
{
    /**
     * Insert a bounded chunk of staged rows. Each row is an associative array with
     * keys: line, action (nullable), reason (nullable), note, applyable, and the
     * normalised payload columns (nullable for invalid rows) plus raw (JSON string).
     *
     * @param list<array<string, mixed>> $rows
     */
    public function insertChunk(int $dbId, array $rows): void;

    /** Apply the in-file duplicate/stale, role-conflict and database-diff rules. */
    public function classify(int $dbId): void;

    /**
     * @return array{create:int,update:int,unchanged:int,skip:int,conflict:int,total:int}
     */
    public function summary(int $dbId): array;

    /**
     * One page of preview rows, stably ordered by line.
     *
     * @return array{total:int, rows:list<array<string, mixed>>}
     */
    public function page(int $dbId, ?string $action, ?string $reason, int $limit, int $offset): array;

    /**
     * Stream EVERY classified row (line, action, reason) in line order to $emit.
     * Used by the CLI to emit the exact JSON contract without buffering all rows.
     *
     * @param callable(array{line:int, action:string, reason:string}): void $emit
     */
    public function streamAll(int $dbId, callable $emit): void;

    /**
     * Stream every rejected/conflicting row (action skip or conflict) to $emit,
     * which receives the original column values plus line/action/reason.
     *
     * @param callable(array<string, mixed>): void $emit
     */
    public function streamRejects(int $dbId, callable $emit): void;
}
