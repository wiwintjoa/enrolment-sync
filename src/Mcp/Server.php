<?php

declare(strict_types=1);

namespace EnrolmentSync\Mcp;

use EnrolmentSync\Application\Application;
use EnrolmentSync\Infrastructure\Csv\CsvFileSource;
use Throwable;

/**
 * Optional MCP (Model Context Protocol) stdio adapter. It exposes preview_import and
 * apply_import as THIN wrappers over the same application services — no import rules
 * are duplicated here.
 *
 * The apply gate: preview_import returns an unguessable token (the batch's random
 * public id). apply_import requires that token AND the same file; the token is bound
 * to the batch's stored SHA-256, so a missing, unknown, mismatched-file, expired or
 * already-consumed token is refused. An agent must see the preview before anything is
 * written. See DECISIONS.md.
 */
final class Server
{
    private const PROTOCOL = '2024-11-05';

    public function __construct(private readonly Application $app)
    {
    }

    /** Handle one JSON-RPC line; returns a response array, or null for notifications. */
    public function handle(string $line): ?array
    {
        $req = json_decode($line, true);
        if (!is_array($req) || !isset($req['method'])) {
            return $this->error(null, -32600, 'Invalid request');
        }

        $id = $req['id'] ?? null;
        $method = (string) $req['method'];

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => self::PROTOCOL,
                'capabilities' => ['tools' => new \stdClass()],
                'serverInfo' => ['name' => 'enrolment-sync', 'version' => '1.0.0'],
            ]),
            'ping' => $this->result($id, new \stdClass()),
            'tools/list' => $this->result($id, ['tools' => $this->toolDefs()]),
            'tools/call' => $this->result($id, $this->callTool((array) ($req['params'] ?? []))),
            default => str_starts_with($method, 'notifications/')
                ? null
                : $this->error($id, -32601, 'Method not found'),
        };
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed> a tools/call result envelope
     */
    private function callTool(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = (array) ($params['arguments'] ?? []);

        [$ok, $payload] = match ($name) {
            'preview_import' => $this->preview($args),
            'apply_import' => $this->apply($args),
            default => [false, ['error' => "unknown tool: {$name}"]],
        };

        return [
            'content' => [['type' => 'text', 'text' => (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
            'isError' => !$ok,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{0:bool, 1:array<string, mixed>}
     */
    private function preview(array $args): array
    {
        $file = (string) ($args['file'] ?? '');
        if ($file === '' || !is_file($file) || !is_readable($file)) {
            return [false, ['error' => 'file not found or unreadable']];
        }

        try {
            $batch = $this->app->previewImport()->run(new CsvFileSource($file, basename($file)));
        } catch (Throwable $e) {
            return [false, ['error' => $e->getMessage()]];
        }

        return [true, [
            'token' => $batch->publicId,
            'totals' => $batch->totals,
            'rowsTotal' => $batch->rowsTotal,
            'note' => 'Call apply_import with this token and the SAME file to write.',
        ]];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{0:bool, 1:array<string, mixed>}
     */
    private function apply(array $args): array
    {
        $token = (string) ($args['token'] ?? '');
        $file = (string) ($args['file'] ?? '');

        if ($token === '') {
            return [false, ['error' => 'a token from preview_import is required']];
        }
        if ($file === '' || !is_file($file) || !is_readable($file)) {
            return [false, ['error' => 'file is required and must be readable']];
        }

        try {
            $batch = $this->app->getPreview()->batch($token);
            $sha = hash_file('sha256', $file);
            if ($sha === false || !hash_equals($batch->fileSha256, $sha)) {
                return [false, ['error' => 'token does not match this file; re-run preview_import']];
            }

            $result = $this->app->applyImport()->run($token);
        } catch (Throwable $e) {
            return [false, ['error' => $e->getMessage()]];
        }

        return [true, [
            'alreadyApplied' => $result->alreadyApplied,
            'created' => $result->created,
            'updated' => $result->updated,
        ]];
    }

    /** @return list<array<string, mixed>> */
    private function toolDefs(): array
    {
        return [
            [
                'name' => 'preview_import',
                'description' => 'Validate and preview an enrolment CSV without writing. Returns a token required by apply_import.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['file' => ['type' => 'string', 'description' => 'Path to the CSV file']],
                    'required' => ['file'],
                ],
            ],
            [
                'name' => 'apply_import',
                'description' => 'Apply a previously previewed import. Requires the token from preview_import for the SAME file.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'file' => ['type' => 'string', 'description' => 'The same CSV path that was previewed'],
                        'token' => ['type' => 'string', 'description' => 'Token returned by preview_import'],
                    ],
                    'required' => ['file', 'token'],
                ],
            ],
        ];
    }

    /** @param mixed $id */
    private function result($id, array $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @param mixed $id */
    private function error($id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
