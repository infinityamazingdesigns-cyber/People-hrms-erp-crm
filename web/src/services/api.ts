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
  myday: MyDay;
  auto: 'cockpit' | 'myday';
};
export type MyDay = {
  punch: { in: string | null; out: string | null; count: number; next: string } | null;
  tasks: { id: number; title: string; why: string; due: string }[];
  requests: { id: string; kind: string; what: string; line: string; state: string; step: number; steps: string[]; link: string }[];
  open: number;
  notices: number;
  posts: { id: number; title: string; at: string }[];
  links: { label: string; link: string }[];
};
export const getCockpit = (p?: string) => apiGet<Cockpit>('cockpit.php', { p });

/* ---------- Employee record ---------- */
export type EmpFields = {
  id?: number;
  code: string;
  name: string;
  department: string;
  designation: string;
  grade: string;
  category: string;
  branch_id: number | null;
  manager_code: string;
  doj: string;
  confirm_date: string;
  work_email: string;
  work_phone: string;
  gender?: string;
  dob?: string;
  resign_date: string;
  last_day: string;
  exit_type: string;
  exit_reason: string;
};
export type EmpRecord = {
  record?: EmpFields;
  status?: EmpStatus;
  statusLabel?: string;
  active?: boolean;
  offReason?: string;
  team?: { id: number; code: string; name: string; designation: string }[];
  history?: { at: string; by: string; field: string; kind: string; from: string; to: string; note: string }[];
  options: {
    branches: { id: number; name: string }[];
    managers: { code: string; name: string }[];
    departments: string[];
    designations: string[];
    genders: string[];
    exitTypes: string[];
  };
  canEdit: boolean;
  editable: boolean;
  seePersonal: boolean;
};
export const getEmployee = (id: number | 'new') => apiGet<EmpRecord>('employee.php', id === 'new' ? { new: 1 } : { id });
export const saveEmployee = (csrf: string, fields: Partial<EmpFields>, id?: number) =>
  apiPost<{ ok: boolean; id: number }>('employee.php', { a: 'save', id, fields }, csrf);
export const recodeEmployee = (csrf: string, id: number, new_code: string, reason: string) =>
  apiPost<{ ok: boolean }>('employee.php', { a: 'recode', id, new_code, reason }, csrf);
export const switchEmployee = (csrf: string, id: number, on: boolean, reason: string) =>
  apiPost<{ ok: boolean }>('employee.php', { a: 'switch', id, on, reason }, csrf);
