# Enrolment Sync Implementation Plan

## 1. Goal and scope

Build the challenge as a modular monolith: one PHP 8.4 backend and import core, one React/TypeScript frontend, and PostgreSQL 16. The web UI, CLI, HTTP API, and optional MCP server must call the same application services so validation and import behavior stay consistent.

Required flow:

```text
CSV upload -> streaming parse -> validation -> staged diff preview -> explicit apply -> result/rejects
```

The implementation must handle up to 200,000 data rows with PHP `memory_limit=128M`, preserve newer stored data, normalize names and email, store timestamps in UTC, report row-level problems, be idempotent, and protect against concurrent imports.

## 2. Architecture

Use a modular monolith rather than separate API and CLI backends. The frontend is a separate package, but it communicates with the backend only through HTTP.

```text
React UI ──HTTP──┐
                 ├── PHP application services ── PostgreSQL
CLI ─────────────┤
MCP (optional) ──┘
```

### Dependency direction

- **Domain** contains import rules, identities, normalized values, and row/batch result types. It must not depend on HTTP, CLI, or database libraries.
- **Application** implements use cases such as previewing and applying an import. It coordinates the domain and persistence interfaces.
- **Infrastructure** implements CSV reading, PostgreSQL repositories and staging, transactions, and external adapters.
- **HTTP, CLI, and MCP adapters** translate their input into application calls and format responses. They must not implement import rules themselves.
- **React UI** handles upload, preview display, filters, apply interaction, results, and rejects download. It never accesses PostgreSQL directly.

## 3. Proposed repository structure

```text
enrolment-sync/
├── bin/
│   └── sync                         # CLI entry point
├── public/
│   └── index.php                    # HTTP entry point
├── src/
│   ├── Domain/
│   │   ├── Import/                  # Batch lifecycle and row classifications
│   │   ├── Enrolment/               # Enrolment identity and business rules
│   │   └── Value/                   # Email, names, course codes, timestamps
│   ├── Application/
│   │   ├── PreviewImport.php
│   │   ├── ApplyImport.php
│   │   ├── GetPreview.php
│   │   └── ExportRejects.php
│   ├── Infrastructure/
│   │   ├── Csv/                     # Streaming CSV reader and parser
│   │   ├── Database/                # PostgreSQL repositories, staging, locking
│   │   └── Time/                    # Pacific/Auckland parsing and UTC conversion
│   ├── Http/
│   │   ├── Controller/
│   │   └── Middleware/
│   ├── Cli/
│   │   └── Command/
│   └── Mcp/                         # Optional stdio adapter
├── migrations/
├── tests/
│   ├── Unit/
│   ├── Integration/
│   └── Fixtures/
├── web/
│   └── src/
├── docs/
│   └── DECISIONS.md
├── docker-compose.yml
├── README.md
└── AI_USAGE.md
```

Keep classes focused and avoid unnecessary abstraction. Define interfaces at application boundaries where they make the core independently testable or allow a real adapter to be replaced.

## 4. Import batch lifecycle

Make preview and apply a persistent, explicit workflow rather than recomputing an untracked preview in the browser.

1. **Preview request:** Accept a CSV file, create an import batch, validate its header, then stream rows into staging in bounded chunks.
2. **Classification:** Apply validation first, then file-level duplicate and role-conflict rules, then compare valid rows with current database state. Persist each row's line number, action, reason, and enough normalized data to apply or export it.
3. **Preview response:** Return a batch identifier, summary counts, and a paginated/filterable view of row results. No enrolment data is changed at this stage.
4. **Apply request:** Accept the batch identifier. Confirm the batch is previewed and still valid against the database state, then apply eligible rows in a transaction using conditional upserts and database constraints.
5. **Completion:** Record applied/failed status and counts. Repeated apply requests for a completed batch must not apply it again.

For large files, keep staged rows and preview rows in PostgreSQL rather than retaining all rows in PHP memory or returning the entire preview as one response. Stream CSV input and process bounded chunks. Use PostgreSQL `COPY` or parameterized batch inserts where appropriate.

Define a preview expiry or freshness check. If relevant database data changes between preview and apply, reject the stale preview and require a fresh preview, or recompute its diff before writing. Choose one behavior and document it.

## 5. Database and concurrency design

