# Decisions

Every ambiguity found in the brief and how it was resolved. (Internal implementation
conventions that the brief says must remain undocumented are intentionally not listed
here.)

## 1. "File is the source of truth" vs "never overwrite newer stored data"

The brief says both: after an import the database should match the file, **and** a row
with an older `source_updated_at` than what is stored must not overwrite it. These can
conflict when a re-export is stale.

**Resolution.** The freshness rule is the explicit exception to source-of-truth. A row
whose `source_updated_at` is strictly older than the stored value is `skip/stale_source`;
everything else converges the database toward the file. **Equality is not stale** — if it
were, re-importing the same file could never reach `unchanged` and idempotency would
break.

## 2. Deletions are not expressible

"Database must match the file" implies enrolments absent from the file should be removed,
but the action enum (`create/update/unchanged/skip/conflict`) has no delete, and no reason
code covers it.

**Resolution.** Imports are upsert-only; rows absent from a file are left untouched.
Implementing a destructive "sync" that deletes would require inventing an action the graded
contract forbids. Flagged here as a brief inconsistency rather than silently deleting data.

## 3. What identifies an enrolment

**Decision:** `(normalised email, course_code)` — one role per person per course.
Justification: `role_conflict_in_file` is defined on email + course with *different* roles,
which only makes sense if that pair is the identity. Therefore email + course + role is the
*duplicate* key, not the identity key. A `UNIQUE (email, course_code)` constraint enforces it
at the database level.

## 4. In-file duplicate precedence ("first occurrence wins")

The brief: for a later row with the same email + course + role, "the first occurrence wins
and the later row is skipped"; the later row additionally gets `stale_source` when it is
older than the earlier one, otherwise `duplicate_in_file`.

**Resolution — literal reading.** The first occurrence (lowest line) is the survivor and its
payload is what gets stored; later duplicates are skipped. This is the plain wording of the
brief. (A tempting alternative — storing the newest payload within a duplicate group — was
rejected because it contradicts "first occurrence wins" and would make the graded JSON and
the written data disagree about which row is authoritative.)

## 5. Precedence between duplicate/stale and role-conflict checks

A row can be both a duplicate and part of a role conflict. The brief does not state the
mutual order.

**Resolution.** Dedup/stale first (they compare identical enrolments), then role conflict
among the surviving first-occurrences. Consequence: later exact duplicates keep
`duplicate_in_file`/`stale_source`, and every first occurrence of a conflicting role pair
becomes `conflict/role_conflict_in_file`. This reproduces the sample, where the two
`user15` rows (assistant + teacher on ENG120) are both conflicts.

## 6. Invalid enum values have no reason code

A `role` or `status` outside the allowed sets fails validation, but the closed reason list
has no `invalid_value`.

**Resolution.** Mapped to `missing_field`, read as "the field does not contain a valid
required value." A dedicated code would be cleaner; the contract forbids it.

## 7. Empty first/last name

The sample has a row with an empty `last_name`. The brief demands name normalisation but
never says names are mandatory.

**Resolution.** All nine non-`notes` columns are required → `missing_field`. An enrolment
without a name cannot be shown or fixed downstream, and "reject invalid records and report
each problem" points the same way.

## 8. Normalisation rules

- **Email:** trim + lowercase. The sample proves case-insensitivity is expected
  (`USER15@EXAMPLE.COM` must collide with `user15@example.com`). Validation uses
  `filter_var` plus an explicit single-`@` check.
- **Display names:** trim + collapse internal whitespace, **preserve case**. Forced Title
  Case would corrupt `van der Berg`, `McDonald`, and macron-bearing Māori names.
- **Course codes:** trim + collapse + uppercase, so `cs101` and `CS101` are one course.

## 9. Timezones

Timestamps are naive local times in `Pacific/Auckland` (NZST +12 winter, NZDT +13 summer),
configurable via `SYNC_TIMEZONE`.

**Resolution.** Parse as the configured zone, store UTC (`TIMESTAMPTZ`, session pinned to
UTC). An explicit offset or `Z` in an export is respected instead. DST gaps/overlaps are
resolved deterministically by PHP's timezone database and unit-tested (the 2026-09-27
spring-forward gap resolves to 03:30 NZDT).

## 10. `unchanged` ignores `source_updated_at`

Two exports with identical data but different `source_updated_at` must not flap the
database.

**Resolution.** The "unchanged" fingerprint covers the stored fields only (names, role,
status, dates) — not `source_updated_at`. Re-importing the same file yields `unchanged` on
every row. If `source_updated_at` is equal but fields differ, the file wins (`update`) —
equal timestamps are not "older", so the freshness rule does not apply.

## 11. Line numbering and malformed rows

`line` is the 1-based data row (header excluded).

**Resolution.** Completely blank lines are skipped and not counted; malformed-but-present
rows do count. Short rows → empty required fields → `missing_field`. A header missing
required columns aborts the whole import with a clear error (better than silently skipping
200k rows).

## 12. Unknown/extra columns

The sample includes an extra `notes` column.

**Resolution.** Extra columns are **ignored** for identity/validation but **preserved** in
the rejects export. All nine named fields are still required.

## 13. Encoding hygiene

Real exports arrive with UTF-8 BOMs, CRLF, and occasional Windows-1252 bytes.

**Resolution.** BOM stripped from the header, CRLF handled by `fgetcsv`, any value that is
not valid UTF-8 is transcoded from Windows-1252. `rejects.csv` carries a UTF-8 BOM so
spreadsheet apps read Māori names correctly.

## 14. Preview is a persistent batch, not an ephemeral browser diff

**Resolution.** Every preview creates a batch row and stages every row's classification in
PostgreSQL (`import_rows`). The UI/API page and filter over these persisted rows rather than
recomputing in the browser, and apply consumes them. This is what makes previews
paginatable, rejects exportable, and apply auditable — and keeps PHP memory flat at 200k
rows (measured ~6 MiB peak).

## 15. Stale-preview policy: reject and require re-preview

Data could change between preview and apply.

**Resolution.** Two complementary guards, **choose-reject** (not silent recompute):
1. A TTL (`SYNC_PREVIEW_TTL_SECONDS`, default 900s). An expired preview is rejected.
2. A snapshot `(count, SUM(version))` of the enrolment table captured at preview and
   re-checked under the lock at apply. Any change (insert or update moves one of them)
   rejects the preview as `stale_preview` (HTTP 409) and the batch is marked `stale`,
   forcing a fresh preview. Recomputing the diff in-place was rejected because the caller
   should consciously see the new diff before writing.

## 16. Concurrency model

**Resolution.** Apply runs in a single transaction holding `pg_advisory_xact_lock` —
concurrent applies serialise, and the lock cannot leak (released at COMMIT/ROLLBACK even on
crash). The write is a set-based conditional `INSERT ... ON CONFLICT ... WHERE
enrolments.source_updated_at <= EXCLUDED.source_updated_at`, so even a mis-sequenced write
can never overwrite fresher data. Preview/dry-run is read-only with respect to enrolments
and lock-free by design.

## 17. Idempotent apply

**Resolution.** A batch in `applied` state is terminal: a second apply returns the prior
result and writes nothing (`alreadyApplied: true`). Combined with the unchanged fingerprint,
re-importing the same file twice changes data exactly once.

## 18. Framework choice: none

**Resolution.** Small hand-rolled CLI and HTTP layers (no Symfony/Laravel/Express) to keep
the dependency surface tiny (PHPUnit only), the code fully explainable, and cold start fast.
Clean modular-monolith layering (Domain → Application → Infrastructure → adapters) with
interfaces at the boundaries so the core is independently testable.
