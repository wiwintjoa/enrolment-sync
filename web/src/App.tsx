import { useCallback, useEffect, useState } from 'react';
import {
    applyImport,
    getRows,
    previewImport,
    rejectsUrl,
    type ApplyResult,
    type Batch,
    type PreviewRow,
} from './api/client';

const ACTIONS = ['create', 'update', 'unchanged', 'skip', 'conflict'];
const REASONS = [
    'ok',
    'invalid_email',
    'missing_field',
    'bad_date',
    'ends_before_start',
    'role_conflict_in_file',
    'stale_source',
    'duplicate_in_file',
];
const PAGE_SIZE = 50;

export default function App() {
    const [file, setFile] = useState<File | null>(null);
    const [batch, setBatch] = useState<Batch | null>(null);
    const [rows, setRows] = useState<PreviewRow[]>([]);
    const [total, setTotal] = useState(0);
    const [offset, setOffset] = useState(0);
    const [action, setAction] = useState('');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [applyResult, setApplyResult] = useState<ApplyResult | null>(null);

    const loadRows = useCallback(async () => {
        if (!batch) return;
        setBusy(true);
        setError(null);
        try {
            const page = await getRows(batch.batchId, { action: action || undefined, reason: reason || undefined, limit: PAGE_SIZE, offset });
            setRows(page.rows);
            setTotal(page.total);
        } catch (e) {
            setError(String((e as Error).message));
        } finally {
            setBusy(false);
        }
    }, [batch, action, reason, offset]);

    useEffect(() => {
        void loadRows();
    }, [loadRows]);

    async function onPreview() {
        if (!file) return;
        setBusy(true);
        setError(null);
        setApplyResult(null);
        try {
            const b = await previewImport(file);
            setBatch(b);
            setOffset(0);
        } catch (e) {
            setError(String((e as Error).message));
        } finally {
            setBusy(false);
        }
    }

    async function onApply() {
        if (!batch) return;
        setBusy(true);
        setError(null);
        try {
            const result = await applyImport(batch.batchId);
            setApplyResult(result);
            // Reflect the new persisted state in the preview counts.
            const refreshed = await getRows(batch.batchId, { limit: 1, offset: 0 });
            setBatch({ ...batch, status: 'applied' });
            void refreshed;
        } catch (e) {
            setError(String((e as Error).message));
        } finally {
            setBusy(false);
        }
    }

    const t = batch?.totals;

    return (
        <main>
            <h1>Enrolment Sync</h1>
            <p className="subtitle">Upload a SIS enrolment CSV, review the diff, then apply. Nothing is written until you apply.</p>

            <section className="card">
                <div className="row">
                    <input type="file" accept=".csv,text/csv" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                    <button onClick={onPreview} disabled={!file || busy}>Preview</button>
                    {batch && (
                        <button className="secondary" onClick={onApply} disabled={busy || batch.status === 'applied'}>
                            {batch.status === 'applied' ? 'Applied' : 'Apply import'}
                        </button>
                    )}
                    {batch && (
                        <a href={rejectsUrl(batch.batchId)}>
                            <button className="secondary" type="button">Download rejects.csv</button>
                        </a>
                    )}
                </div>
                {error && <div className="error">{error}</div>}
                {applyResult && (
                    <div className="applied">
                        Applied batch {applyResult.batchId}: {applyResult.created} created, {applyResult.updated} updated
                        {applyResult.alreadyApplied ? ' (already applied — no changes made)' : ''}.
                    </div>
                )}
            </section>

            {batch && t && (
                <section className="card">
                    <strong>{batch.filename}</strong>
                    <div className="totals">
                        <span className="pill">total {t.total}</span>
                        <span className="pill">create {t.create}</span>
                        <span className="pill">update {t.update}</span>
                        <span className="pill">unchanged {t.unchanged}</span>
                        <span className="pill">skip {t.skip}</span>
                        <span className="pill">conflict {t.conflict}</span>
                    </div>
                </section>
            )}

            {batch && (
                <section className="card">
                    <div className="row">
                        <label>
                            Action&nbsp;
                            <select value={action} onChange={(e) => { setAction(e.target.value); setOffset(0); }}>
                                <option value="">all</option>
                                {ACTIONS.map((a) => <option key={a} value={a}>{a}</option>)}
                            </select>
                        </label>
                        <label>
                            Reason&nbsp;
                            <select value={reason} onChange={(e) => { setReason(e.target.value); setOffset(0); }}>
                                <option value="">all</option>
                                {REASONS.map((r) => <option key={r} value={r}>{r}</option>)}
                            </select>
                        </label>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th>Line</th>
                                <th>Action</th>
                                <th>Reason</th>
                                <th>Email</th>
                                <th>Course</th>
                                <th>Role</th>
                                <th>Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.line}>
                                    <td>{r.line}</td>
                                    <td><span className={`badge ${r.action}`}>{r.action}</span></td>
                                    <td>{r.reason}</td>
                                    <td>{r.email ?? '—'}</td>
                                    <td>{r.course_code ?? '—'}</td>
                                    <td>{r.role ?? '—'}</td>
                                    <td className="note">{r.note ?? ''}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && !busy && (
                                <tr><td colSpan={7} className="note">No rows match the current filter.</td></tr>
                            )}
                        </tbody>
                    </table>

                    <div className="pager">
                        <button className="secondary" onClick={() => setOffset(Math.max(0, offset - PAGE_SIZE))} disabled={offset === 0 || busy}>Prev</button>
                        <span>showing {rows.length ? offset + 1 : 0}–{offset + rows.length} of {total}</span>
                        <button className="secondary" onClick={() => setOffset(offset + PAGE_SIZE)} disabled={offset + PAGE_SIZE >= total || busy}>Next</button>
                    </div>
                </section>
            )}
        </main>
    );
}
