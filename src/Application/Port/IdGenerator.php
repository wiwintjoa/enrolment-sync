<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/**
 * Produces the unguessable public identifier for a batch (also used as the MCP
 * apply token). Implementations must be cryptographically random.
 */
interface IdGenerator
{
    public function next(): string;
}
