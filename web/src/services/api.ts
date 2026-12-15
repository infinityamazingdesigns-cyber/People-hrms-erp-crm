// JSON calls to the PHP site's api/v1/ (lib/api.php). Same session as the classic pages.
import { site } from './site';

export class ApiError extends Error {
  status: number;
  constructor(message: string, status: number) {
    super(message);
    this.status = status;
  }
}

function query(params: Record<string, unknown>): string {
  const q = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== '') q.set(k, String(v));
  const s = q.toString();
  return s ? `?${s}` : '';
}

async function handle<T>(r: Response): Promise<T> {
  if (r.status === 401) {
    window.location.href = site('login.php');
    throw new ApiError('Signed out', 401);
  }
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new ApiError((data as { error?: string; message?: string }).error || (data as { message?: string }).message || 'Something went wrong', r.status);
  return data as T;
}

export async function apiGet<T>(path: string, params: Record<string, unknown> = {}): Promise<T> {
  const r = await fetch(site(`api/v1/${path}`) + query(params), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
  return handle<T>(r);
}

export async function apiPost<T>(path: string, body: unknown, csrf: string): Promise<T> {
  const r = await fetch(site(`api/v1/${path}`), {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF': csrf },
    body: JSON.stringify(body),
  });
  return handle<T>(r);
}

/* ---------- Employee master ---------- */
export type EmpStatus = 'active' | 'notice' | 'left' | 'off';
export type EmpRow = {
  id: number;
  code: string;
  name: string;
  designation: string;
  department: string;
  branch: string;
  doj: string;
  status: EmpStatus;
  status_label: string;
};
export type EmpList = {
  rows: EmpRow[];
  counts: Partial<Record<EmpStatus, number>>;
  branches: { id: number; name: string }[];
  departments: string[];
  canEdit: boolean;
};
export type EmpFilter = { q?: string; b?: number; d?: string; s?: 'roll' | 'notice' | 'left' | 'all' | 'off' };

export const listEmployees = (f: EmpFilter) => apiGet<EmpList>('employees.php', f);

/* ---------- Cockpit (Home) ---------- */
export type Level = 'high' | 'medium' | 'low';
export type Cockpit = {
  index: number | null;
  scores: { key: string; label: string; score: number; how: string }[];
  alerts: { label: string; count: number; link: string; level: Level }[];
  totals: Record<Level, number>;
  brief: string[];
  cards: { key: string; area: string; title: string; value: string; sub: string; tone: 'ok' | 'warn' | 'bad'; bars: [string, number][]; link: string }[];
  period: { key: string; label: string; from: string; to: string } | null;
  parts: { health: boolean; cards: boolean };
};
export const getCockpit = (p?: string) => apiGet<Cockpit>('cockpit.php', { p });
