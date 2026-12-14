<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Exception;

final class BatchNotFoundException extends ImportException
{
    public function __construct(string $publicId)
    {
        parent::__construct("Unknown import batch: {$publicId}", 'batch_not_found', 404);
    }
}
