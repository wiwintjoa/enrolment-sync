# Solution Summary

A short overview of the design decisions and how AI tools were used. The full,
item-by-item rationale lives in [`DECISIONS.md`](DECISIONS.md); this is the digest.

## What this is

A modular-monolith Enrolment Sync: a shared PHP 8.4 import core exposed through a **CLI**,
an **HTTP API**, a **React/TS UI**, and an optional **MCP** server, all backed by
PostgreSQL 16. Flow: `upload → stream-parse → validate → staged diff preview → explicit
apply → result / rejects`.

## Key decisions

- **Identity is `(normalised email, course_code)`** (one role per person per course),
  enforced by a `UNIQUE` constraint so concurrent imports cannot duplicate.
- **Freshness beats "source of truth".** A row older than the stored `source_updated_at`
  is `skip/stale_source`; equality is *not* stale, so re-importing reaches `unchanged` and
  apply stays idempotent.
- **No deletions.** The action enum can't express delete, so imports are upsert-only — a
  brief inconsistency, documented rather than silently destructive.
- **In-file rules:** first occurrence of a duplicate wins; role conflicts (same person +
  course, different roles) mark every survivor `conflict`.
- **Closed reason codes.** Invalid role/status has no dedicated code, so it maps to
  `missing_field`.
- **Normalisation:** email lower-cased, names case-preserved, course codes upper-cased;
  naive `Pacific/Auckland` timestamps stored as UTC instants.
- **Preview is a persisted, staged batch** (rows in PostgreSQL, classified with set-based
  SQL) — pageable/filterable, rejects-exportable, and PHP memory stays flat at 200k rows.
- **Stale previews are rejected** (TTL + a `(count, SUM(version))` snapshot re-check under
  an advisory lock) rather than silently recomputed.
- **No framework** — hand-rolled CLI/HTTP layers; PSR-4 + PHPUnit only.

## How AI tools were used

AI (QwenWork) drafted the structure, the streaming CSV reader, the PostgreSQL
staging/classification SQL, the transactional apply, the CLI/HTTP/MCP adapters, the React
UI, and the tests. The domain rules (identity, validation order, duplicate/conflict
precedence, freshness, normalisation) were decided up front and recorded in
`DECISIONS.md`; the code implements those decisions. Human review focused on the
classification SQL, the freshness/idempotency guarantees, and scale behaviour.

**One place AI output was wrong, and how it was caught.** The first `ApplyImport` was a
per-row loop issuing one upsert (and one `prepare()`) per staged row. It was *correct* and
passed every integration test, so the tests alone did not reveal the problem. The
**200,000-row scale check** did: preview finished in ~24 s at ~6 MiB, but the apply ran for
**8+ minutes and had to be killed** — per-row round-trips don't scale.

**Correction:** apply was rewritten as a single **set-based** statement — archive history
for updates via `INSERT ... SELECT`, then
`INSERT ... SELECT ... ON CONFLICT (email, course_code) DO UPDATE ... WHERE
enrolments.source_updated_at <= EXCLUDED.source_updated_at RETURNING (xmax = 0)` — with
prepared statements reused. The same 200k apply now runs in ~27 s at ~6 MiB, and all
integration tests (including the new concurrency test) still pass. The advisory lock and
freshness guard are unchanged, so correctness is preserved — only the execution shape
changed.

Smaller issues caught during verification: single-quoted PHP strings containing SQL string
literals (`'skip'`, `'update'`) broke parsing (moved to nowdocs, caught by `php -l`);
reusing a named placeholder twice is unsupported by `pdo_pgsql` native prepares (switched
to positional params, caught by running the CLI); and a placeholder-count mismatch in the
batched insert surfaced on the first staging run.