- Use migrations and the required `php bin/sync create-schema` command for schema setup.
- Configure PostgreSQL connection settings through environment variables; do not hard-code credentials.
- Store normalized email and normalized display names. Store `starts_at`, `ends_at`, and `source_updated_at` as UTC instants.
- Add database uniqueness constraints for the selected enrolment identity so concurrent requests cannot create duplicate records.
- Protect apply with a transaction and a database-level locking strategy scoped to the relevant import/data set. Ensure failure rolls back the batch's writes.
- Use conditional updates so a row with an older `source_updated_at` cannot overwrite a newer stored value.
- Keep batch metadata and row-level results so the UI can paginate previews, export rejects, and safely retry/read status.
- Treat absent enrolments carefully. Do not implement deletions until the meaning of “file is the source of truth” is resolved and documented.

## 6. Shared application services

### `PreviewImport`

- Receives an uploaded file or CLI path through an adapter-provided input abstraction.
- Creates the batch and streams CSV rows.
- Validates and normalizes rows.
- Performs file-level conflict detection and database diffing.
- Stores row results and returns a batch identifier plus summary.

### `GetPreview`

- Returns a page of preview rows for a batch.
- Supports filters by action and reason, plus stable ordering by line number.

### `ApplyImport`

- Verifies batch state and freshness.
- Applies only eligible records transactionally.
- Refuses duplicate application and preserves newer stored data.
- Returns an auditable result summary.

### `ExportRejects`

- Streams a CSV of rows needing correction, preserving original values and adding a clear reason where appropriate.

The HTTP controllers, CLI commands, and MCP tools should be thin adapters around these services.

## 7. CSV, validation, and normalization

Implement a streaming parser that reports malformed input and consistently maps physical CSV rows to the required 1-based data line number (header excluded). Validate required headers once and validate each row independently.

Recommended validation order:

1. Required field presence and non-empty values.
2. Email syntax and normalization.
3. Role and status membership in the allowed values.
4. Strict ISO-8601 local timestamp parsing in `Pacific/Auckland`.
5. Timestamp validity, including daylight-saving gaps/ambiguities according to a documented policy.
6. `ends_at` must not precede `starts_at`.
7. File-level duplicate and role-conflict checks among otherwise valid rows.
8. Database diff and stale-source protection.

Use deterministic normalization functions and test them directly. Define handling for whitespace, Unicode names, apostrophes/hyphens, email case, course-code case, BOMs, blank lines, unknown columns, duplicate headers, malformed quoting, and extra columns. The supplied sample includes an extra `notes` column; document whether unknown columns are ignored or rejected. Recommended default: ignore extra columns while requiring all named fields.

## 8. Classification and output contract

Every row should have one action: `create`, `update`, `unchanged`, `skip`, or `conflict`, and one reason code. Validation errors result in `skip`; within-file role conflicts result in `conflict` for every affected row. Later duplicate rows are skipped according to the documented duplicate/stale precedence. Valid new rows are `create` with reason `ok`.

Keep the CLI JSON output exactly in the required shape:

```json
{"rows":[{"line":1,"action":"create","reason":"ok"}]}
```

Do not add summary keys or extra per-row fields in this mode. Send diagnostics to stderr so stdout remains valid JSON. The brief's allowed reason-code list and its rule for older data already in the database need an explicit decision; keep any richer UI/API explanation separate from the constrained CLI contract unless the requirement is clarified.

## 9. HTTP API and React UI

Suggested API surface:

- `POST /api/imports/preview` — upload and preview; return batch ID and summary.
- `GET /api/imports/{batchId}` — read batch state and summary.
- `GET /api/imports/{batchId}/rows` — paginated preview with action/reason filters.
- `POST /api/imports/{batchId}/apply` — apply the reviewed batch.
- `GET /api/imports/{batchId}/rejects.csv` — stream rejected rows.

Use consistent error responses for invalid files, validation errors, expired/stale batches, invalid transitions, and database failures. Limit upload size sensibly and clean up temporary files.

The UI should provide upload progress, preview counts, filters, a readable row-level reason, an explicit apply action, completion results, and a rejects download. Keep the visual design simple and prioritize making the consequences of apply clear.

## 10. CLI

Implement the required commands:

```text
php bin/sync import --file <csv> [--dry-run] [--format=json|text]
php bin/sync create-schema
```

CLI import must use the same parsing, validation, and classification core as HTTP. Dry-run must not modify enrolment data. Validate missing/unknown arguments and missing/unreadable files. Ensure text output is useful for humans and JSON output follows the exact contract above. Reviewers run dry-run against an empty database, but tests should also cover existing data and stale-source behavior.

## 11. Optional MCP server

Implement only after the core preview/apply flow is stable. Expose `preview_import` and `apply_import` as thin adapters. Preview should issue an unguessable token bound to the batch and uploaded file identity. Apply must require a valid token issued by preview for that same batch/file and reject missing, expired, or mismatched tokens. Never duplicate business rules in the MCP adapter.

