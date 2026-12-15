# AI Usage

## Where AI assistance was used

This implementation was produced with AI assistance (QwenWork) for the plan-driven build:
scaffolding the modular-monolith structure, writing the streaming CSV reader, the
PostgreSQL staging + set-based classification SQL, the transactional apply, the HTTP/CLI/MCP
adapters, the React UI, and the test suites. The domain rules (identity, validation order,
duplicate/role-conflict precedence, freshness, normalisation) were decided up front and
recorded in `DECISIONS.md`; the code implements those decisions.

Human review focused on: the correctness of the classification SQL against the brief's
reason codes, the freshness/idempotency guarantees, and the scale behaviour.

## One place AI output was wrong and how it was caught

**The apply step was originally written as a per-row loop.** The first version of
`ApplyImport` paged through applyable rows and issued one `recordHistory()` + one
`upsert()` round-trip per row in a single transaction. It was correct and passed every
integration test, so unit/integration coverage alone did not reveal the problem.

**How it was noticed:** the 200,000-row scale check. Preview finished in ~24 s at ~6 MiB peak,
but the apply ran for **8+ minutes without completing** and had to be killed. Per-row
round-trips (and a `prepare()` on every call) over the connection do not scale to 200k.

**The correction:** apply was rewritten as a single **set-based** conditional statement —
archive history for updates via `INSERT ... SELECT`, then
`INSERT ... SELECT ... ON CONFLICT (email, course_code) DO UPDATE ... WHERE
enrolments.source_updated_at <= EXCLUDED.source_updated_at RETURNING (xmax = 0)` to write
everything in one pass and count created vs updated. Prepared statements are reused. The same
200k apply now finishes in ~27 s at the same ~6 MiB peak, and all 14 integration tests (plus
the new concurrency test) still pass. The freshness guard and advisory lock are unchanged, so
the correctness properties are preserved — only the execution shape changed.

## Smaller issues caught during verification

- **Single-quoted PHP strings containing SQL string literals** (`'skip'`, `'update'`) broke
  parsing; moved those SQL blocks to nowdocs. Caught by `php -l`.
- **Reusing a named placeholder (`:b`) twice** in one statement is not supported by
  `pdo_pgsql` with native prepares ("Invalid parameter number"); switched the classification
  queries to positional parameters. Caught by running the CLI against a real database.
- **A placeholder-count mismatch** in the batched `INSERT` (16 bound values vs 15 placeholders)
  surfaced immediately on the first staging insert. Caught by running the CLI.
