<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Id;

use EnrolmentSync\Application\Port\IdGenerator;

final class RandomIdGenerator implements IdGenerator
{
    public function next(): string
    {
        return bin2hex(random_bytes(16));
    }
}