## 12. Docker Compose and developer experience

Extend the supplied Compose file rather than replacing its PostgreSQL 16, PHP 8.4, and Node 22 baseline. Add PHP dependency installation and the API server command, set the web service to run the Vite development server, and expose only the ports needed for local development. Preserve configurable database credentials and health-based startup ordering. Make `docker compose up` sufficient to start the services needed for the application.

Add a clear development setup with database migration/schema creation, frontend install/run instructions, CLI examples, and test commands. Keep secrets out of committed files; provide an example environment file with safe local defaults if useful.

## 13. Test strategy

The challenge requires automated tests. Focus tests on observable behavior and use PostgreSQL integration tests for constraints and transactions.

### Unit tests

- Email/name/course normalization.
- Strict field, enum, email, and timestamp validation.
- Auckland daylight-saving edge cases.
- Validation precedence and row line numbering.
- Duplicate, stale duplicate, and role-conflict classification.
- Equality rules for `unchanged` versus `update`.

### Integration tests

- Schema creation and constraints.
- Preview does not mutate enrolment records.
- Apply creates, updates, and leaves unchanged rows correctly.
- Older source timestamps do not overwrite newer stored data.
- Reapplying the same file/batch does not change data twice.
- Concurrent apply attempts preserve integrity.
- Stale preview handling is enforced.
- API rejects export and CLI output contract.

### Scale check

Generate a 200,000-row fixture or stream-generated input. Verify peak PHP memory remains within 128 MB and record runtime as a diagnostic. Test memory behavior without keeping the whole fixture or result set in the test process.

## 14. Required documentation and repository history

- **README.md:** overview, prerequisites, configuration, setup, UI/CLI/API usage, schema creation, and how to run tests.
- **DECISIONS.md:** every ambiguity found in the brief and the chosen resolution, including source-of-truth deletion semantics, normalization, duplicate precedence, timestamps, stale previews, and stale database rows.
- **AI_USAGE.md:** where AI assistance was used and one concrete incorrect or revised AI suggestion, with how it was detected and corrected.
- **Git history:** use small commits with imperative subjects, each representing one logical change. Avoid delivering the work as a single final commit.

Do not document internal challenge conventions that the brief explicitly says must remain undocumented.

## 15. Implementation phases and exit criteria

### Phase 1 — Decisions and skeleton

- Resolve the ambiguity list and record decisions.
- Establish Composer/PHP structure, React/Vite structure, and Compose commands.
- Confirm all services start locally.

**Exit:** empty application boots; schema creation command is wired; frontend can reach a health endpoint.

### Phase 2 — Domain and streaming preview

- Implement CSV streaming, normalization, validation, and classification.
- Add batch/staging schema and persist preview rows.
- Add CLI preview/dry-run path.

**Exit:** sample file and focused edge-case tests produce documented results; dry-run leaves enrolment data unchanged.

### Phase 3 — Transactional apply

- Implement database diff, conditional upsert, locking, batch state transitions, and idempotent apply.
- Enforce preview freshness policy.

**Exit:** integration tests prove timestamp protection, idempotency, and concurrency behavior.

### Phase 4 — HTTP API and UI

- Add preview, status, pagination/filter, apply, and rejects endpoints.
- Implement upload and review UI.

**Exit:** a user can upload, inspect the diff, filter results, apply, see the result, and download rejects.

### Phase 5 — Scale, documentation, and submission readiness

- Run the 200,000-row memory check and address bottlenecks.
- Complete README, DECISIONS, AI_USAGE, and behavior tests.
- Review error handling, Compose startup, and commit history against deliverables.

**Exit:** documented clean setup works; required commands and tests pass; repository contains incremental history.

### Phase 6 — Optional MCP

- Add the stdio server and preview-issued apply token only if time permits after all required deliverables are complete.

**Exit:** token is bound to the previewed batch/file and cannot be omitted or reused for another file.

## 16. Main risks to manage

- **Ambiguous destructive sync semantics:** resolve whether absent records are deleted before implementing destructive behavior.
- **Large in-memory previews:** persist and page rows; do not accumulate results in PHP arrays.
- **Preview/apply races:** enforce batch freshness and transactional constraints.
- **Timezone edge cases:** explicitly test daylight-saving transitions in `Pacific/Auckland`.
- **CLI compatibility:** keep JSON stdout exact and diagnostics separate.
- **Duplicate precedence:** define deterministic grouping and reason precedence before coding.
- **Scope creep:** complete the required CLI, API, UI, tests, and documentation before starting the optional MCP server.
