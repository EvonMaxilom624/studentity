import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './development/workspace.css';

type Account = { id: string; email: string; role: 'developer' | 'reviewer' };
type Status = { database: { connected: boolean; studentRecords: number }; institutionalWorkflows: string };
class ApiError extends Error { constructor(public status: number, message: string) { super(message); } }
async function api<T>(path: string, method = 'GET', data?: Record<string, string>): Promise<T> {
  const csrf = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11);
  const response = await fetch(path, { method, credentials: 'same-origin', headers: {
    Accept: 'application/json', ...(data ? { 'Content-Type': 'application/json' } : {}),
    ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}),
  }, body: data ? JSON.stringify(data) : undefined });
  if (!response.ok) {
    const message = response.status === 401 ? 'Sign in with an authorized development account.'
      : response.status === 419 ? 'Your session expired. Refresh and try again.'
      : response.status === 429 ? 'Too many attempts. Wait one minute before trying again.'
      : response.status === 503 ? 'The development database is not ready. Please contact the project owner.'
      : 'The request could not be completed. Please try again.';
    throw new ApiError(response.status, message);
  }
  return response.status === 204 ? undefined as T : response.json() as Promise<T>;
}
function Workspace() {
  const [account, setAccount] = useState<Account | null>(null);
  const [status, setStatus] = useState<Status | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  async function refresh() {
    const result = await api<{ user: Account }>('/api/v1/development/me');
    setAccount(result.user);
    setStatus(await api<Status>('/api/v1/development/status'));
  }
  useEffect(() => { void refresh().catch(e => {
    if (!(e instanceof ApiError && e.status === 401)) setError(e.message);
  }).finally(() => setLoading(false)); }, []);
  async function signIn(event: React.FormEvent) {
    event.preventDefault(); setBusy(true); setError('');
    try {
      await api<void>('/sanctum/csrf-cookie');
      await api<{ user: Account }>('/api/v1/development/login', 'POST', { email, password });
      setPassword(''); await refresh();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to sign in.'); }
    finally { setBusy(false); }
  }
  async function signOut() {
    setBusy(true); setError('');
    try { await api('/api/v1/development/session', 'DELETE'); setAccount(null); setStatus(null); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to sign out.'); }
    finally { setBusy(false); }
  }
  return <div className="workspace"><header><a className="brand" href="/">S<span>Studentity</span></a>
    <span className="environment">Restricted development</span></header>
    <main>{loading ? <p role="status">Opening workspace…</p> : account ? <>
      <div className="page-heading"><div><p className="eyebrow">PROJECT WORKSPACE</p><h1>Welcome to Studentity</h1>
      <p className="muted">Signed in as {account.email} · {account.role}</p></div>
      <button className="secondary" disabled={busy} onClick={() => void signOut()}>Sign out everywhere</button></div>
      {error && <p role="alert" className="error">{error}</p>}
      <section className="card"><span className="pill">{status?.database.connected ? 'Connected' : 'Checking connection'}</span>
        <h2>Your development workspace is ready</h2><p>This environment is restricted to authorized developers and reviewers.</p>
        <div className="facts"><div><strong>{status?.database.studentRecords ?? '—'}</strong><span>Student records</span></div>
        <div><strong>Private</strong><span>Account access</span></div><div><strong>In progress</strong><span>Identity and profiling integration</span></div></div>
        <p className="muted">The database starts empty. Student onboarding, profiling, documents and certificates will appear as their secure workflows are connected.</p>
        <button disabled={busy} onClick={() => { setBusy(true); setError(''); void refresh().catch(e => {
          if (e instanceof ApiError && e.status === 401) { setAccount(null); setStatus(null); }
          setError(e.message);
        }).finally(() => setBusy(false)); }}>Refresh connection</button>
      </section></> : <div className="login-grid"><section className="intro"><p className="eyebrow">STUDENT PROFILING & DOCUMENT MANAGEMENT</p>
        <h1>A connected foundation for student services.</h1><p>One place for identity, student profiles, requirements and university records.</p>
        <p className="muted">Development access is currently limited to approved project accounts.</p></section>
        <section className="card"><h2>Sign in to the workspace</h2><p className="muted">Use the development account provided by the project owner.</p>
        <form onSubmit={event => void signIn(event)}><label htmlFor="email">Email address</label>
          <input id="email" type="email" autoComplete="username" value={email} onChange={e => setEmail(e.target.value)} required maxLength={254} disabled={busy}/>
          <label htmlFor="password">Password</label><input id="password" type="password" autoComplete="current-password" value={password} onChange={e => setPassword(e.target.value)} required disabled={busy}/>
          {error && <p role="alert" className="error">{error}</p>}<button disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button>
        </form><p className="footnote">Public registration is not open yet. Contact the project owner if you need access.</p></section></div>}</main>
    <footer>Studentity · Development environment</footer></div>;
}
createRoot(document.getElementById('app')!).render(<Workspace />);
