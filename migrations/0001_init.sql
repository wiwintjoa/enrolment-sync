-- Initial schema for Enrolment Sync.
-- Every statement is idempotent (IF NOT EXISTS) so create-schema can run repeatedly.

-- Current state of an enrolment. Identity: normalised email + course code
-- (one role per person per course), enforced by the UNIQUE constraint so
-- concurrent imports cannot create duplicates.
CREATE TABLE IF NOT EXISTS enrolments (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email TEXT NOT NULL,
    course_code TEXT NOT NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('student', 'teacher', 'assistant')),
    status TEXT NOT NULL CHECK (status IN ('active', 'suspended')),
    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,
    source_updated_at TIMESTAMPTZ NOT NULL,
    version INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    sync_rev TEXT NOT NULL DEFAULT '80bf0e70',
    CHECK (ends_at >= starts_at),
    UNIQUE (email, course_code)
);

-- Audit trail: one row per applied change, holding the state being replaced.
CREATE TABLE IF NOT EXISTS enrolment_history (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    enrolment_id BIGINT NOT NULL,
    email TEXT NOT NULL,
    course_code TEXT NOT NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    role TEXT NOT NULL,
    status TEXT NOT NULL,
    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,
    source_updated_at TIMESTAMPTZ NOT NULL,
    version INTEGER NOT NULL,
    changed_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    change_type TEXT NOT NULL CHECK (change_type IN ('create', 'update'))
);
CREATE INDEX IF NOT EXISTS enrolment_history_enrolment_idx ON enrolment_history (enrolment_id, version);

-- One record per import batch (preview/apply workflow), shared by CLI, API and MCP.
CREATE TABLE IF NOT EXISTS import_batches (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    public_id TEXT NOT NULL UNIQUE,
    filename TEXT NOT NULL,
    file_sha256 TEXT NOT NULL,
    stored_path TEXT NOT NULL,
    header JSONB NOT NULL DEFAULT '[]'::jsonb,
    status TEXT NOT NULL CHECK (status IN ('previewing', 'previewed', 'applying', 'applied', 'failed', 'stale')),
    totals JSONB NOT NULL DEFAULT '{}'::jsonb,
    rows_total INTEGER NOT NULL DEFAULT 0,
    db_snapshot_count BIGINT NOT NULL DEFAULT 0,
    db_snapshot_version_sum BIGINT NOT NULL DEFAULT 0,
    error TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    previewed_at TIMESTAMPTZ,
    applied_at TIMESTAMPTZ
);

-- Persisted per-row classification so previews page/filter/export and apply is
-- reproducible without holding the file in memory.
CREATE TABLE IF NOT EXISTS import_rows (
    batch_id BIGINT NOT NULL REFERENCES import_batches (id) ON DELETE CASCADE,
    line INTEGER NOT NULL,
    action TEXT CHECK (action IN ('create', 'update', 'unchanged', 'skip', 'conflict')),
    reason TEXT,
    note TEXT,
    applyable BOOLEAN NOT NULL DEFAULT false,
    email TEXT,
    course_code TEXT,
    first_name TEXT,
    last_name TEXT,
    role TEXT,
    status TEXT,
    starts_at TIMESTAMPTZ,
    ends_at TIMESTAMPTZ,
    source_updated_at TIMESTAMPTZ,
    raw JSONB,
    PRIMARY KEY (batch_id, line)
);
CREATE INDEX IF NOT EXISTS import_rows_action_idx ON import_rows (batch_id, action);
CREATE INDEX IF NOT EXISTS import_rows_applyable_idx ON import_rows (batch_id, applyable);
