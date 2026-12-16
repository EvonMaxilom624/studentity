import React, { useEffect, useRef, useState } from 'react';
import { api, ApiError } from './api';
import { StudentFormPreview } from './StudentFormPreview';

type Section = 'profile' | 'questionnaire';
type Value = string | boolean | null;
type Values = Record<Section, Record<string, Value>>;
type Field = { key: string; label: string; maxLength?: number; multiline?: boolean; type?: string; when?: string; options?: { value: string; label: string }[] };
type Draft = Values & { revision: number; savedAt: string | null; state: 'draft'; formVersion: string; workspaceContext: string;
  form: { sections: Record<Section, Field[]>; officialSubmissionAllowed: false };
  completion?: { required: number; answered: number } | null;
  requirements: { id: string; label: string; state: 'saved' | 'pending' | 'unavailable' }[] };
type Identity = { email: string; accountRole: string; academicVerification: string; emailVerification: string };
type History = { revisions: { revision: number; savedAt: string; formVersion: string }[] };
type SaveRequest = Values & { revision: number; formVersion: string; requestId: string; workspaceContext: string };
const copyValues = (draft: Values): Values => ({ profile: { ...draft.profile }, questionnaire: { ...draft.questionnaire } });

const textValue = (value: Value): string => typeof value === 'boolean' ? (value ? 'Yes' : 'No') : value || 'Not provided';
function applicable(field: Field, profile: Record<string, Value>): boolean {
  const s = profile.senior_high_attended === true, t = profile.tertiary_vocational_attended === true;
  switch (field.when) { case 'senior_high': return s; case 'tertiary_vocational': return t; case 'both': return s && t; case 'any': return s || t; default: return true; }
}
export function ReviewerWorkspace({ endpoint = '/api/v1/development/workspace', onUnsavedChange }: { endpoint?: string; onUnsavedChange?: (busy: boolean) => void }) {
  const local = endpoint === '/api/v1/development/local-profile';
  const [draft, setDraft] = useState<Draft | null>(null);
  const [values, setValues] = useState<Values | null>(null);
  const [identity, setIdentity] = useState<Identity | null>(null);
  const [history, setHistory] = useState<History>({ revisions: [] });
  const [tab, setTab] = useState<'identity' | Section | 'review' | 'requirements' | 'form-preview'>('identity');
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);
  const [paused, setPaused] = useState(false);
  const [conflict, setConflict] = useState(false);
  const [loading, setLoading] = useState(true);
  const valuesRef = useRef<Values | null>(null);
  const pending = useRef<SaveRequest | null>(null);
  const inFlight = useRef(false);
  const alive = useRef(true);
  const dirty = values !== null && draft !== null && JSON.stringify(values) !== JSON.stringify(copyValues(draft));
  useEffect(() => { onUnsavedChange?.(dirty || saving || !!pending.current); }, [dirty, saving, paused, draft?.revision, onUnsavedChange]);
  async function load() {
    setLoading(true);
    try {
      const [current, account, revisions] = await Promise.all([
        api<Draft>(endpoint),
        api<{ identity: Identity }>('/api/v1/development/identity'),
        api<History>(`${endpoint}/history`),
      ]);
      if (!alive.current) return;
      setDraft(current); const fresh = copyValues(current); setValues(fresh); valuesRef.current = fresh;
      setIdentity(account.identity); setHistory(revisions); setError(''); setPaused(false); setConflict(false); pending.current = null;
    } catch (e) { if (alive.current) { setError(e instanceof Error ? e.message : 'Unable to load your workspace.'); setPaused(true); } }
    finally { if (alive.current) setLoading(false); }
  }
  useEffect(() => { alive.current = true; void load(); return () => { alive.current = false; }; }, []);
  function edit(section: Section, key: string, value: Value) {
    if (!valuesRef.current) return;
    const next = { ...valuesRef.current, [section]: { ...valuesRef.current[section], [key]: value } };
    if (local && section === 'profile' && (key === 'senior_high_attended' || key === 'tertiary_vocational_attended')) {
      const p = next.profile, senior = p.senior_high_attended === true, tertiary = p.tertiary_vocational_attended === true;
      for (const field of draft?.form.sections.profile || []) {
        if (field.key !== 'last_school_pathway' && !applicable(field, p)) p[field.key] = '';
      }
      if (senior !== tertiary) p.last_school_pathway = senior ? 'senior_high' : 'tertiary_vocational';
      else if (!senior && !tertiary) p.last_school_pathway = '';
      else if (senior && tertiary && !(valuesRef.current.profile.senior_high_attended === true && valuesRef.current.profile.tertiary_vocational_attended === true)) p.last_school_pathway = '';
    }
    valuesRef.current = next; setValues(next);
  }
  async function save() {
    if (!draft || !valuesRef.current || inFlight.current || conflict) return;
    inFlight.current = true; setSaving(true); setError('');
    if (!pending.current) pending.current = { ...copyValues(valuesRef.current), revision: draft.revision,
      formVersion: draft.formVersion, workspaceContext: draft.workspaceContext, requestId: crypto.randomUUID() };
    const request = pending.current;
    try {
      await api<void>('/sanctum/csrf-cookie');
      const saved = await api<Draft>(endpoint, 'PUT', request);
      pending.current = null;
      if (!alive.current) return;
      // A user can keep editing during the request. Never replace newer local edits.
      if (JSON.stringify(valuesRef.current) === JSON.stringify(copyValues(request))) {
        const fresh = copyValues(saved); valuesRef.current = fresh; setValues(fresh);
      }
      setDraft(saved); setPaused(false);
      setHistory(previous => ({ revisions: [{ revision: saved.revision, savedAt: saved.savedAt!, formVersion: saved.formVersion },
        ...previous.revisions.filter(row => row.revision !== saved.revision)].slice(0, 20) }));
    } catch (e) {
      if (!alive.current) return;
      setError(e instanceof Error ? e.message : 'Network interrupted. Your edits are still here; retry the pending save.');
      setPaused(true); setConflict(e instanceof ApiError && e.status === 409);
    } finally { inFlight.current = false; if (alive.current) setSaving(false); }
  }
  useEffect(() => {
    if (!dirty || saving || paused || loading) return;
    const timer = window.setTimeout(() => void save(), 1500);
    return () => window.clearTimeout(timer);
  }, [values, draft?.revision, saving, paused, loading]);
  if (loading) return <p role="status">Loading your saved workspace...</p>;
  if (!draft || !values) return <section className="card"><p role="alert" className="error">{error}</p><button onClick={() => void load()}>Retry loading</button></section>;
  const currentFields = tab === 'profile' || tab === 'questionnaire' ? draft.form.sections[tab].filter(field => applicable(field, values.profile)) : [];
  const filled = Object.values(values.profile).concat(Object.values(values.questionnaire)).filter(value => typeof value === 'boolean' || (typeof value === 'string' && value.trim() !== '')).length;
  return <>
    {local && <p className="pill">Local solo testing - no institutional authority or official submission</p>}
    <nav className="workspace-tabs" aria-label="Workspace sections">{([
      ['identity', 'Identity'], ['profile', 'My profile'], ['questionnaire', 'Questionnaire'], ['review', 'Review draft'], ['requirements', 'Checklist'], ['form-preview', 'Form preview'],
    ] as const).map(([key, label]) => <button className={tab === key ? '' : 'secondary'} key={key} aria-pressed={tab === key} onClick={() => setTab(key)}>{label}</button>)}</nav>
    <div className="save-state" role="status" aria-live="polite">{saving ? 'Saving draft...' : paused ? 'Saving paused - your edits are kept on this page.' : dirty ? 'Unsaved changes - autosave shortly' : draft.savedAt ? `Saved draft - revision ${draft.revision} - ${new Date(draft.savedAt).toLocaleString()}` : 'No saved draft yet'}</div>
    {error && <div className="error" role="alert"><p>{error}</p>{conflict ? <button disabled={saving} onClick={() => void load()}>Load latest saved version</button> : <button disabled={saving} onClick={() => void save()}>Retry pending save</button>}
      {conflict && <p>Loading replaces your unsaved edits with the saved version.</p>}</div>}
    <section className="card editor-card">
      {tab === 'form-preview' ? <StudentFormPreview/> : tab === 'identity' ? <><p className="eyebrow">YOUR ACCOUNT</p><h2>Identity and access</h2>
        <dl className="identity-facts"><div><dt>Email</dt><dd>{identity?.email}</dd></div><div><dt>Account role</dt><dd>{identity?.accountRole}</dd></div>
          <div><dt>Email verification</dt><dd>Not recorded</dd></div><div><dt>Academic identity</dt><dd>Not verified</dd></div></dl>
        <p className="muted">Your reviewer account can save its own drafts. University identity review and public registration are not open yet.</p>
        <button onClick={() => setTab('profile')}>Continue to my profile</button></>
      : tab === 'profile' || tab === 'questionnaire' ? <>
        <p className="eyebrow">YOUR PRIVATE DRAFT</p><h2>{tab === 'profile' ? 'My profile' : 'Profiling questionnaire'}</h2>
        <p className="muted">{local ? 'Use only your own or clearly labelled test information. Required rules describe local draft completion; incomplete drafts can be saved. Changing attendance clears hidden school fields in this draft; saved history stays preserved.' : 'These fields are optional. Save only information you want to provide for your own development review.'}</p>
        <form onSubmit={event => { event.preventDefault(); void save(); }}>
          {currentFields.map(field => <div className="draft-field" key={field.key}><label htmlFor={`${tab}-${field.key}`}>{field.label}</label>
            {field.type === 'boolean' ? <select id={`${tab}-${field.key}`} value={values[tab][field.key] === true ? 'yes' : values[tab][field.key] === false ? 'no' : ''} onChange={event => edit(tab, field.key, event.target.value === '' ? null : event.target.value === 'yes')}>
              <option value="">Choose Yes or No</option><option value="yes">Yes</option><option value="no">No</option></select>
              : field.options ? <select id={`${tab}-${field.key}`} value={typeof values[tab][field.key] === 'string' ? values[tab][field.key] as string : ''} onChange={event => edit(tab, field.key, event.target.value)}><option value="">Choose an option</option>{field.options.map(option => <option value={option.value} key={option.value}>{option.label}</option>)}</select>
              : field.multiline ? <textarea id={`${tab}-${field.key}`} maxLength={field.maxLength} rows={4} value={typeof values[tab][field.key] === 'string' ? values[tab][field.key] as string : ''} onChange={event => edit(tab, field.key, event.target.value)}/>
              : <input id={`${tab}-${field.key}`} maxLength={field.maxLength} value={typeof values[tab][field.key] === 'string' ? values[tab][field.key] as string : ''} onChange={event => edit(tab, field.key, event.target.value)} autoComplete={field.key === 'name' ? 'name' : field.key === 'city' ? 'address-level2' : 'off'}/>}
          </div>)}
          <div className="editor-actions"><button type="button" className="secondary" onClick={() => setTab(tab === 'profile' ? 'identity' : 'profile')}>Previous</button>
          <button type="submit" disabled={saving || conflict || (!dirty && !pending.current)}>{saving ? 'Saving - ' : 'Save draft'}</button>
          <button type="button" className="secondary" onClick={() => setTab(tab === 'profile' ? 'questionnaire' : 'review')}>Next</button></div>
        </form></>
      : tab === 'review' ? <><p className="eyebrow">DRAFT REVIEW</p><h2>Review your answers</h2><p>{local ? `Saved local required answers: ${draft.completion?.answered ?? 0} of ${draft.completion?.required ?? 0}. Portrait and official submission are separate.` : `${filled} of 6 optional fields filled.`}</p>
        {(['profile', 'questionnaire'] as const).map(section => <div key={section}><h3>{section === 'profile' ? 'Profile' : 'Questionnaire'}</h3><dl className="review-values">{draft.form.sections[section].map(field => <div key={field.key}><dt>{field.label}</dt><dd>{field.options?.find(option => option.value === values[section][field.key])?.label ?? textValue(values[section][field.key])}</dd></div>)}</dl></div>)}
        <p className="muted">This is a saved draft. Official student submission and acknowledgment require an approved university form.</p>
        <button disabled={saving || conflict || (!dirty && !pending.current)} onClick={() => void save()}>Save draft</button>
        <h3>Saved revision history</h3>{history.revisions.length ? <ol className="revision-history">{history.revisions.map(row => <li key={row.revision}>Revision {row.revision} - {new Date(row.savedAt).toLocaleString()}</li>)}</ol> : <p>No saved revisions yet.</p>}</>
      : <><p className="eyebrow">SAVED PROGRESS</p><h2>Requirements checklist</h2><ul className="requirements-list">{draft.requirements.map(item => <li key={item.id}><span>{item.label}</span><strong className={`requirement-${item.state}`}>{item.state === 'saved' ? 'Saved draft' : item.state === 'pending' ? 'Pending' : 'Unavailable'}</strong></li>)}</ul>
        <p className="muted">Draft progress does not establish verified identity, document acceptance or certificate eligibility.</p></>}
    </section>
  </>;
}
