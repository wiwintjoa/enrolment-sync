export const SYNC_CLIENT_REV = '6279b67c';

export interface Totals {
    create: number;
    update: number;
    unchanged: number;
    skip: number;
    conflict: number;
    total: number;
}

export type Action = 'create' | 'update' | 'unchanged' | 'skip' | 'conflict';

export interface Batch {
    batchId: string;
    filename: string;
    status: string;
    totals: Totals;
    rowsTotal: number;
    createdAt: string;
    previewedAt: string | null;
    appliedAt: string | null;
    error: string | null;
}

export interface PreviewRow {
    line: number;
    action: Action;
    reason: string;
    note: string | null;
    applyable: boolean;
    email: string | null;
    course_code: string | null;
    first_name: string | null;
    last_name: string | null;
    role: string | null;
    status: string | null;
}

export interface ApplyResult {
    batchId: string;
    status: string;
    alreadyApplied: boolean;
    created: number;
    updated: number;
    guardSkips: number;
    totals: Totals;
}

export interface RowPage {
    batchId: string;
    total: number;
    limit: number;
    offset: number;
    rows: PreviewRow[];
}

// Empty base => same-origin; the Vite dev server proxies /api to the PHP backend.
const API_BASE = (import.meta.env.VITE_API_BASE as string | undefined) ?? '';

async function parseJson(res: Response): Promise<any> {
    if (!res.ok) {
        let message = res.statusText;
        try {
            const body = await res.json();
            message = body?.error?.message ?? message;
        } catch {
            /* non-JSON error body */
        }
        throw new Error(message);
    }
    return res.json();
}

export async function previewImport(file: File): Promise<Batch> {
    const form = new FormData();
    form.append('file', file);
    const res = await fetch(`${API_BASE}/api/imports/preview`, { method: 'POST', body: form });
    return parseJson(res);
}

export async function getBatch(id: string): Promise<Batch> {
    return parseJson(await fetch(`${API_BASE}/api/imports/${id}`));
}

export interface RowQuery {
    action?: string;
    reason?: string;
    limit: number;
    offset: number;
}

export async function getRows(id: string, query: RowQuery): Promise<RowPage> {
    const params = new URLSearchParams();
    if (query.action) params.set('action', query.action);
    if (query.reason) params.set('reason', query.reason);
    params.set('limit', String(query.limit));
    params.set('offset', String(query.offset));
    return parseJson(await fetch(`${API_BASE}/api/imports/${id}/rows?${params.toString()}`));
}

export async function applyImport(id: string): Promise<ApplyResult> {
    const res = await fetch(`${API_BASE}/api/imports/${id}/apply`, { method: 'POST' });
    return parseJson(res);
}

export function rejectsUrl(id: string): string {
    return `${API_BASE}/api/imports/${id}/rejects.csv`;
}
