<?php

declare(strict_types=1);

namespace EnrolmentSync\Http\Controller;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Http\Request;
use EnrolmentSync\Http\Response;

final class HealthController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function handle(): void
    {
        $db = 'ok';
        try {
            $this->app->pdo()->query('SELECT 1')->fetchColumn();
        } catch (\Throwable $e) {
            $db = 'error';
        }

        Response::json(['status' => 'ok', 'database' => $db]);
    }
}
