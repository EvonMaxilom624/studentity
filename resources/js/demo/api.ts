import axios, { AxiosError } from 'axios';
export interface Profile { displayName: string; city: string; about: string }
export interface Answers { preference: string; goal: string; note: string }
export interface Draft { profile: Profile; questionnaire: Answers }
export interface Requirement { id: string; title: string; status: 'done' | 'pending' | 'unavailable'; detail: string }
export interface Workspace extends Draft { revision: number; savedAt: string | null; user: { id: string; systemId: string; email: string }; requirements: Requirement[] }
export interface Program { id: string; departmentId: string; label: string }
export interface Setup { verificationChannel: 'local-mailbox' | 'unavailable'; programs: Program[]; noticeVersion: string; noticeText: string; pendingChallenge: string | null }
export interface Mail { recipient: string; oneTimeCode: string }
const record = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);
const profile = (v: unknown): v is Profile => record(v) && typeof v.displayName === 'string' && typeof v.city === 'string' && typeof v.about === 'string';
const answers = (v: unknown): v is Answers => record(v) && typeof v.preference === 'string' && typeof v.goal === 'string' && typeof v.note === 'string';
const requirement = (v: unknown): v is Requirement => record(v) && typeof v.id === 'string' && typeof v.title === 'string' && typeof v.detail === 'string' && (v.status === 'done' || v.status === 'pending' || v.status === 'unavailable');
const program = (v: unknown): v is Program => record(v) && typeof v.id === 'string' && typeof v.departmentId === 'string' && typeof v.label === 'string';
function isSetup(v: unknown): v is Setup { return record(v) && (v.verificationChannel === 'local-mailbox' || v.verificationChannel === 'unavailable') && Array.isArray(v.programs) && v.programs.length > 0 && v.programs.every(program) && typeof v.noticeVersion === 'string' && typeof v.noticeText === 'string' && (v.pendingChallenge === null || typeof v.pendingChallenge === 'string'); }
function isWorkspace(v: unknown): v is Workspace { return record(v) && Number.isInteger(v.revision) && (v.savedAt === null || typeof v.savedAt === 'string') && profile(v.profile) && answers(v.questionnaire) && record(v.user) && typeof v.user.id === 'string' && typeof v.user.systemId === 'string' && typeof v.user.email === 'string' && Array.isArray(v.requirements) && v.requirements.every(requirement); }
export class DemoError extends Error { constructor(public readonly status: number, message: string) { super(message); } }
const http = axios.create({ withCredentials: true, headers: { Accept: 'application/json' } });
export async function request(method: 'get' | 'post' | 'put' | 'delete', url: string, data?: unknown): Promise<unknown> {
    try { return (await http.request<unknown>({ method, url, data })).data; }
    catch (error) {
        if (!(error instanceof AxiosError)) throw error;
        const status = error.response?.status ?? 0;
        const messages: Record<number, string> = {
            0: 'The application server is not reachable. Check that the launch command is still running.',
            401: 'Check your email and password, or sign in again.', 403: 'This session cannot edit the draft. Sign in with a demo student account.',
            404: 'The demo is not running, or the verification message expired.',
            409: 'This session, code or saved revision changed. Reload saved data or start a fresh sign-in.',
            419: 'Your security session expired. Refresh this page before trying again.',
            422: 'Check the fields. Use a fictional @example.invalid email and a password of at least 10 characters.',
            429: 'Too many attempts. Wait one minute and try again.',
            503: 'The store is unavailable or the result could not be confirmed. Reload saved data before retrying a save.',
        };
        throw new DemoError(status, messages[status] ?? 'The request failed. Your unsaved answers remain on this page.');
    }
}
export async function setup(): Promise<Setup> { const v = await request('get', '/api/v1/demo/bootstrap'); if (!isSetup(v)) throw new Error('Unexpected workspace setup response.'); return v; }
export async function workspace(): Promise<Workspace> { const v = await request('get', '/api/v1/demo/workspace'); if (!isWorkspace(v)) throw new Error('The saved draft could not be read.'); return v; }
export async function save(draft: Draft, revision: number): Promise<Workspace> { const v = await request('put', '/api/v1/demo/draft', { ...draft, revision }); if (!isWorkspace(v)) throw new Error('The save could not be confirmed. Reload the saved draft.'); return v; }
export async function mail(): Promise<Mail> { const v = await request('get', '/api/v1/demo/verification-code'); if (!record(v) || typeof v.oneTimeCode !== 'string' || typeof v.recipient !== 'string') throw new Error('No demo message is available.'); return { recipient: v.recipient, oneTimeCode: v.oneTimeCode }; }
