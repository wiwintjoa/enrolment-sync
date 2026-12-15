# Enrolment Sync

Loads SIS enrolment CSV exports into PostgreSQL through a **web UI**, a **CLI** and an
**HTTP API** (plus an optional **MCP server**), all sharing one import core.

Flow: **Upload → Stream-parse → Validate → Staged diff preview → Explicit apply → Result / rejects**

**Documentation:** [`docs/SOLUTION.md`](docs/SOLUTION.md) is the short summary of key
decisions and how AI tools were used; [`docs/DECISIONS.md`](docs/DECISIONS.md) is the full
item-by-item rationale; [`docs/IMPLEMENTATION_PLAN.md`](docs/IMPLEMENTATION_PLAN.md) is the
original plan this build follows.

## Architecture

A modular monolith. One PHP application, one import core, four thin adapters.

```
React UI ──HTTP──┐
                 ├── Application services ── Domain ──┐
CLI  ────────────┤                                    ├── PostgreSQL
MCP (optional) ──┘   Infrastructure (CSV, Postgres) ──┘
```

- **Domain** (`src/Domain`) — value objects, enrolment identity + rules, row/batch types,
  validation order. Depends on nothing external.
- **Application** (`src/Application`) — use cases (`PreviewImport`, `GetPreview`,
  `ApplyImport`, `ExportRejects`) and the ports they need. Coordinates domain + persistence.
- **Infrastructure** (`src/Infrastructure`) — streaming CSV, PostgreSQL stores, schema,
  timezone parsing. Implements the ports.
- **Adapters** (`src/Http`, `src/Cli`, `src/Mcp`) — translate input into use-case calls and
  format output. They contain no import logic.

UI, CLI, HTTP and MCP therefore always behave identically.

## Stack

| Piece | Tech |
|---|---|
| Import core + API | PHP 8.4 (`src/`), streaming, bounded memory |
| CLI | `bin/sync` |
| HTTP API | `public/index.php` (PHP built-in server) |
| Web UI | React + TypeScript (Vite) in `web/` |
| Database | PostgreSQL 16 |
| Optional MCP | `mcp/server.php` (stdio, newline JSON-RPC) |

## Quick start (Docker)

```bash
cp .env.example .env        # optional; defaults are safe for local dev
docker compose up
```

- UI: http://localhost:5173
- API: http://localhost:8000 (`GET /api/health`)
- Database: `localhost:5432`

The `api` container installs dependencies and creates the schema on start, so
`docker compose up` is enough to run the whole application.

## CLI

```bash
# Preview without touching enrolment data (prints the classification contract)
php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json

# Preview + apply
php bin/sync import --file sample/enrolments_sample.csv

# Create the schema (idempotent)
php bin/sync create-schema
```

- JSON stdout is **exactly** `{"rows":[{"line":1,"action":"create","reason":"ok"}]}`; `line`
  is the 1-based data row (header excluded). All diagnostics go to stderr.
- Actions: `create`, `update`, `unchanged`, `skip`, `conflict`.
- Reasons: `ok`, `invalid_email`, `missing_field`, `bad_date`, `ends_before_start`,
  `role_conflict_in_file`, `stale_source`, `duplicate_in_file`.
- Exit codes: `0` success, `1` runtime error, `2` usage error.

## HTTP API

| Method & path | Purpose |
|---|---|
| `GET  /api/health` | liveness |
| `POST /api/imports/preview` | multipart upload (field `file`) → preview; returns `{batchId, status, totals, rowsTotal}` |
| `GET  /api/imports/{id}` | batch state + summary |
| `GET  /api/imports/{id}/rows?action=&reason=&limit=&offset=` | paginated, filterable preview rows |
| `POST /api/imports/{id}/apply` | apply the reviewed batch (idempotent; refuses stale/expired) |
| `GET  /api/imports/{id}/rejects.csv` | stream rejected/conflicting rows for fixing |

Errors are JSON: `{"error":{"code":"...","message":"..."}}` with an appropriate status
(400 invalid file, 404 unknown batch, 409 stale/invalid transition, 500 server error).

Smoke test: `sh scripts/api-smoke.sh`

## Web UI

`docker compose up` serves it at http://localhost:5173: upload a CSV, see the preview with
action/reason filters and paging, apply, see the result, and download `rejects.csv`.

## Optional MCP server

```bash
php mcp/server.php   # newline-delimited JSON-RPC on stdio
```

Tools: `preview_import {file}` (returns summary + token) and `apply_import {file, token}`.
`apply_import` refuses without a token issued by `preview_import` **for the same file**, and
the batch's stored file hash is re-verified, so an agent must see the preview before anything
is written. Smoke test: `sh scripts/mcp-smoke.sh`.

## Tests

```bash
# PHP unit tests (no database needed)
./vendor/bin/phpunit --testsuite unit

# PHP integration tests (need a reachable PostgreSQL, see .env)
./vendor/bin/phpunit --testsuite integration

# Frontend (vitest + typecheck + build)
cd web && npm install && npm test && npm run build
```

## Performance & concurrency

- A 200,000-row file previews and applies with `php -d memory_limit=128M` (measured
  **~6 MiB peak**). Rows are streamed into PostgreSQL in bounded chunks and classified/applied
  with set-based SQL — never accumulated in PHP.
  Check: `sh scripts/perf-check.sh` (or `php -d memory_limit=128M scripts/perf-check.php var/big.csv`).
- Concurrent applies serialise on a transaction-scoped advisory lock; writes carry a
  freshness guard so a racing import can never overwrite fresher data.

## Configuration

All via environment (or a local `.env`, see `.env.example`) — nothing is hard-coded:

| Variable | Default | Meaning |
|---|---|---|
| `DB_HOST` / `DB_PORT` / `DB_USER` / `DB_PASSWORD` / `DB_NAME` | `localhost` / `5432` / `sync` / `sync` / `sync` | PostgreSQL connection |
| `SYNC_TIMEZONE` | `Pacific/Auckland` | institution timezone the exports were written in (naive timestamps) |
| `SYNC_LOG_PATH` | `logs/import-log.jsonl` | JSON-lines import audit log |
| `SYNC_UPLOAD_DIR` | `var/uploads` | API upload storage |
| `SYNC_PREVIEW_TTL_SECONDS` | `900` | preview freshness window |
| `SYNC_MAX_UPLOAD_BYTES` | `67108864` | API upload size limit |

## Repository layout

```
bin/sync              CLI entry
public/index.php      HTTP front controller
mcp/server.php        optional MCP stdio server
src/Domain            value objects, enrolment rules, import types
src/Application       use cases + ports
src/Infrastructure    CSV, PostgreSQL, time
src/Http              request/response, kernel, controllers, middleware
src/Cli               argv parsing + commands
src/Mcp               MCP stdio adapter
migrations/           versioned SQL schema
tests/                PHPUnit unit & integration suites
web/                  React + TypeScript UI (Vite)
scripts/              perf + smoke utilities
docs/                 CONVENTIONS, DECISIONS, IMPLEMENTATION_PLAN, SOLUTION
```
