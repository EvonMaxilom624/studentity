import React, { useEffect, useState } from 'react';
import { api } from './api';

type Preview = {
  version: string; scenario: string; lastSchool: string; proposedRequiredCount: number;
  questions: { key: string; label: string; section: string; applicable: boolean; proposedRule: string;
    proposedRequired: boolean; type: string; maxLength: number | null; options: string[] }[];
  pendingApprovals: { id: string; decision: string }[];
};
const scenarios = [ ['neither', 'Neither pathway'], ['senior_high', 'Senior high only'],
  ['tertiary_vocational', 'Tertiary/vocational only'], ['both', 'Both pathways'] ] as const;

export function StudentFormPreview() {
  const [scenario, setScenario] = useState('neither');
  const [preview, setPreview] = useState<Preview | null>(null);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  useEffect(() => {
    let active = true;
    setPreview(null); setError('');
    void api<Preview>(`/api/v1/development/form-preview?scenario=${encodeURIComponent(scenario)}`)
      .then(result => { if (active) setPreview(result); })
      .catch(reason => { if (active) setError(reason instanceof Error ? reason.message : 'Unable to load configuration.'); });
    return () => { active = false; };
  }, [scenario, retry]);
  return <>
    <p className="eyebrow">CONFIGURATION REVIEW</p><h2>Student form preview</h2>
    <p>This is the proposed initial BSIT form, pending university content and privacy approval.
      The owner has approved local solo testing only, including an address limited to barangay, municipality/city and province. Student answers cannot be entered or saved here. Your existing private draft is separate.</p>
    <div className="draft-field"><label htmlFor="form-scenario">Review a school-history rule</label>
      <select id="form-scenario" value={scenario} onChange={event => setScenario(event.target.value)}>
        {scenarios.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </select><p className="muted">This selector changes the preview only. It does not describe your education history.</p></div>
    {error ? <div role="alert"><p className="error">{error}</p><button onClick={() => setRetry(value => value + 1)}>Retry preview</button></div>
      : !preview ? <p role="status">Loading configuration...</p> : <>
        <p role="status">{preview.lastSchool} {preview.proposedRequiredCount} proposed required prompts apply in this scenario.</p>
        <p className="muted">This count describes the configuration, not completion or certificate eligibility. Version: {preview.version}.</p>
        {(['core', 'education', 'questionnaire'] as const).map(section => <section key={section}>
          <h3>{section === 'core' ? 'Personal profile' : section === 'education' ? 'School history' : 'Questionnaire'}</h3>
          <dl className="review-values">{preview.questions.filter(field => field.section === section).map(field =>
            <div key={field.key}><dt>{field.label}</dt><dd>
              {field.applicable ? (field.proposedRequired ? 'Proposed required' : 'Proposed optional') : 'Not applicable in this scenario'}
              {' - '}{field.type === 'boolean' ? 'Yes / No (either is an answer)' : field.type === 'enum' ? 'Choose an attended pathway' : `${field.type === 'multiline' ? 'Long text' : 'Text'}, proposed limit ${field.maxLength} characters`}
              {field.key === 'last_school_address' && <p>Address belongs to the last school attended, whichever pathway it belongs to.</p>}
            </dd></div>)}</dl>
        </section>)}
        <details><summary>Why official collection is still closed</summary><ul>{preview.pendingApprovals.map(gate =>
          <li key={gate.id}>{gate.id}: {gate.decision}</li>)}</ul>
          <p>Registration, portrait uploads, acknowledgments and coordinator interview records are separate workflows.</p></details>
      </>}
  </>;
}
