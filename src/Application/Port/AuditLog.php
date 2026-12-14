<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/**
 * Append-only audit log for import runs. Shared by CLI, HTTP and MCP so every
 * entry — regardless of entry point — is recorded identically.
 */
interface AuditLog
{
    /** @param array<string, mixed> $event */
    public function record(array $event): void;
}
