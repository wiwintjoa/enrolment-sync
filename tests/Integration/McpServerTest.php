<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Mcp\Server;

final class McpServerTest extends IntegrationTestCase
{
    /** @return array{ok:bool, payload:array<string, mixed>} */
    private function call(Server $server, string $tool, array $args): array
    {
        $resp = $server->handle(json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $args],
        ], JSON_THROW_ON_ERROR));

        $text = $resp['result']['content'][0]['text'] ?? '{}';

        return ['ok' => !($resp['result']['isError'] ?? true), 'payload' => json_decode((string) $text, true)];
    }

    public function testApplyGateRequiresTokenBoundToTheSameFile(): void
    {
        $path = $this->writeCsv($this->header() . "\n" . $this->row('user1@example.com', 'A', 'B', 'CS101', 'student', 'active') . "\n");
        $server = new Server($this->app);

        $preview = $this->call($server, 'preview_import', ['file' => $path]);
        self::assertTrue($preview['ok']);
        $token = $preview['payload']['token'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);
        self::assertSame(0, $this->enrolmentCount(), 'preview must not write');

        // Missing token is refused.
        self::assertFalse($this->call($server, 'apply_import', ['file' => $path])['ok']);

        // A valid token but a different file is refused (bound to file identity).
        $other = $this->writeCsv($this->header() . "\n" . $this->row('user2@example.com', 'C', 'D', 'CS101', 'student', 'active') . "\n");
        self::assertFalse($this->call($server, 'apply_import', ['file' => $other, 'token' => $token])['ok']);

        // Correct token + same file applies.
        $applied = $this->call($server, 'apply_import', ['file' => $path, 'token' => $token]);
        self::assertTrue($applied['ok']);
        self::assertSame(1, $applied['payload']['created']);
        self::assertSame(1, $this->enrolmentCount());
    }
}
